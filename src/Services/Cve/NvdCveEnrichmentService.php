<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-grc-manager
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Services\Cve;

use GlpiPlugin\Grcmanager\Compat\Http;

/**
 * Fetches real data (CVSS score/vector, severity, description, patch links) for one CVE reference
 * from the NVD single-CVE lookup endpoint, and persists it into
 * `glpi_plugin_grcmanager_cveenrichments`. The GLPI/network-bound half of the split described in
 * NvdCveParser's own docblock: that class does all the actual parsing, this one only makes the
 * HTTP call and stores the result.
 *
 * No dedicated CommonDBTM itemtype for this table on purpose: like RiskMatrixConfig for the risk
 * matrix, this is a pure internal cache a user never lists/searches/edits directly as a GLPI item
 * (only ever read to decorate the CVE tab, see cve.html.twig): plain `$DB` access keyed by
 * `cve_id` (unique), same reasoning, just generalized from RiskMatrixConfig's single row to one
 * row per CVE.
 *
 * Uses GLPI core's HTTP client (via Compat\Http, the plugin's single outgoing HTTP gateway,
 * GLPI 11 and 12) rather than a raw HTTP
 * client: same choice, and same reasoning, as the sibling PluginVersion::status():
 * reuses GLPI core's own proxy/timeout/error handling instead of reinventing it.
 *
 * Every outcome (`ok`/`not_found`/`error`) is persisted explicitly rather than left as a silent
 * blank: a failed or not-yet-attempted fetch must never be indistinguishable from "NVD confirms
 * this CVE has no data", matching this plugin's own "never invent an absent value" rule (see
 * EnvironmentalData in the sibling plugin assetsign-glpi for the same principle applied there).
 *
 * NOTE: depends on GLPI's runtime global $DB and core \Toolbox, not unit-tested in isolation, same
 * exclusion rationale as RiskMatrixConfig.php, see phpstan.neon.dist. The pure parsing logic
 * (NvdCveParser) IS unit-tested independently.
 */
final class NvdCveEnrichmentService
{
    private const TABLE = 'glpi_plugin_grcmanager_cveenrichments';

    private const NVD_BASE_URL = 'https://services.nvd.nist.gov/rest/json/cves/2.0';

    /**
     * NVD's unauthenticated limit is 5 requests / rolling 30s (enforced by Cloudflare in front of
     * NVD, see the sibling plugin glpi-vulnerability-manager's own NvdConnector docblock for a
     * confirmed-live HTTP 429). Only relevant here when the Cron refreshes several CVEs in one
     * pass: a single on-add fetch never needs to pace itself.
     */
    private const MIN_DELAY_BETWEEN_REQUESTS_MICROSECONDS = 7_500_000;

    /**
     * @return array{
     *     cve_id: string, cvss_score: ?float, cvss_vector: ?string, severity: ?string,
     *     description: ?string, patch_links: list<array{url: string, tag: string}>,
     *     affected_cpes: list<array{
     *         cpe23_uri: string, version_start_including: ?string, version_start_excluding: ?string,
     *         version_end_including: ?string, version_end_excluding: ?string
     *     }>,
     *     published_at: ?string, fetch_status: string, fetched_at: ?string
     * }|null Null if this CVE has never been enriched at all (row doesn't exist yet).
     */
    public static function getForCve(string $cveId): ?array
    {
        global $DB;

        foreach ($DB->request(['FROM' => self::TABLE, 'WHERE' => ['cve_id' => $cveId]]) as $row) {
            $decodedLinks = json_decode((string) ($row['patch_links'] ?? ''), true);
            $decodedCpes  = json_decode((string) ($row['affected_cpes'] ?? ''), true);

            return [
                'cve_id'        => $row['cve_id'],
                'cvss_score'    => $row['cvss_score'] !== null ? (float) $row['cvss_score'] : null,
                'cvss_vector'   => $row['cvss_vector'],
                'severity'      => $row['severity'],
                'description'   => $row['description'],
                // Lignes enrichies avant le contrôle de NvdCveParser::patchLinks() : refiltrées.
                'patch_links'   => is_array($decodedLinks) ? array_values(array_filter(
                    $decodedLinks,
                    static fn ($link): bool => is_array($link) && SafeUrl::isWebUrl((string) ($link['url'] ?? ''))
                )) : [],
                'affected_cpes' => is_array($decodedCpes) ? $decodedCpes : [],
                'published_at'  => $row['published_at'],
                'fetch_status'  => $row['fetch_status'],
                'fetched_at'    => $row['fetched_at'],
            ];
        }

        return null;
    }

    /**
     * Fetches and persists enrichment data for one CVE, creating the row if it doesn't already
     * exist. Never throws: a network failure or malformed response is recorded as `fetch_status =
     * 'error'`, never allowed to interrupt whatever the caller (e.g. adding a CVE reference to an
     * incident) was doing.
     */
    public static function fetchForCve(string $cveId): void
    {
        $error = '';
        $json  = Http::getContent(
            self::NVD_BASE_URL . '?' . http_build_query(['cveId' => $cveId]),
            $error
        );

        if (empty($json)) {
            self::upsert($cveId, ['fetch_status' => 'error']);

            return;
        }

        $decoded = json_decode($json, true);

        if (!is_array($decoded) || !isset($decoded['vulnerabilities']) || !is_array($decoded['vulnerabilities'])) {
            self::upsert($cveId, ['fetch_status' => 'error']);

            return;
        }

        $entry = $decoded['vulnerabilities'][0]['cve'] ?? null;

        if (!is_array($entry)) {
            // A well-formed response with zero results (`totalResults: 0`): the CVE identifier
            // is not (yet, or never) a real NVD entry, confirmed live for a made-up ID: distinct
            // from a transient network/parse failure, so it gets its own status rather than
            // sharing 'error' and being retried forever by the Cron for no reason.
            self::upsert($cveId, ['fetch_status' => 'not_found']);

            return;
        }

        // Issue #1619 : une CVE rejetée par NVD n'a pas de données utiles ; ses traces dans le parc
        // sont purgées et l'incident qui la cite garde une ligne « not_found ».
        if (NvdRejection::isRejected($entry)) {
            RejectedCvePurge::purge([$cveId]);
            self::upsert($cveId, ['fetch_status' => 'not_found']);

            return;
        }

        self::storeEntry($entry, $cveId);
    }

    /**
     * Enregistre une entree CVE deja recue de NVD (issue #160 : la recherche par version installee
     * renvoie les CVE completes, sans second appel par CVE).
     *
     * @param array<string, mixed> $entry Element `vulnerabilities[].cve` de la reponse NVD.
     * Issue #1619 : une entree rejetee par NVD (`vulnStatus` = Rejected) n'est pas enregistree, et
     * ce que le plugin savait d'elle est purge (RejectedCvePurge).
     *
     * @return string|null L'identifiant de la CVE enregistree, ou null si l'entree n'en a pas ou
     *         si elle est rejetee.
     */
    public static function storeEntry(array $entry, ?string $cveId = null): ?string
    {
        $parsed = NvdCveParser::parse($entry);
        $cveId ??= $parsed['cve_id'];
        if ($cveId === '') {
            return null;
        }
        if (NvdRejection::isRejected($entry)) {
            RejectedCvePurge::purge([$cveId]);

            return null;
        }

        self::upsert($cveId, [
            'cvss_score'    => $parsed['cvss_score'],
            'cvss_vector'   => $parsed['cvss_vector'],
            'severity'      => $parsed['severity'],
            'description'   => $parsed['description'],
            'patch_links'   => json_encode($parsed['patch_links']),
            'affected_cpes' => json_encode($parsed['affected_cpes']),
            'published_at'  => $parsed['published_at'],
            'fetch_status'  => 'ok',
        ]);

        return $cveId;
    }

    /**
     * Refreshes every CVE in $trackedCveIds that either has no enrichment row yet (covers a CVE
     * added while enrichment was disabled, then enabled later: nothing to do with "staleness"),
     * has never successfully been fetched (`pending`/`error`/`not_found` - NVD's own catalog does
     * grow over time, a CVE reported as `not_found` today may exist tomorrow), or whose last
     * successful fetch is older than $staleAfterDays (a CVE can sit in NVD's "awaiting analysis"
     * queue and only receive its CVSS score later: see the sibling plugin's own NvdConnector
     * docblock for the same transition). $trackedCveIds is supplied by the caller (the Cron entry
     * point on \GlpiPlugin\Grcmanager\SecurityIncidentCve, which owns the "which CVEs actually exist in
     * this instance" list) rather than looked up here, keeping this service decoupled from that
     * itemtype. Paces itself between requests since this can process many rows in one pass, unlike
     * fetchForCve() called alone for a single freshly-added reference.
     *
     * @param list<string> $trackedCveIds
     * @return int Number of rows refreshed.
     */
    public static function refreshDue(array $trackedCveIds, int $staleAfterDays = 7): int
    {
        global $DB;

        $staleCutoff = date('Y-m-d H:i:s', strtotime("-{$staleAfterDays} days"));

        $existingByCveId = [];
        foreach ($DB->request(['FROM' => self::TABLE]) as $row) {
            $existingByCveId[$row['cve_id']] = $row;
        }

        $due = [];
        foreach (array_unique($trackedCveIds) as $cveId) {
            $row = $existingByCveId[$cveId] ?? null;

            $isDue = $row === null
                || in_array($row['fetch_status'], ['pending', 'error', 'not_found'], true)
                || ($row['fetch_status'] === 'ok' && ($row['fetched_at'] ?? '') < $staleCutoff);

            if ($isDue) {
                $due[] = $cveId;
            }
        }

        $refreshed = 0;

        foreach ($due as $cveId) {
            if ($refreshed > 0) {
                usleep(self::MIN_DELAY_BETWEEN_REQUESTS_MICROSECONDS);
            }

            self::fetchForCve($cveId);
            $refreshed++;
        }

        return $refreshed;
    }

    /**
     * Ensures a row exists for $cveId (created as 'pending' on first reference, same convention as
     * a freshly-added-but-not-yet-enriched CVE), then merges $fields into it.
     *
     * @param array<string, mixed> $fields
     */
    private static function upsert(string $cveId, array $fields): void
    {
        global $DB;

        $exists = $DB->request(['FROM' => self::TABLE, 'WHERE' => ['cve_id' => $cveId]])->count() > 0;

        if (!$exists) {
            $DB->insert(self::TABLE, ['cve_id' => $cveId, 'fetch_status' => 'pending']);
        }

        $DB->update(
            self::TABLE,
            $fields + ['fetched_at' => date('Y-m-d H:i:s')],
            ['cve_id' => $cveId]
        );
    }
}
