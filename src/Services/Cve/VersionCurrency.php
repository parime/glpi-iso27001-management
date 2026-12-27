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
use GlpiPlugin\Grcmanager\ActiveFleet;
use GlpiPlugin\Grcmanager\CanonicalProduct;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Install\ParkCveSourcesTables as Tables;
use GlpiPlugin\Grcmanager\ParkVulnerability;

/**
 * Issues #1350, #1351 et #1352 (partie de #1292, points 2, 4 et 5) : statut de chaque version
 * installée d'un logiciel surveillé (à jour, à mettre à jour, action requise, inconnu), avec sa
 * raison affichée à l'écran.
 *
 * - Chrome et Edge : version publiée par l'éditeur pour la plateforme des machines
 *   (VendorVersionRules), relue une fois par jour par la tâche des vulnérabilités du parc. Les
 *   requêtes sont les mêmes pour tout le monde : rien de l'inventaire n'est envoyé.
 * - Autres logiciels : référence faible, la version la plus récente trouvée dans GLPI.
 * - Statut et délai de déploiement : VersionCurrencyRules.
 *
 * NOTE : dépend du $DB et de Config de GLPI, hors de l'analyse en PHP pur comme
 * ParkCveSources.php (voir phpstan.neon.dist) ; les règles sont testées seules.
 */
final class VersionCurrency
{
    public const CONFIG_CONTEXT = 'plugin:grcmanager';

    public const CONFIG_VENDOR = 'park_vendor_versions';

    public const CONFIG_DELAY = 'park_update_delay_days';

    /** État de la dernière lecture des éditeurs (JSON : date et résultat par produit et plateforme). */
    private const CONFIG_STATUS = 'park_vendor_versions_status';

    /** Statuts des postes repris dans l'inventaire Ansible (issue #1359). */
    public const UPDATE_STATUSES = [VersionCurrencyRules::STATUS_TO_UPDATE, VersionCurrencyRules::STATUS_ACTION];

    /** Les listes des éditeurs sont relues une fois par jour au plus. */
    private const REFRESH_HOURS = 24;

    /**
     * @return array{vendor: bool, delay: int}
     */
    public static function settings(): array
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::CONFIG_VENDOR, self::CONFIG_DELAY]);

        // Activé par défaut : ne sert que si l'enrichissement NVD l'est (mêmes appels sortants).
        return [
            'vendor' => ($values[self::CONFIG_VENDOR] ?? '1') !== '0',
            'delay'  => VersionCurrencyRules::delayDays($values[self::CONFIG_DELAY] ?? null),
        ];
    }

    /**
     * @param array{vendor: bool, delay: mixed} $settings
     * @return array{vendor: bool, delay: int} Réglages enregistrés.
     */
    public static function saveSettings(array $settings): array
    {
        $saved = [
            'vendor' => $settings['vendor'],
            'delay'  => VersionCurrencyRules::delayDays($settings['delay']),
        ];
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [
            self::CONFIG_VENDOR => $saved['vendor'] ? '1' : '0',
            self::CONFIG_DELAY  => (string) $saved['delay'],
        ]);

        return $saved;
    }

    /**
     * Relit les versions publiées par Google et Microsoft (une fois par jour, sauf $force).
     *
     * @return int Listes lues.
     */
    public static function refreshVendorVersions(bool $force = false): int
    {
        if (!self::settings()['vendor']) {
            return 0;
        }
        $status = self::status();
        $last = strtotime($status['checked_at']);
        if (!$force && $last !== false && $last > time() - self::REFRESH_HOURS * 3600) {
            return 0;
        }
        $today = date('Y-m-d');
        $results = [VendorVersionRules::CHROME => [], VendorVersionRules::EDGE => []];
        $read = 0;
        foreach (VendorVersionRules::PLATFORMS as $platform) {
            $url = VendorVersionRules::chromeUrl($platform, $today);
            $decoded = $url === null ? null : self::fetchJson($url);
            $read++;
            $results[VendorVersionRules::CHROME][$platform] = $decoded === false
                ? ['ok' => false, 'reason' => 'error', 'version' => '', 'released' => '']
                : VendorVersionRules::parseChrome($decoded, $platform, $today);
        }
        $decoded = self::fetchJson(VendorVersionRules::edgeUrl());
        $read++;
        $edge = $decoded === false
            ? ['ok' => false, 'reason' => 'error', 'platforms' => []]
            : VendorVersionRules::parseEdge($decoded, $today);
        foreach (VendorVersionRules::PLATFORMS as $platform) {
            $results[VendorVersionRules::EDGE][$platform] = $edge['platforms'][$platform]
                ?? ['ok' => false, 'reason' => $edge['reason'], 'version' => '', 'released' => ''];
        }
        self::storeReferences($results);

        return $read;
    }

    /**
     * Enregistre les références lues ; une liste rejetée retire la référence de la plateforme
     * (aucune référence plutôt qu'une référence douteuse).
     *
     * @param array<string, array<string, array{ok: bool, reason: string, version: string, released: string}>> $results
     */
    public static function storeReferences(array $results): void
    {
        global $DB;

        $summary = [];
        foreach ($results as $product => $platforms) {
            foreach ($platforms as $platform => $result) {
                $summary[$product][$platform] = $result['ok'] ? 'ok' : $result['reason'];
                $DB->delete(Tables::VENDOR_VERSIONS, ['product' => $product, 'platform' => $platform]);
                if ($result['ok']) {
                    $DB->insert(Tables::VENDOR_VERSIONS, [
                        'product'     => $product,
                        'platform'    => $platform,
                        'version'     => $result['version'],
                        'released_at' => $result['released'],
                        'fetched_at'  => date('Y-m-d H:i:s'),
                    ]);
                }
            }
        }
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [
            self::CONFIG_STATUS => (string) json_encode(['checked_at' => date('Y-m-d H:i:s'), 'results' => $summary]),
        ]);
    }

    /**
     * État de la dernière lecture : date et résultat par produit et plateforme (« ok »,
     * « unexpected », « stale » ou « error »).
     *
     * @return array{checked_at: string, results: array<string, array<string, string>>}
     */
    public static function status(): array
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::CONFIG_STATUS]);
        $decoded = json_decode((string) ($values[self::CONFIG_STATUS] ?? ''), true);
        $results = [];
        foreach (is_array($decoded['results'] ?? null) ? $decoded['results'] : [] as $product => $platforms) {
            foreach (is_array($platforms) ? $platforms : [] as $platform => $result) {
                $results[(string) $product][(string) $platform] = (string) $result;
            }
        }

        return [
            'checked_at' => is_array($decoded) ? (string) ($decoded['checked_at'] ?? '') : '',
            'results'    => $results,
        ];
    }

    /**
     * Références des éditeurs encore valables (publiées depuis moins de 45 jours).
     *
     * @return array<string, array<string, array{version: string, released: string}>> Par produit et plateforme.
     */
    public static function references(string $today): array
    {
        global $DB;

        $limit = date('Y-m-d', (int) strtotime($today . ' -' . VendorVersionRules::MAX_AGE_DAYS . ' days'));
        $references = [];
        foreach ($DB->request(['FROM' => Tables::VENDOR_VERSIONS]) as $row) {
            $released = (string) ($row['released_at'] ?? '');
            if ($released === '' || strcmp($released, $limit) < 0) {
                continue;
            }
            $references[(string) $row['product']][(string) $row['platform']] = [
                'version'  => (string) $row['version'],
                'released' => $released,
            ];
        }

        return $references;
    }

    /**
     * Statut de chaque version installée des logiciels surveillés, dans les entités actives.
     *
     * @param array<string, mixed>|null $entityCriteria Null : entités actives de la session.
     * @return list<array{canonical_id: int, product: string, version: string, machines: int,
     *     status: string, reason: string, until: string, reference: string, strength: string,
     *     vendor: string, platform: string, released: string, max_cvss: float|null}>
     */
    public static function rows(?array $entityCriteria = null, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $settings = self::settings();
        $references = $settings['vendor'] ? self::references($today) : [];
        $visible = self::installedVersions(
            $entityCriteria ?? getEntitiesRestrictCriteria('glpi_items_softwareversions')
        );
        if ($visible === []) {
            return [];
        }
        // Référence faible : la version la plus récente de tout le parc, pas seulement des entités
        // affichées.
        $everywhere = [];
        foreach (self::installedVersions([]) as $version) {
            $everywhere[$version['canonical_id']][] = $version['version'];
        }
        $signals = self::exactSignals();
        $labels = self::labels(array_values(array_unique(array_column($visible, 'canonical_id'))));

        $rows = [];
        foreach ($visible as $installed) {
            $canonicalId = $installed['canonical_id'];
            $key = $canonicalId . "\0" . $installed['version'];
            $vendor = VendorVersionRules::productForPrefix($installed['prefix']);
            $reference = null;
            if ($vendor !== null && isset($references[$vendor])) {
                $chosen = VersionCurrencyRules::vendorReference(
                    $references[$vendor],
                    self::platforms($canonicalId, $installed['version'])
                );
                if ($chosen !== null) {
                    $reference = $chosen + ['strength' => VersionCurrencyRules::STRENGTH_VENDOR, 'vendor' => $vendor];
                }
            }
            if ($reference === null) {
                $newest = VersionCurrencyRules::newestVersion($everywhere[$canonicalId] ?? []);
                $reference = $newest === null ? null : [
                    'version'  => $newest,
                    'released' => '',
                    'platform' => '',
                    'strength' => VersionCurrencyRules::STRENGTH_WEAK,
                    'vendor'   => '',
                ];
            }
            $exact = $signals[$key] ?? ['kev' => false, 'max_cvss' => null];
            $result = VersionCurrencyRules::evaluate(
                $installed['version'],
                $reference,
                $exact,
                $settings['delay'],
                $today
            );
            $rows[] = $result + [
                'canonical_id' => $canonicalId,
                'product'      => $labels[$canonicalId] ?? '',
                'version'      => $installed['version'],
                'machines'     => $installed['installs'],
                'reference'    => $reference['version'] ?? '',
                'strength'     => $reference['strength'] ?? '',
                'vendor'       => $reference['vendor'] ?? '',
                'platform'     => $reference['platform'] ?? '',
                'released'     => $reference['released'] ?? '',
                'max_cvss'     => $exact['max_cvss'],
            ];
        }

        return VersionCurrencyRules::sort($rows);
    }

    /**
     * Issue #1359 : ordinateurs qui portent une version « à mettre à jour » ou « action requise »,
     * un groupe Ansible par logiciel, dans les entités actives (logiciels installés et ordinateurs).
     *
     * @param array<string, mixed>|null $entityCriteria Null : entités actives de la session.
     * @return array{groups: list<array{name: string, hosts: list<string>}>, skipped: int}
     *         skipped : ordinateurs écartés parce que leur nom n'est pas un nom d'hôte.
     */
    public static function ansibleGroups(?array $entityCriteria = null): array
    {
        global $DB;

        $versions = [];
        $labels = [];
        foreach (self::rows($entityCriteria) as $row) {
            if (in_array($row['status'], self::UPDATE_STATUSES, true)) {
                $versions[$row['canonical_id']][] = $row['version'];
                $labels[$row['canonical_id']] = $row['product'];
            }
        }
        // Entités : celles de l'installation et celles de l'ordinateur.
        $entityWhere = array_values(array_filter(
            $entityCriteria !== null ? [$entityCriteria] : [
                getEntitiesRestrictCriteria('glpi_items_softwareversions'),
                getEntitiesRestrictCriteria('glpi_computers'),
            ],
            static fn (array $criteria): bool => $criteria !== []
        ));
        $groups = [];
        $skipped = [];
        foreach ($versions as $canonicalId => $names) {
            $aliases = [];
            foreach (
                $DB->request([
                    'FROM'  => \GlpiPlugin\Grcmanager\ProductAlias::getTable(),
                    'WHERE' => ['plugin_grcmanager_canonicalproducts_id' => $canonicalId],
                ]) as $alias
            ) {
                $aliases[] = (string) $alias['alias'];
            }
            if ($aliases === []) {
                continue;
            }
            $hosts = [];
            foreach (
                $DB->request([
                    'SELECT'     => ['glpi_computers.id', 'glpi_computers.name'],
                    'DISTINCT'   => true,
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
                        'glpi_computers' => ['FKEY' => [
                            'glpi_items_softwareversions' => 'items_id',
                            'glpi_computers'              => 'id',
                            ['AND' => ['glpi_items_softwareversions.itemtype' => \Computer::class]],
                        ]],
                    ],
                    // Issue #1818 : postes du parc actif seulement.
                    'WHERE'      => ActiveFleet::restrict(array_merge([
                        'glpi_softwares.name'                          => $aliases,
                        'glpi_softwareversions.name'                   => $names,
                        'glpi_softwares.is_deleted'                    => 0,
                        'glpi_items_softwareversions.is_deleted'       => 0,
                        'glpi_items_softwareversions.is_deleted_item'  => 0,
                        'glpi_items_softwareversions.is_template_item' => 0,
                        'glpi_computers.is_deleted'                    => 0,
                        'glpi_computers.is_template'                   => 0,
                    ], $entityWhere), 'glpi_computers'),
                ]) as $computer
            ) {
                $name = trim((string) $computer['name']);
                if (AnsibleInventoryRules::isValidHost($name)) {
                    $hosts[$name] = $name;
                } else {
                    $skipped[(int) $computer['id']] = true;
                }
            }
            if ($hosts !== []) {
                $groups[] = [
                    'name'  => AnsibleInventoryRules::groupName($labels[$canonicalId] ?? '', (int) $canonicalId),
                    'hosts' => array_values($hosts),
                ];
            }
        }

        return ['groups' => $groups, 'skipped' => count($skipped)];
    }

    /**
     * Nombre de versions par statut, pour l'en-tête de la carte.
     *
     * @param list<array{status: string}> $rows
     * @return array<string, int>
     */
    public static function counts(array $rows): array
    {
        $counts = array_fill_keys(VersionCurrencyRules::STATUSES, 0);
        foreach ($rows as $row) {
            $counts[$row['status']] = ($counts[$row['status']] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * Versions installées des logiciels surveillés, hors systèmes d'exploitation (leur version de
     * référence est leur cycle de vie, voir EndOfLife).
     *
     * @param array<string, mixed> $entityCriteria
     * @return list<array{canonical_id: int, prefix: string, version: string, installs: int}>
     */
    private static function installedVersions(array $entityCriteria): array
    {
        $versions = [];
        foreach (ParkVulnerabilitySync::watchedVersions($entityCriteria) as $version) {
            if ($version['sources'] === ['os']) {
                continue;
            }
            $versions[] = [
                'canonical_id' => (int) $version['canonical_id'],
                'prefix'       => (string) $version['prefix'],
                'version'      => (string) $version['version'],
                'installs'     => (int) $version['installs'],
            ];
        }

        return $versions;
    }

    /**
     * Plateformes (windows, mac, linux) des machines qui portent la version ; vide si aucune
     * n'est reconnue.
     *
     * @return list<string>
     */
    private static function platforms(int $canonicalId, string $version): array
    {
        $platforms = [];
        foreach (ParkCveSources::machineSystems($canonicalId, $version)['systems'] as [$name]) {
            $platform = VendorVersionRules::platformForFamily(OperatingSystemVersion::family($name));
            if ($platform !== null) {
                $platforms[$platform] = $platform;
            }
        }

        return array_values($platforms);
    }

    /**
     * CVE qui touchent chaque version exacte : CVE exploitée (CISA KEV) et score CVSS le plus haut.
     *
     * @return array<string, array{kev: bool, max_cvss: float|null}> Par « produit \0 version ».
     */
    private static function exactSignals(): array
    {
        global $DB;

        $park = ParkVulnerabilitySync::PARK_CVES_TABLE;
        $signals = ParkVulnerabilitySync::SIGNALS_TABLE;
        $result = [];
        foreach (
            $DB->request([
                'SELECT'    => [
                    "$park.plugin_grcmanager_canonicalproducts_id AS canonical_id",
                    "$park.version",
                    'e.cvss_score',
                    "$signals.is_kev",
                ],
                'FROM'      => $park,
                'LEFT JOIN' => [
                    'glpi_plugin_grcmanager_cveenrichments AS e' => ['FKEY' => [$park => 'cve_id', 'e' => 'cve_id']],
                    $signals => ['FKEY' => [$park => 'cve_id', $signals => 'cve_id']],
                ],
            ]) as $row
        ) {
            $key = (int) $row['canonical_id'] . "\0" . (string) $row['version'];
            $result[$key] ??= ['kev' => false, 'max_cvss' => null];
            $result[$key]['kev'] = $result[$key]['kev'] || (bool) ($row['is_kev'] ?? false);
            if ($row['cvss_score'] !== null) {
                $result[$key]['max_cvss'] = max($result[$key]['max_cvss'] ?? 0.0, (float) $row['cvss_score']);
            }
        }

        return $result;
    }

    /**
     * @param list<int> $ids
     * @return array<int, string>
     */
    private static function labels(array $ids): array
    {
        global $DB;

        if ($ids === []) {
            return [];
        }
        $labels = [];
        foreach ($DB->request(['FROM' => CanonicalProduct::getTable(), 'WHERE' => ['id' => $ids]]) as $row) {
            $labels[(int) $row['id']] = ParkVulnerability::productLabel(
                (string) $row['manufacturer'],
                (string) $row['product']
            );
        }

        return $labels;
    }

    /**
     * Réponse JSON décodée, false si la lecture a échoué (réseau, statut HTTP, JSON illisible).
     */
    private static function fetchJson(string $url): mixed
    {
        $error = null;
        $response = Http::request($url, ['Accept' => 'application/json'], $error);
        if ($response['status'] !== 200) {
            return false;
        }
        $decoded = json_decode($response['body'], true);

        return $decoded === null && trim($response['body']) !== 'null' ? false : $decoded;
    }
}
