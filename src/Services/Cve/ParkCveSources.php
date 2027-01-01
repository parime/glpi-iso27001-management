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

use Config;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Install\ParkCveSourcesTables as Tables;

/**
 * Issues #1338 et #1339 (partie de #1292) : deux sources qui réduisent les faux positifs et les
 * oublis de la veille des vulnérabilités du parc (ParkVulnerabilitySync), sans rien envoyer de
 * l'inventaire.
 *
 * 1. Correctifs des distributions (DistroFixRules) : pour chaque CVE déjà trouvée dans le parc,
 *    l'enregistrement OSV Debian et Ubuntu est téléchargé (adresse publique d'OSV.dev, seul
 *    l'identifiant public de la CVE y figure, comme pour FIRST EPSS) ; la comparaison avec les
 *    paquets installés se fait ici. Une CVE corrigée par la version de distribution de toutes les
 *    machines qui portent la version est déplacée de la table des CVE du parc vers celle des CVE
 *    écartées, avec sa raison (« corrigée par Debian 12 dans 3.0.15-1~deb12u1 »).
 *    Les exports complets ne conviennent pas : Ubuntu/all.zip d'OSV.dev pèse près de 1 Go,
 *    l'archive de Canonical est en .tar.xz (illisible en PHP sans extension), et OSV.dev ne met
 *    plus à jour les archives par version (« Debian:12/all.zip », figées depuis octobre 2024, voir
 *    https://google.github.io/osv.dev/data/#ecosystem-naming).
 * 2. Enregistrements CVE du CNA (CveRecordRules) : pour la liste fixe de logiciels, NVD est
 *    interrogé par NOM de logiciel (la même requête pour tout le monde, logiciel installé ou non)
 *    et les CVE sans plage de versions sont lues dans cvelistV5 ; les versions installées sont
 *    comparées ici. Une CVE touchée entre dans la table des CVE du parc avec l'origine « cna ».
 *
 * Tous les appels dépendent de l'enrichissement NVD (ParkVulnerabilitySync::isEnabled()) et de
 * leur propre réglage (page de configuration du plugin, onglet du parc).
 *
 * NOTE : dépend du $DB et de Config de GLPI, hors de l'analyse en PHP pur comme
 * ParkVulnerabilitySync.php (voir phpstan.neon.dist) ; les règles sont testées seules.
 */
final class ParkCveSources
{
    public const CONFIG_CONTEXT = 'plugin:grcmanager';

    public const CONFIG_DISTRO = 'park_distro_fixes';

    public const CONFIG_CNA = 'park_cna_records';

    /** Préfixe de la date de dernière recherche NVD par logiciel de la liste fixe. */
    private const CONFIG_SEARCH_PREFIX = 'park_cna_search_';

    public const ORIGIN_NVD = 'nvd';

    public const ORIGIN_CNA = 'cna';

    /** Un enregistrement (OSV ou CVE) est relu au bout de 7 jours, une recherche NVD aussi. */
    private const REFRESH_DAYS = 7;

    /** Versions dont les données sont lues ensemble par reconcileAll(). */
    private const RECONCILE_BATCH = 50;

    private const NVD_CVE_URL = 'https://services.nvd.nist.gov/rest/json/cves/2.0';

    /**
     * Lectures communes à toutes les versions d'un même rapprochement (reconcileAll()), vidées au
     * début de chacun.
     *
     * @var array{settings?: array{distro: bool, cna: bool}, prefixes?: array<int, string>,
     *     records?: array<string, array<string, list<array{provider: string, container: string,
     *     product: array<mixed>}>>>,
     *     rows?: array<string, array<string, list<array<string, mixed>>>>, cves?: array<string, true>,
     *     fixes?: array<string, list<array{ecosystem: string, package: string, fixed: string,
     *     events: list<list<array<string, string>>>, versions: list<string>, binaries: list<string>}>>,
     *     cpes?: array<string, string>}
     */
    private static array $cache = [];

    /**
     * @return array{distro: bool, cna: bool}
     */
    public static function settings(): array
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::CONFIG_DISTRO, self::CONFIG_CNA]);

        // Activés par défaut : ils ne servent que si l'enrichissement NVD l'est.
        return [
            'distro' => ($values[self::CONFIG_DISTRO] ?? '1') !== '0',
            'cna'    => ($values[self::CONFIG_CNA] ?? '1') !== '0',
        ];
    }

    /**
     * @param array{distro: bool, cna: bool} $settings
     */
    public static function saveSettings(array $settings): void
    {
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [
            self::CONFIG_DISTRO => $settings['distro'] ? '1' : '0',
            self::CONFIG_CNA    => $settings['cna'] ? '1' : '0',
        ]);
    }

    /**
     * Passe de la tâche planifiée (après les vérifications NVD) : correctifs des distributions,
     * enregistrements CVE, puis rapprochement de toutes les versions.
     *
     * @param bool $nvdCalled Un appel NVD vient d'avoir lieu : pause avant la recherche NVD.
     * @return int Enregistrements lus.
     */
    public static function run(int $budget, bool $nvdCalled): int
    {
        $settings = self::settings();
        $read = 0;
        if ($settings['distro']) {
            $read += self::refreshDistroFixes(max(1, $budget) * 10);
        }
        if ($settings['cna']) {
            $read += self::refreshCveRecords(max(1, $budget) * 2, $nvdCalled);
        }
        self::reconcileAll();

        return $read;
    }

    /**
     * Enregistrements OSV Debian et Ubuntu des CVE du parc, pour les distributions présentes dans
     * l'inventaire : jamais lus ou lus depuis plus de REFRESH_DAYS, $budget au plus.
     */
    public static function refreshDistroFixes(int $budget): int
    {
        global $DB;

        $distros = self::distrosInPark();
        if ($distros === [] || $budget <= 0) {
            return 0;
        }
        $cves = [];
        foreach ([Tables::PARK_CVES, Tables::DISMISSALS] as $table) {
            foreach ($DB->request(['SELECT' => ['cve_id'], 'DISTINCT' => true, 'FROM' => $table]) as $row) {
                $cves[(string) $row['cve_id']] = true;
            }
        }
        $checked = [];
        foreach ($DB->request(['FROM' => Tables::DISTRO_CHECKS]) as $row) {
            $checked[$row['cve_id'] . "\0" . $row['distro']] = $row['status'] === 'error'
                ? ''
                : (string) $row['checked_at'];
        }
        $cutoff = date('Y-m-d H:i:s', strtotime('-' . self::REFRESH_DAYS . ' days'));
        $due = [];
        foreach (array_keys($cves) as $cveId) {
            foreach ($distros as $distro) {
                $last = $checked[$cveId . "\0" . $distro] ?? '';
                if ($last === '' || $last < $cutoff) {
                    $due[] = ['cve' => (string) $cveId, 'distro' => $distro, 'last' => $last];
                }
            }
        }
        usort($due, static fn (array $a, array $b): int => $a['last'] <=> $b['last']);

        $read = 0;
        foreach (array_slice($due, 0, $budget) as $item) {
            self::fetchDistroRecord($item['cve'], $item['distro']);
            $read++;
        }

        return $read;
    }

    /**
     * Lit et enregistre l'enregistrement OSV d'une CVE pour une distribution.
     */
    public static function fetchDistroRecord(string $cveId, string $distro): string
    {
        $url = DistroFixRules::recordUrl($distro, $cveId);
        if ($url === null) {
            return 'error';
        }
        $error = null;
        $response = Http::request($url, ['Accept' => 'application/json'], $error);
        if ($response['status'] === 404) {
            self::storeDistroEntries($cveId, $distro, []);
            self::saveDistroCheck($cveId, $distro, 'none');

            return 'none';
        }
        $decoded = $response['status'] === 200 ? json_decode($response['body'], true) : null;
        if (!is_array($decoded)) {
            self::saveDistroCheck($cveId, $distro, 'error');

            return 'error';
        }
        self::storeDistroEntries($cveId, $distro, DistroFixRules::parseRecord($decoded, $distro, $cveId));
        self::saveDistroCheck($cveId, $distro, 'ok');

        return 'ok';
    }

    /**
     * Remplace les correctifs connus d'une CVE pour une distribution.
     *
     * @param list<array{ecosystem: string, package: string, fixed: string, events: list<list<array<string, string>>>,
     *     versions: list<string>, binaries: list<string>}> $entries
     */
    public static function storeDistroEntries(string $cveId, string $distro, array $entries): void
    {
        global $DB;

        $DB->delete(Tables::DISTRO_FIXES, [
            'cve_id'    => $cveId,
            'ecosystem' => ['LIKE', ($distro === DistroFixRules::UBUNTU ? 'Ubuntu:' : 'Debian:') . '%'],
        ]);
        $seen = [];
        foreach ($entries as $entry) {
            $key = $entry['ecosystem'] . "\0" . $entry['package'];
            if (isset($seen[$key]) || strlen($entry['package']) > 100 || strlen($entry['fixed']) > 100) {
                continue;
            }
            $seen[$key] = true;
            $DB->insert(Tables::DISTRO_FIXES, [
                'cve_id'        => $cveId,
                'ecosystem'     => $entry['ecosystem'],
                'package'       => $entry['package'],
                'fixed_version' => $entry['fixed'],
                'affected'      => json_encode([
                    'events'   => $entry['events'],
                    'versions' => $entry['versions'],
                    'binaries' => $entry['binaries'],
                ]),
            ]);
        }
    }

    /**
     * Enregistrements CVE de la liste fixe : une recherche NVD par passage (le logiciel le moins
     * récemment cherché), puis les enregistrements cvelistV5 qu'elle vient de découvrir, et
     * $recordBudget relectures au plus.
     */
    public static function refreshCveRecords(int $recordBudget, bool $nvdCalled = false): int
    {
        $read = 0;
        $key = self::dueSearch();
        if ($key !== '') {
            if ($nvdCalled) {
                // Limite publique de NVD sans clé (voir ParkVulnerabilitySync).
                usleep(6_500_000);
            }
            self::searchProduct($key);
            $read++;
        }

        return $read + self::fetchDueRecords($recordBudget);
    }

    /**
     * Recherche NVD d'un logiciel de la liste fixe : garde les CVE sans plage de versions pour lui.
     */
    public static function searchProduct(string $productKey): bool
    {
        $product = CveRecordRules::PRODUCTS[$productKey] ?? null;
        if ($product === null) {
            return false;
        }
        $error = '';
        // Issue #1619 : sans les CVE rejetées (paramètre `noRejected`, voir NvdRejection).
        $url = NvdRejection::withoutRejected(self::NVD_CVE_URL . '?' . http_build_query([
            'keywordSearch'  => $product['keyword'],
            'resultsPerPage' => 2000,
        ]));
        $decoded = json_decode(Http::getContent($url, $error), true);
        if (!is_array($decoded) || !is_array($decoded['vulnerabilities'] ?? null)) {
            return false;
        }
        $found = CveRecordRules::cvesWithoutNvdRanges($decoded, $productKey);
        self::storeSearchResult($productKey, $found);
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [
            self::CONFIG_SEARCH_PREFIX . $productKey => date('Y-m-d H:i:s'),
        ]);

        return true;
    }

    /**
     * @param array<string, array<mixed>> $found Identifiant => objet `cve` de NVD.
     */
    public static function storeSearchResult(string $productKey, array $found): void
    {
        global $DB;

        $known = [];
        foreach ($DB->request(['FROM' => Tables::CVE_RECORDS, 'WHERE' => ['product_key' => $productKey]]) as $row) {
            $known[(string) $row['cve_id']] = true;
        }
        foreach (array_keys($known) as $cveId) {
            if (!isset($found[$cveId])) {
                // NVD a depuis décrit des plages de versions (ou la CVE a été rejetée) : NVD suffit.
                $DB->delete(Tables::CVE_RECORDS, ['cve_id' => $cveId, 'product_key' => $productKey]);
            }
        }
        foreach ($found as $cveId => $cve) {
            NvdCveEnrichmentService::storeEntry($cve);
            if (!isset($known[$cveId])) {
                $DB->insert(Tables::CVE_RECORDS, [
                    'cve_id'      => $cveId,
                    'product_key' => $productKey,
                    'status'      => '',
                    'products'    => null,
                    'fetched_at'  => null,
                ]);
            }
        }
    }

    /**
     * Enregistrements cvelistV5 à lire (CveRecordRules::fetchPlan()) : tous les nouveaux, les plus
     * récents d'abord (issue #1492), puis $budget relectures au plus (en erreur ou lues depuis
     * plus de REFRESH_DAYS).
     */
    public static function fetchDueRecords(int $budget): int
    {
        global $DB;

        $rows = [];
        foreach ($DB->request(['FROM' => Tables::CVE_RECORDS, 'ORDER' => 'id']) as $row) {
            $rows[] = [
                'cve'        => (string) $row['cve_id'],
                'key'        => (string) $row['product_key'],
                'status'     => (string) $row['status'],
                'fetched_at' => (string) ($row['fetched_at'] ?? ''),
            ];
        }
        $cutoff = date('Y-m-d H:i:s', strtotime('-' . self::REFRESH_DAYS . ' days'));
        $read = 0;
        foreach (CveRecordRules::fetchPlan($rows, $cutoff, $budget) as $item) {
            self::fetchCveRecord($item['cve'], $item['key']);
            $read++;
        }

        return $read;
    }

    public static function fetchCveRecord(string $cveId, string $productKey): string
    {
        $url = CveRecordRules::recordUrl($cveId);
        $status = 'error';
        $products = null;
        if ($url !== null) {
            $error = null;
            $response = Http::request($url, ['Accept' => 'application/json'], $error);
            $decoded = $response['status'] === 200 ? json_decode($response['body'], true) : null;
            if ($response['status'] === 404) {
                $status = 'none';
            } elseif (is_array($decoded)) {
                $matches = CveRecordRules::matchingProducts($decoded, $productKey, $cveId);
                $status = $matches === [] ? 'none' : 'ok';
                $products = $matches === [] ? null : json_encode($matches);
            }
        }
        self::storeCveRecord($cveId, $productKey, $status, $products);

        return $status;
    }

    public static function storeCveRecord(string $cveId, string $productKey, string $status, ?string $products): void
    {
        global $DB;

        $DB->update(Tables::CVE_RECORDS, [
            'status'     => $status,
            'products'   => $products,
            'fetched_at' => date('Y-m-d H:i:s'),
        ], ['cve_id' => $cveId, 'product_key' => $productKey]);
    }

    /**
     * Rapprochement de toutes les versions : celles qui ont des CVE (gardées ou écartées) et les
     * versions installées des logiciels de la liste fixe qui ont des enregistrements CVE.
     */
    public static function reconcileAll(): void
    {
        global $DB;

        self::$cache = [];
        $pairs = [];
        foreach ([Tables::PARK_CVES, Tables::DISMISSALS] as $table) {
            foreach (
                $DB->request([
                    'SELECT'   => ['plugin_grcmanager_canonicalproducts_id', 'version'],
                    'DISTINCT' => true,
                    'FROM'     => $table,
                ]) as $row
            ) {
                $pairs[$row['plugin_grcmanager_canonicalproducts_id'] . "\0" . $row['version']] = [
                    (int) $row['plugin_grcmanager_canonicalproducts_id'],
                    (string) $row['version'],
                ];
            }
        }
        if (self::settings()['cna'] && self::recordsByKey() !== []) {
            foreach (ParkVulnerabilitySync::watchedVersions() as $version) {
                if (CveRecordRules::productKeyForPrefix($version['prefix']) !== '') {
                    $pairs[$version['canonical_id'] . "\0" . $version['version']] = [
                        $version['canonical_id'],
                        $version['version'],
                    ];
                }
            }
        }
        self::$cache = [
            'settings' => self::settings(),
            'prefixes' => ParkVulnerabilitySync::prefixByCanonicalProduct(),
        ];
        foreach (array_chunk($pairs, self::RECONCILE_BATCH) as $batch) {
            self::preload($batch);
            foreach ($batch as [$canonicalId, $version]) {
                self::reconcile($canonicalId, $version);
            }
        }
        self::$cache = [];
    }

    /**
     * Issue #2042 : lit en une fois ce que reconcile() lit pour chaque version : CVE retenues, CVE écartées,
     * correctifs et critères CPE de ces CVE.
     *
     * @param list<array{int, string}> $pairs
     */
    private static function preload(array $pairs): void
    {
        global $DB;

        $rows = [];
        foreach ($pairs as [$canonicalId, $version]) {
            // Comparaison SQL sans casse ni accents : seules les versions en ASCII se retrouvent sûrement en PHP.
            if (preg_match('/^[\x21-\x7e]+$/', $version) === 1) {
                $rows[self::pairKey($canonicalId, $version)] = [Tables::PARK_CVES => [], Tables::DISMISSALS => []];
            }
        }
        $cveIds = [];
        foreach ([Tables::PARK_CVES, Tables::DISMISSALS] as $table) {
            foreach (
                $DB->request([
                    'FROM'  => $table,
                    'WHERE' => [
                        'plugin_grcmanager_canonicalproducts_id' => array_values(array_unique(array_column($pairs, 0))),
                        'version'                                => array_values(array_unique(array_column($pairs, 1))),
                    ],
                ]) as $row
            ) {
                $key = self::pairKey((int) $row['plugin_grcmanager_canonicalproducts_id'], (string) $row['version']);
                if (isset($rows[$key])) {
                    $rows[$key][$table][] = $row;
                    $cveIds[(string) $row['cve_id']] = (string) $row['cve_id'];
                }
            }
        }
        $cveIds = array_values($cveIds);
        self::$cache = [
            'rows'  => $rows,
            'fixes' => (self::$cache['settings'] ?? self::settings())['distro'] ? self::fixesFor($cveIds) : [],
            'cpes'  => self::affectedCpes($cveIds),
            'cves'  => array_fill_keys($cveIds, true),
        ] + self::$cache;
    }

    private static function pairKey(int $canonicalId, string $version): string
    {
        return $canonicalId . "\0" . strtolower(rtrim($version, ' '));
    }

    /**
     * Lignes d'une table pour une version : celles déjà lues par preload(), une seule fois (reconcile() les modifie
     * ensuite), sinon la base.
     *
     * @return iterable<array<string, mixed>>
     */
    private static function rowsOf(string $table, int $canonicalId, string $version): iterable
    {
        global $DB;

        $key = self::pairKey($canonicalId, $version);
        if (isset(self::$cache['rows'][$key][$table])) {
            $rows = self::$cache['rows'][$key][$table];
            unset(self::$cache['rows'][$key][$table]);

            return $rows;
        }

        return $DB->request([
            'FROM'  => $table,
            'WHERE' => ['plugin_grcmanager_canonicalproducts_id' => $canonicalId, 'version' => $version],
        ]);
    }

    /**
     * Ce que preload() a lu pour ces CVE, complété par $read pour les autres.
     *
     * @template T
     * @param list<string> $cveIds
     * @param callable(list<string>): array<string, T> $read
     * @return array<string, T>
     */
    private static function ofCves(string $what, array $cveIds, callable $read): array
    {
        $known = array_intersect_key(array_flip($cveIds), self::$cache['cves'] ?? []);

        return array_intersect_key(self::$cache[$what] ?? [], $known)
            + $read(array_values(array_diff($cveIds, array_map('strval', array_keys($known)))));
    }

    /**
     * Rapprochement d'une version installée : CVE de NVD et du CNA, puis écart de celles que la
     * distribution a corrigées. Seules les différences sont écrites.
     */
    public static function reconcile(int $canonicalId, string $version): void
    {
        global $DB;

        $pair = ['plugin_grcmanager_canonicalproducts_id' => $canonicalId, 'version' => $version];
        $settings = self::$cache['settings'] ?? self::settings();
        $current = [];
        $currentPlatforms = [];
        foreach (self::rowsOf(Tables::PARK_CVES, $canonicalId, $version) as $row) {
            $current[(string) $row['cve_id']] = (string) ($row['origin'] ?? self::ORIGIN_NVD);
            $currentPlatforms[(string) $row['cve_id']] = (string) ($row['platforms'] ?? '');
        }
        $dismissed = [];
        foreach (self::rowsOf(Tables::DISMISSALS, $canonicalId, $version) as $row) {
            $dismissed[(string) $row['cve_id']] = [
                'origin'  => (string) $row['origin'],
                'reasons' => (string) $row['reasons'],
            ];
        }

        $candidates = [];
        foreach ($current + array_map(static fn (array $d): string => $d['origin'], $dismissed) as $cveId => $origin) {
            if ($origin === self::ORIGIN_NVD) {
                $candidates[$cveId] = self::ORIGIN_NVD;
            }
        }
        if ($settings['cna']) {
            foreach (self::cnaAffected($canonicalId, $version) as $cveId) {
                $candidates[$cveId] ??= self::ORIGIN_CNA;
            }
        }

        $fixes = $settings['distro']
            ? self::ofCves('fixes', array_keys($candidates), self::fixesFor(...))
            : [];
        $machines = $fixes === [] ? null : self::machineReleases($canonicalId, $version);
        // Issue #1620 : systèmes visés par chaque CVE pour cette version (critères CPE de NVD).
        $platforms = self::platformsFor($canonicalId, $version, array_keys($candidates));
        $machinePlatforms = null;
        $wantedPark = [];
        $wantedPlatforms = [];
        $wantedDismissed = [];
        foreach ($candidates as $cveId => $origin) {
            $reasons = $machines === null || !isset($fixes[$cveId]) ? null : DistroFixRules::verdict(
                $version,
                $machines['releases'],
                $machines['all_known'],
                $machines['packages'],
                $fixes[$cveId]
            );
            $cvePlatforms = $platforms[$cveId] ?? [];
            if ($reasons === null && $cvePlatforms !== []) {
                // Aucune machine de la version sur un système visé (tous connus) : CVE écartée.
                $machinePlatforms ??= self::machinePlatforms($canonicalId, $version);
                if (CpePlatform::noneApplies($cvePlatforms, $machinePlatforms)) {
                    $reasons = [['platforms' => $cvePlatforms]];
                }
            }
            if ($reasons === null) {
                $wantedPark[$cveId] = $origin;
                $wantedPlatforms[$cveId] = CpePlatform::encode($cvePlatforms);
            } else {
                $wantedDismissed[$cveId] = ['origin' => $origin, 'reasons' => (string) json_encode($reasons)];
            }
        }

        foreach ($current as $cveId => $origin) {
            if (($wantedPark[$cveId] ?? null) !== $origin) {
                $DB->delete(Tables::PARK_CVES, $pair + ['cve_id' => $cveId]);
                unset($current[$cveId]);
            } elseif (($currentPlatforms[$cveId] ?? '') !== $wantedPlatforms[$cveId]) {
                $DB->update(
                    Tables::PARK_CVES,
                    ['platforms' => $wantedPlatforms[$cveId]],
                    $pair + ['cve_id' => $cveId]
                );
            }
        }
        foreach ($wantedPark as $cveId => $origin) {
            if (!isset($current[$cveId])) {
                $DB->insert(Tables::PARK_CVES, $pair + [
                    'cve_id'    => $cveId,
                    'origin'    => $origin,
                    'platforms' => $wantedPlatforms[$cveId],
                ]);
            }
        }
        foreach ($dismissed as $cveId => $row) {
            if (($wantedDismissed[$cveId] ?? null) !== $row) {
                $DB->delete(Tables::DISMISSALS, $pair + ['cve_id' => $cveId]);
                unset($dismissed[$cveId]);
            }
        }
        foreach ($wantedDismissed as $cveId => $row) {
            if (!isset($dismissed[$cveId])) {
                $DB->insert(Tables::DISMISSALS, $pair + [
                    'cve_id'        => $cveId,
                    'origin'        => $row['origin'],
                    'reasons'       => $row['reasons'],
                    'date_creation' => date('Y-m-d H:i:s'),
                ]);
            }
        }
    }

    /**
     * Issue #1620 : systèmes visés par les CVE données pour une version d'un produit du catalogue,
     * d'après les critères CPE du cache d'enrichissement (liste vide : tous). Seuls les produits
     * applicatifs (`cpe:2.3:a:`) sont concernés : `target_sw` y désigne le système hôte.
     *
     * @param list<string> $cveIds
     * @return array<string, list<string>>
     */
    private static function platformsFor(int $canonicalId, string $version, array $cveIds): array
    {
        $prefixes = self::$cache['prefixes'] ?? ParkVulnerabilitySync::prefixByCanonicalProduct();
        $prefix = $prefixes[$canonicalId] ?? '';
        if ($cveIds === [] || !str_starts_with($prefix, 'cpe:2.3:a:')) {
            return [];
        }
        $queryVersion = ParkVulnerabilityRules::queryVersion($version);
        $platforms = [];
        foreach (self::ofCves('cpes', $cveIds, self::affectedCpes(...)) as $cveId => $json) {
            $affected = json_decode($json, true);
            if (!is_array($affected)) {
                continue;
            }
            $criteria = array_values(array_filter($affected, static fn ($cpe): bool => is_array($cpe)
                && is_string($cpe['cpe23_uri'] ?? null)));
            $platforms[$cveId] = CpePlatform::platformsFor($criteria, $prefix, $queryVersion);
        }

        return $platforms;
    }

    /**
     * Critères CPE (JSON) du cache d'enrichissement, par CVE.
     *
     * @param list<string> $cveIds
     * @return array<string, string>
     */
    private static function affectedCpes(array $cveIds): array
    {
        global $DB;

        if ($cveIds === []) {
            return [];
        }
        $cpes = [];
        foreach (
            $DB->request([
                'SELECT' => ['cve_id', 'affected_cpes'],
                'FROM'   => 'glpi_plugin_grcmanager_cveenrichments',
                'WHERE'  => ['cve_id' => $cveIds, 'fetch_status' => 'ok'],
            ]) as $row
        ) {
            $cpes[(string) $row['cve_id']] = (string) ($row['affected_cpes'] ?? '');
        }

        return $cpes;
    }

    /**
     * Issue #1620 : système de chaque machine qui porte cette version (logiciels installés), null
     * pour un système inconnu ou non classable.
     *
     * @return list<?string>
     */
    private static function machinePlatforms(int $canonicalId, string $version): array
    {
        return array_map(
            static fn (array $system): ?string => CpePlatform::ofOperatingSystem($system[0]),
            self::machineSystems($canonicalId, $version)['systems']
        );
    }

    /**
     * Remplace les CVE que NVD donne pour une version (ParkVulnerabilitySync::checkVersion()),
     * puis rapproche la version.
     *
     * @param list<string> $cveIds
     */
    public static function replaceNvdCves(int $canonicalId, string $version, array $cveIds): void
    {
        global $DB;

        $pair = ['plugin_grcmanager_canonicalproducts_id' => $canonicalId, 'version' => $version];
        $DB->delete(Tables::PARK_CVES, $pair + ['origin' => self::ORIGIN_NVD]);
        $DB->delete(Tables::DISMISSALS, $pair + ['origin' => self::ORIGIN_NVD]);
        if ($cveIds !== []) {
            // Une CVE trouvée par le CNA puis par NVD devient une CVE de NVD.
            $DB->delete(Tables::PARK_CVES, $pair + ['cve_id' => $cveIds]);
            $DB->delete(Tables::DISMISSALS, $pair + ['cve_id' => $cveIds]);
        }
        foreach ($cveIds as $cveId) {
            $DB->insert(Tables::PARK_CVES, $pair + ['cve_id' => $cveId, 'origin' => self::ORIGIN_NVD]);
        }
        self::reconcile($canonicalId, $version);
    }

    /**
     * CVE écartées, une ligne par CVE et produit, pour l'écran des vulnérabilités du parc : versions
     * et machines dans les entités données, raisons (distribution, version corrigée).
     *
     * @param array<string, mixed> $entityCriteria
     * @return list<array{cve_id: string, product: string, versions: list<string>, machines: int,
     *     reasons: list<array{kind: string, label: string, package: string, fixed: string}>}>
     *     kind : « distro » (corrigée par la distribution) ou « platform » (issue #1620, CVE qui ne
     *     vise que d'autres systèmes, label : ces systèmes).
     */
    public static function dismissedRows(array $entityCriteria): array
    {
        global $DB;

        $installs = [];
        foreach (ParkVulnerabilitySync::watchedVersions($entityCriteria) as $version) {
            $installs[$version['canonical_id'] . "\0" . $version['version']] = (int) $version['installs'];
        }
        $products = \GlpiPlugin\Grcmanager\CanonicalProduct::getTable();
        $rows = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    Tables::DISMISSALS . '.plugin_grcmanager_canonicalproducts_id AS canonical_id',
                    Tables::DISMISSALS . '.version',
                    Tables::DISMISSALS . '.cve_id',
                    Tables::DISMISSALS . '.reasons',
                    "$products.manufacturer",
                    "$products.product",
                ],
                'FROM'       => Tables::DISMISSALS,
                'INNER JOIN' => [
                    $products => ['FKEY' => [
                        Tables::DISMISSALS => 'plugin_grcmanager_canonicalproducts_id',
                        $products          => 'id',
                    ]],
                ],
                'ORDER'      => [Tables::DISMISSALS . '.cve_id DESC'],
            ]) as $row
        ) {
            $machines = $installs[$row['canonical_id'] . "\0" . $row['version']] ?? 0;
            if ($machines === 0) {
                continue;
            }
            $key = $row['cve_id'] . "\0" . $row['canonical_id'];
            $label = \GlpiPlugin\Grcmanager\ParkVulnerability::productLabel(
                (string) $row['manufacturer'],
                (string) $row['product']
            );
            $rows[$key] ??= [
                'cve_id'   => (string) $row['cve_id'],
                'product'  => $label,
                'versions' => [],
                'machines' => 0,
                'reasons'  => [],
            ];
            $rows[$key]['versions'][] = (string) $row['version'];
            $rows[$key]['machines'] += $machines;
            $reasons = json_decode((string) $row['reasons'], true);
            foreach (is_array($reasons) ? $reasons : [] as $reason) {
                if (!is_array($reason)) {
                    continue;
                }
                if (is_array($reason['platforms'] ?? null)) {
                    // Issue #1620 : CVE qui ne vise que d'autres systèmes que ceux des machines.
                    $item = [
                        'kind'    => 'platform',
                        'label'   => implode(', ', array_map(
                            static fn ($p): string => CpePlatform::label((string) $p),
                            $reason['platforms']
                        )),
                        'package' => '',
                        'fixed'   => '',
                    ];
                    if (!in_array($item, $rows[$key]['reasons'], true)) {
                        $rows[$key]['reasons'][] = $item;
                    }
                    continue;
                }
                $item = [
                    'kind'    => 'distro',
                    'label'   => DistroFixRules::releaseLabel(
                        (string) ($reason['distro'] ?? ''),
                        (string) ($reason['release'] ?? '')
                    ),
                    'package' => (string) ($reason['package'] ?? ''),
                    'fixed'   => (string) ($reason['fixed'] ?? ''),
                ];
                if (!in_array($item, $rows[$key]['reasons'], true)) {
                    $rows[$key]['reasons'][] = $item;
                }
            }
        }

        return array_values($rows);
    }

    /**
     * État des deux sources pour l'écran : réglages, dernières lectures.
     *
     * @return array{distro: bool, cna: bool, distro_records: int, cna_records: int, products: list<string>}
     */
    public static function status(): array
    {
        global $DB;

        $settings = self::settings();
        $labels = array_column(CveRecordRules::PRODUCTS, 'label');

        return $settings + [
            'distro_records' => $DB->request(['FROM' => Tables::DISTRO_CHECKS, 'WHERE' => ['status' => 'ok']])->count(),
            'cna_records'    => $DB->request(['FROM' => Tables::CVE_RECORDS, 'WHERE' => ['status' => 'ok']])->count(),
            'products'       => $labels,
        ];
    }

    /**
     * CVE du CNA qui touchent cette version d'un produit de la liste fixe.
     *
     * @return list<string>
     */
    private static function cnaAffected(int $canonicalId, string $version): array
    {
        $prefixes = self::$cache['prefixes'] ?? ParkVulnerabilitySync::prefixByCanonicalProduct();
        $prefix = $prefixes[$canonicalId] ?? '';
        $key = $prefix === '' ? '' : CveRecordRules::productKeyForPrefix($prefix);
        if ($key === '') {
            return [];
        }
        $affected = [];
        foreach (self::recordsByKey()[$key] ?? [] as $cveId => $matches) {
            if (CveRecordRules::evaluate($matches, $version)['status'] === CveRecordRules::AFFECTED) {
                $affected[] = (string) $cveId;
            }
        }

        return $affected;
    }

    /**
     * Produits retenus des enregistrements CVE lus, par logiciel de la liste fixe et par CVE.
     *
     * @return array<string, array<string, list<array{provider: string, container: string, product: array<mixed>}>>>
     */
    private static function recordsByKey(): array
    {
        global $DB;

        if (isset(self::$cache['records'])) {
            return self::$cache['records'];
        }
        $records = [];
        foreach ($DB->request(['FROM' => Tables::CVE_RECORDS, 'WHERE' => ['status' => 'ok']]) as $row) {
            $matches = json_decode((string) $row['products'], true);
            if (is_array($matches) && $matches !== []) {
                /** @var list<array{provider: string, container: string, product: array<mixed>}> $matches */
                $records[(string) $row['product_key']][(string) $row['cve_id']] = $matches;
            }
        }
        if (isset(self::$cache['settings'])) {
            self::$cache['records'] = $records;
        }

        return $records;
    }

    /**
     * Correctifs connus des CVE données.
     *
     * @param list<string> $cveIds
     * @return array<string, list<array{ecosystem: string, package: string, fixed: string,
     *     events: list<list<array<string, string>>>, versions: list<string>, binaries: list<string>}>>
     */
    private static function fixesFor(array $cveIds): array
    {
        global $DB;

        if ($cveIds === []) {
            return [];
        }
        $fixes = [];
        foreach ($DB->request(['FROM' => Tables::DISTRO_FIXES, 'WHERE' => ['cve_id' => $cveIds]]) as $row) {
            $affected = json_decode((string) $row['affected'], true);
            $affected = is_array($affected) ? $affected : [];
            $fixes[(string) $row['cve_id']][] = [
                'ecosystem' => (string) $row['ecosystem'],
                'package'   => (string) $row['package'],
                'fixed'     => (string) $row['fixed_version'],
                'events'    => is_array($affected['events'] ?? null) ? $affected['events'] : [],
                'versions'  => is_array($affected['versions'] ?? null) ? $affected['versions'] : [],
                'binaries'  => is_array($affected['binaries'] ?? null) ? $affected['binaries'] : [],
            ];
        }

        return $fixes;
    }

    /**
     * Versions de distribution des machines qui portent cette version (logiciels installés), noms
     * des paquets concernés, et si toutes les machines ont un système Debian ou Ubuntu lisible.
     *
     * @return array{releases: list<array{distro: string, release: string}>, all_known: bool, packages: list<string>}
     */
    private static function machineReleases(int $canonicalId, string $version): array
    {
        $machines = self::machineSystems($canonicalId, $version);
        $result = ['releases' => [], 'all_known' => false, 'packages' => $machines['packages']];
        if ($machines['systems'] === []) {
            return $result;
        }
        $releases = [];
        $allKnown = true;
        foreach ($machines['systems'] as [$name, $osVersion]) {
            $release = DistroFixRules::machineRelease(
                OperatingSystemVersion::family($name),
                OperatingSystemVersion::release($name, $osVersion, '')
            );
            if ($release === null) {
                $allKnown = false;
                continue;
            }
            $releases[$release['distro'] . "\0" . $release['release']] = $release;
        }
        $result['releases'] = array_values($releases);
        $result['all_known'] = $allKnown;

        return $result;
    }

    /**
     * Système (nom, version) de chaque machine qui porte cette version d'un produit du catalogue
     * (logiciels installés ; chaînes vides si la machine n'a pas de système), et noms des
     * logiciels concernés. Issue #1350 : sert aussi aux plateformes de Chrome et d'Edge.
     *
     * @return array{systems: list<array{0: string, 1: string}>, packages: list<string>}
     */
    public static function machineSystems(int $canonicalId, string $version): array
    {
        global $DB;

        $aliases = [];
        foreach (
            $DB->request([
                'FROM'  => \GlpiPlugin\Grcmanager\ProductAlias::getTable(),
                'WHERE' => ['plugin_grcmanager_canonicalproducts_id' => $canonicalId],
            ]) as $row
        ) {
            $aliases[] = (string) $row['alias'];
        }
        $result = ['systems' => [], 'packages' => []];
        if ($aliases === []) {
            return $result;
        }
        $items = [];
        $packages = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    'glpi_items_softwareversions.itemtype',
                    'glpi_items_softwareversions.items_id',
                    'glpi_softwares.name AS software',
                ],
                'FROM'       => 'glpi_items_softwareversions',
                'INNER JOIN' => [
                    'glpi_softwareversions' => ['FKEY' => [
                        'glpi_items_softwareversions' => 'softwareversions_id',
                        'glpi_softwareversions'       => 'id',
                    ]],
                    'glpi_softwares' => ['FKEY' => [
                        'glpi_softwareversions' => 'softwares_id',
                        'glpi_softwares'        => 'id',
                    ]],
                ],
                'WHERE'      => [
                    'glpi_softwares.name'                          => $aliases,
                    'glpi_softwareversions.name'                   => $version,
                    'glpi_softwares.is_deleted'                    => 0,
                    'glpi_items_softwareversions.is_deleted'       => 0,
                    'glpi_items_softwareversions.is_deleted_item'  => 0,
                    'glpi_items_softwareversions.is_template_item' => 0,
                ],
            ]) as $row
        ) {
            $items[(string) $row['itemtype']][(int) $row['items_id']] = true;
            $packages[strtolower(trim((string) $row['software']))] = true;
        }
        $result['packages'] = array_keys($packages);
        if ($items === []) {
            return $result;
        }
        foreach ($items as $itemtype => $ids) {
            $systems = [];
            foreach (
                $DB->request([
                    'SELECT'    => [
                        OperatingSystemInventory::LINK_TABLE . '.items_id',
                        'glpi_operatingsystems.name AS os_name',
                        'glpi_operatingsystemversions.name AS os_version',
                    ],
                    'FROM'      => OperatingSystemInventory::LINK_TABLE,
                    'LEFT JOIN' => [
                        'glpi_operatingsystems' => ['FKEY' => [
                            OperatingSystemInventory::LINK_TABLE => 'operatingsystems_id',
                            'glpi_operatingsystems'              => 'id',
                        ]],
                        'glpi_operatingsystemversions' => ['FKEY' => [
                            OperatingSystemInventory::LINK_TABLE => 'operatingsystemversions_id',
                            'glpi_operatingsystemversions'       => 'id',
                        ]],
                    ],
                    'WHERE'     => [
                        OperatingSystemInventory::LINK_TABLE . '.itemtype'   => $itemtype,
                        OperatingSystemInventory::LINK_TABLE . '.items_id'   => array_keys($ids),
                        OperatingSystemInventory::LINK_TABLE . '.is_deleted' => 0,
                    ],
                    'ORDER'     => [OperatingSystemInventory::LINK_TABLE . '.id'],
                ]) as $row
            ) {
                $systems[(int) $row['items_id']] ??= [
                    (string) ($row['os_name'] ?? ''),
                    (string) ($row['os_version'] ?? ''),
                ];
            }
            foreach (array_keys($ids) as $id) {
                $result['systems'][] = $systems[$id] ?? ['', ''];
            }
        }

        return $result;
    }

    /**
     * Distributions (Debian, Ubuntu) présentes parmi les systèmes du parc.
     *
     * @return list<string>
     */
    private static function distrosInPark(): array
    {
        $distros = [];
        foreach (OperatingSystemInventory::counts() as $row) {
            $family = OperatingSystemVersion::family($row['software']);
            if (in_array($family, DistroFixRules::distros(), true)) {
                $distros[$family] = $family;
            }
        }

        return array_values($distros);
    }

    private static function saveDistroCheck(string $cveId, string $distro, string $status): void
    {
        global $DB;

        $key = ['cve_id' => $cveId, 'distro' => $distro];
        $fields = ['status' => $status, 'checked_at' => date('Y-m-d H:i:s')];
        if ($DB->request(['FROM' => Tables::DISTRO_CHECKS, 'WHERE' => $key])->count() > 0) {
            $DB->update(Tables::DISTRO_CHECKS, $fields, $key);
        } else {
            $DB->insert(Tables::DISTRO_CHECKS, $key + $fields);
        }
    }

    /**
     * Logiciel de la liste fixe à chercher dans NVD : jamais cherché, ou cherché depuis plus de
     * REFRESH_DAYS, le plus ancien d'abord ; chaîne vide sinon.
     */
    private static function dueSearch(): string
    {
        $keys = array_keys(CveRecordRules::PRODUCTS);
        $names = array_map(static fn (string $key): string => self::CONFIG_SEARCH_PREFIX . $key, $keys);
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, $names);
        $cutoff = date('Y-m-d H:i:s', strtotime('-' . self::REFRESH_DAYS . ' days'));
        $best = '';
        $bestDate = null;
        foreach ($keys as $key) {
            $last = (string) ($values[self::CONFIG_SEARCH_PREFIX . $key] ?? '');
            if ($last !== '' && $last >= $cutoff) {
                continue;
            }
            if ($bestDate === null || $last < $bestDate) {
                $best = $key;
                $bestDate = $last;
            }
        }

        return $best;
    }
}
