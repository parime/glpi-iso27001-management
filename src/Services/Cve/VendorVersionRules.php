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

/**
 * Issue #1350 (partie de #1292, point 2) : versions de référence publiées par les éditeurs de
 * Chrome et d'Edge, canal stable, par plateforme. Règles pures : adresses, lecture et contrôle
 * des réponses ; la lecture HTTP et le stockage sont dans VendorVersions.
 *
 * Chrome : API VersionHistory de Google,
 * https://developer.chrome.com/docs/web-platform/versionhistory/reference
 * - adresse `/v1/chrome/platforms/{platform}/channels/stable/versions/all/releases` ;
 * - filtre `fraction=1` (« 100 % des utilisateurs », déploiement complet : pas l'Early Stable)
 *   et `starttime>` (date RFC 3339) pour ne lire que les 45 derniers jours ;
 * - chaque publication (Release) porte `name`, `version`, `fraction` et `serving.startTime`.
 *
 * Edge : liste de mises à jour de Microsoft, `https://edgeupdates.microsoft.com/api/products/{canal}`,
 * adresse citée par Microsoft Learn (« Switch to a preview channel… », tableau des canaux :
 * https://learn.microsoft.com/microsoft-edge/webview2/how-to/set-preview-channel). Microsoft ne
 * décrit pas le format : chaque champ lu (`Product`, `Releases`, `Platform`, `ProductVersion`,
 * `PublishedTime`) est contrôlé et la réponse entière est rejetée au moindre écart, sans
 * supposition.
 *
 * Une liste dont la dernière publication date de plus de MAX_AGE_DAYS est rejetée (#1292).
 */
final class VendorVersionRules
{
    public const CHROME = 'chrome';

    public const EDGE = 'edge';

    public const PRODUCTS = [self::CHROME, self::EDGE];

    public const WINDOWS = 'windows';

    public const MAC = 'mac';

    public const LINUX = 'linux';

    public const PLATFORMS = [self::WINDOWS, self::MAC, self::LINUX];

    /** Une liste plus vieille que 45 jours est rejetée (#1292). */
    public const MAX_AGE_DAYS = 45;

    /**
     * Identité CPE 2.3 des produits (dictionnaire CPE de NVD) : `microsoft:edge_chromium` pour
     * Edge basé sur Chromium, `microsoft:edge` aussi employé par NVD pour le même navigateur.
     */
    private const PREFIXES = [
        'cpe:2.3:a:google:chrome'           => self::CHROME,
        'cpe:2.3:a:microsoft:edge_chromium' => self::EDGE,
        'cpe:2.3:a:microsoft:edge'          => self::EDGE,
    ];

    /** Plateformes de VersionHistory : « win », « mac », « linux » (liste de la référence). */
    private const CHROME_PLATFORMS = [
        self::WINDOWS => 'win',
        self::MAC     => 'mac',
        self::LINUX   => 'linux',
    ];

    /** Valeurs de `Platform` de la liste Edge ; les autres (iOS, Android) sont ignorées. */
    private const EDGE_PLATFORMS = [
        'Windows' => self::WINDOWS,
        'MacOS'   => self::MAC,
        'Linux'   => self::LINUX,
    ];

    /**
     * Familles de systèmes (ProductMatcher, KIND_OS) ramenées à une plateforme des éditeurs.
     */
    private const FAMILY_PLATFORMS = [
        'windows'        => self::WINDOWS,
        'windows-server' => self::WINDOWS,
        'macos'          => self::MAC,
        'debian'         => self::LINUX,
        'ubuntu'         => self::LINUX,
        'rhel'           => self::LINUX,
        'centos'         => self::LINUX,
        'centos-stream'  => self::LINUX,
        'rocky-linux'    => self::LINUX,
        'almalinux'      => self::LINUX,
        'fedora'         => self::LINUX,
        'linuxmint'      => self::LINUX,
        'sles'           => self::LINUX,
        'oracle-linux'   => self::LINUX,
    ];

    /** Version de Chrome et d'Edge : quatre nombres. */
    private const VERSION_PATTERN = '/^\d{1,5}(\.\d{1,6}){3}$/';

    private const RFC3339_PATTERN = '/^(\d{4}-\d{2}-\d{2})T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})$/';

    /** `PublishedTime` de la liste Edge (« 2026-12-05T10:18:00 », sans fuseau). */
    private const EDGE_TIME_PATTERN = '/^(\d{4}-\d{2}-\d{2})T\d{2}:\d{2}:\d{2}$/';

    private const CHROME_URL = 'https://versionhistory.googleapis.com/v1/chrome/platforms/%s'
        . '/channels/stable/versions/all/releases';

    /** Début du nom d'une publication (`name`) : plateforme, canal stable et version demandés. */
    private const CHROME_RELEASE_NAME = 'chrome/platforms/%s/channels/stable/versions/%s/releases/';

    private const EDGE_URL = 'https://edgeupdates.microsoft.com/api/products/stable';

    /**
     * Produit de l'éditeur d'un CPE (`cpe:2.3:a:google:chrome`), null pour un autre logiciel.
     */
    public static function productForPrefix(string $prefix): ?string
    {
        return self::PREFIXES[strtolower(trim($prefix))] ?? null;
    }

    /**
     * Plateforme d'une famille de systèmes (OperatingSystemVersion::family()), null si inconnue.
     */
    public static function platformForFamily(string $family): ?string
    {
        return self::FAMILY_PLATFORMS[$family] ?? null;
    }

    /**
     * Adresse VersionHistory des publications entièrement déployées depuis MAX_AGE_DAYS.
     *
     * @param string $today Date du jour (Y-m-d).
     */
    public static function chromeUrl(string $platform, string $today): ?string
    {
        $code = self::CHROME_PLATFORMS[$platform] ?? null;
        $since = self::shiftDate($today, -self::MAX_AGE_DAYS);
        if ($code === null || $since === null) {
            return null;
        }

        return sprintf(self::CHROME_URL, $code) . '?' . http_build_query([
            'filter'   => 'fraction=1,starttime>' . $since . 'T00:00:00Z',
            'order_by' => 'starttime desc',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public static function edgeUrl(): string
    {
        return self::EDGE_URL;
    }

    /**
     * Référence Chrome d'une plateforme : version de la publication entièrement déployée la plus
     * récente, datée de son premier déploiement complet.
     *
     * @param mixed $response Réponse JSON décodée.
     * @return array{ok: bool, reason: string, version: string, released: string}
     *         reason : « unexpected » (réponse inattendue), « stale » (rien depuis 45 jours).
     */
    public static function parseChrome(mixed $response, string $platform, string $today): array
    {
        $code = self::CHROME_PLATFORMS[$platform] ?? null;
        if ($code === null || !is_array($response)) {
            return self::rejected('unexpected');
        }
        // Sans publication, l'API renvoie un objet vide (pas de clé `releases`).
        $releases = $response['releases'] ?? [];
        if (!is_array($releases) || !array_is_list($releases)) {
            return self::rejected('unexpected');
        }
        $latest = null;
        $starts = [];
        foreach ($releases as $release) {
            $parsed = self::chromeRelease($release, $code);
            if ($parsed === null) {
                return self::rejected('unexpected');
            }
            [$version, $start, $date] = $parsed;
            if ($latest === null || strcmp($start, $latest[1]) > 0) {
                $latest = [$version, $start];
            }
            $starts[$version] = isset($starts[$version]) ? min($starts[$version], $date) : $date;
        }
        if ($latest === null) {
            return self::rejected('stale');
        }

        return self::fresh($latest[0], $starts[$latest[0]], $today);
    }

    /**
     * Références Edge par plateforme : version la plus haute publiée, datée de sa première
     * publication sur la plateforme.
     *
     * @param mixed $response Réponse JSON décodée.
     * @return array{ok: bool, reason: string, platforms: array<string, array{ok: bool, reason: string,
     *     version: string, released: string}>}
     */
    public static function parseEdge(mixed $response, string $today): array
    {
        $unexpected = ['ok' => false, 'reason' => 'unexpected', 'platforms' => []];
        if (!is_array($response) || !array_is_list($response)) {
            return $unexpected;
        }
        $stable = null;
        foreach ($response as $product) {
            if (!is_array($product) || !is_string($product['Product'] ?? null)) {
                return $unexpected;
            }
            if ($product['Product'] === 'Stable') {
                $stable = $product;
            }
        }
        $releases = $stable['Releases'] ?? null;
        if (!is_array($releases) || !array_is_list($releases)) {
            return $unexpected;
        }
        $best = [];
        foreach ($releases as $release) {
            if (
                !is_array($release)
                || !is_string($release['Platform'] ?? null)
                || !is_string($release['ProductVersion'] ?? null)
                || !is_string($release['PublishedTime'] ?? null)
            ) {
                return $unexpected;
            }
            $platform = self::EDGE_PLATFORMS[$release['Platform']] ?? null;
            if ($platform === null) {
                continue;
            }
            $version = $release['ProductVersion'];
            if (
                preg_match(self::VERSION_PATTERN, $version) !== 1
                || preg_match(self::EDGE_TIME_PATTERN, $release['PublishedTime'], $time) !== 1
                || !self::isDate($time[1])
            ) {
                return $unexpected;
            }
            $current = $best[$platform] ?? null;
            $order = $current === null ? 1 : self::compare($version, $current['version']);
            if ($order > 0) {
                $best[$platform] = ['version' => $version, 'released' => $time[1]];
            } elseif ($order === 0 && strcmp($time[1], $current['released']) < 0) {
                $best[$platform]['released'] = $time[1];
            }
        }
        $platforms = [];
        foreach (self::PLATFORMS as $platform) {
            $platforms[$platform] = isset($best[$platform])
                ? self::fresh($best[$platform]['version'], $best[$platform]['released'], $today)
                : self::rejected('stale');
        }

        return ['ok' => true, 'reason' => '', 'platforms' => $platforms];
    }

    /**
     * Compare deux versions faites de nombres séparés par des points (les nombres manquants valent
     * 0, comme dans VersionHistory) ; null si l'une n'en est pas une.
     */
    public static function compare(string $a, string $b): ?int
    {
        if (preg_match('/^\d+(\.\d+)*$/', $a) !== 1 || preg_match('/^\d+(\.\d+)*$/', $b) !== 1) {
            return null;
        }
        $left = array_map('intval', explode('.', $a));
        $right = array_map('intval', explode('.', $b));
        $count = max(count($left), count($right));
        for ($i = 0; $i < $count; $i++) {
            $order = ($left[$i] ?? 0) <=> ($right[$i] ?? 0);
            if ($order !== 0) {
                return $order;
            }
        }

        return 0;
    }

    /**
     * @return array{0: string, 1: string, 2: string}|null Version, début (RFC 3339) et date (Y-m-d).
     */
    private static function chromeRelease(mixed $release, string $code): ?array
    {
        if (!is_array($release)) {
            return null;
        }
        $version = $release['version'] ?? null;
        $name = $release['name'] ?? null;
        $start = is_array($release['serving'] ?? null) ? ($release['serving']['startTime'] ?? null) : null;
        $fraction = $release['fraction'] ?? null;
        if (
            !is_string($version) || !is_string($name) || !is_string($start)
            || preg_match(self::VERSION_PATTERN, $version) !== 1
            || !str_starts_with($name, sprintf(self::CHROME_RELEASE_NAME, $code, $version))
            || preg_match(self::RFC3339_PATTERN, $start, $time) !== 1
            || !self::isDate($time[1])
            // Le filtre demande fraction=1 : une autre valeur est une réponse inattendue.
            || !(is_int($fraction) || is_float($fraction)) || (float) $fraction !== 1.0
        ) {
            return null;
        }

        return [$version, $start, $time[1]];
    }

    /**
     * @return array{ok: bool, reason: string, version: string, released: string}
     */
    private static function fresh(string $version, string $released, string $today): array
    {
        $limit = self::shiftDate($today, -self::MAX_AGE_DAYS);
        if ($limit === null || strcmp($released, $limit) < 0) {
            return self::rejected('stale');
        }

        return ['ok' => true, 'reason' => '', 'version' => $version, 'released' => $released];
    }

    /**
     * @return array{ok: bool, reason: string, version: string, released: string}
     */
    private static function rejected(string $reason): array
    {
        return ['ok' => false, 'reason' => $reason, 'version' => '', 'released' => ''];
    }

    private static function isDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('UTC'));

        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    private static function shiftDate(string $date, int $days): ?string
    {
        if (!self::isDate($date)) {
            return null;
        }

        return (new \DateTimeImmutable($date, new \DateTimeZone('UTC')))
            ->modify(sprintf('%+d days', $days))
            ->format('Y-m-d');
    }
}
