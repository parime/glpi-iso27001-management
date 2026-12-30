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

namespace GlpiPlugin\Grcmanager;

use GlpiPlugin\Grcmanager\Services\Cve\InventoryCveMatcher;
use GlpiPlugin\Grcmanager\Services\Cve\NvdConfig;
use GlpiPlugin\Grcmanager\Services\Cve\NvdCveEnrichmentService;
use GlpiPlugin\Grcmanager\Services\Cve\ParkCveTicketRules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;

/**
 * Issue #1266, étape 3 : « Vérifier une CVE » sur la page des vulnérabilités du parc. Pour chaque
 * identifiant saisi (ParkCveTicketRules::MAX_CHECK au plus) : la fiche NVD (lue à la demande si
 * l'enrichissement NVD est activé, que l'utilisateur peut modifier les vulnérabilités du parc et
 * qu'elle manque), les signaux KEV et EPSS, les produits du parc touchés avec leur ticket ouvert,
 * et, quand le parc n'a rien, les actifs que le rapprochement de l'inventaire désigne (pour
 * information). Aucun ticket n'est créé ici, et tout est limité aux entités et aux types d'actifs
 * que l'utilisateur peut voir.
 */
final class ParkCveCheck
{
    /** Actifs du rapprochement affichés au plus par CVE. */
    public const MAX_ASSETS = 50;

    /**
     * @param bool $fetch Lire à NVD une fiche manquante (si l'enrichissement NVD est activé).
     * @return array{
     *     invalid: list<string>, truncated: bool, max: int, nvd_enabled: bool,
     *     results: list<array<string, mixed>>
     * }
     */
    public static function run(string $raw, bool $fetch = false): array
    {
        $parsed = ParkCveTicketRules::checkIdentifiers($raw, ParkCveTicketRules::MAX_CHECK);
        $nvdEnabled = NvdConfig::load()['enable_nvd_enrichment'];
        $results = [];
        if ($parsed['ids'] !== []) {
            $signals = self::signals($parsed['ids']);
            $fleet = [];
            $rows = array_values(array_filter(
                ParkVulnerability::getVulnerabilityRows(),
                static fn (array $row): bool => in_array($row['cve_id'], $parsed['ids'], true)
            ));
            foreach (ParkCveEntityTicket::withTickets($rows) as $row) {
                $fleet[$row['cve_id']][] = [
                    'canonical_id' => $row['canonical_id'],
                    'product'      => $row['product'],
                    'versions'     => $row['versions'],
                    'machines'     => $row['machines'],
                    'priority'     => $row['priority'],
                    'tickets_id'   => $row['tickets_id'],
                    // Issue #1963 : tickets de la CVE par entité.
                    'entity_tickets' => $row['entity_tickets'],
                ];
            }
            foreach ($parsed['ids'] as $cveId) {
                $results[] = self::result(
                    $cveId,
                    $fetch && $nvdEnabled,
                    $signals[$cveId] ?? null,
                    $fleet[$cveId] ?? []
                );
            }
        }

        return [
            'invalid'     => $parsed['invalid'],
            'truncated'   => $parsed['truncated'],
            'max'         => ParkCveTicketRules::MAX_CHECK,
            'nvd_enabled' => $nvdEnabled,
            'results'     => $results,
        ];
    }

    /**
     * @param array<string, mixed>|null $signal
     * @param list<array<string, mixed>> $products
     * @return array<string, mixed>
     */
    private static function result(string $cveId, bool $fetch, ?array $signal, array $products): array
    {
        $enrichment = NvdCveEnrichmentService::getForCve($cveId);
        if ($fetch && ($enrichment === null || $enrichment['fetch_status'] !== 'ok')) {
            NvdCveEnrichmentService::fetchForCve($cveId);
            $enrichment = NvdCveEnrichmentService::getForCve($cveId);
        }
        $known = $enrichment !== null && $enrichment['fetch_status'] === 'ok';
        $assets = [];
        $assetsTotal = 0;
        if ($products === [] && $known && $enrichment['affected_cpes'] !== []) {
            $matches = InventoryCveMatcher::findMatchingAssets($enrichment['affected_cpes']);
            $assetsTotal = count($matches);
            foreach (array_slice($matches, 0, self::MAX_ASSETS) as $match) {
                $itemtype = $match['itemtype'];
                $assets[] = $match + [
                    'type' => is_a($itemtype, \CommonDBTM::class, true) ? $itemtype::getTypeName(1) : $itemtype,
                    'url'  => is_a($itemtype, \CommonDBTM::class, true)
                        ? $itemtype::getFormURLWithID((int) $match['items_id'])
                        : '',
                ];
            }
        }

        $hasVersionData = ($known && $enrichment['affected_cpes'] !== []) || self::hasCnaRecord($cveId);

        return [
            'cve_id'       => $cveId,
            // Issue #1492 : « aucun logiciel touché » seulement avec des versions touchées connues.
            'verdict'      => ParkCveTicketRules::checkVerdict(
                $products !== [],
                $assets !== [],
                $known,
                $hasVersionData
            ),
            'status'       => $enrichment['fetch_status'] ?? 'missing',
            'known'        => $known,
            'cvss'         => $known && $enrichment['cvss_score'] !== null ? (float) $enrichment['cvss_score'] : null,
            'severity'     => $known ? (string) ($enrichment['severity'] ?? '') : '',
            'description'  => $known ? mb_substr((string) ($enrichment['description'] ?? ''), 0, 600) : '',
            'published'    => $known ? substr((string) ($enrichment['published_at'] ?? ''), 0, 10) : '',
            'links'        => $known ? array_slice($enrichment['patch_links'] ?? [], 0, 5) : [],
            'is_kev'       => (bool) ($signal['is_kev'] ?? false),
            'ransomware'   => (bool) ($signal['kev_ransomware'] ?? false),
            'kev_due'      => (string) ($signal['kev_due_date'] ?? ''),
            'epss'         => isset($signal['epss']) ? (float) $signal['epss'] : null,
            'percentile'   => isset($signal['epss_percentile']) ? (float) $signal['epss_percentile'] : null,
            'products'     => $products,
            'assets'       => $assets,
            'assets_total' => $assetsTotal,
        ];
    }

    /**
     * Enregistrement CVE du CNA lu avec des produits retenus (issue #1339), pour un logiciel de la
     * liste fixe : ses versions touchées ont été comparées au parc.
     */
    private static function hasCnaRecord(string $cveId): bool
    {
        global $DB;

        return $DB->request([
            'FROM'  => \GlpiPlugin\Grcmanager\Install\ParkCveSourcesTables::CVE_RECORDS,
            'WHERE' => ['cve_id' => $cveId, 'status' => 'ok'],
            'LIMIT' => 1,
        ])->count() > 0;
    }

    /**
     * Signaux KEV et EPSS des CVE, par identifiant.
     *
     * @param list<string> $cveIds
     * @return array<string, array<string, mixed>>
     */
    private static function signals(array $cveIds): array
    {
        global $DB;

        $signals = [];
        foreach (
            $DB->request([
                'FROM'  => ParkVulnerabilitySync::SIGNALS_TABLE,
                'WHERE' => ['cve_id' => $cveIds],
            ]) as $row
        ) {
            $signals[(string) $row['cve_id']] = $row;
        }

        return $signals;
    }
}
