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
 * Issue #1620 : système d'exploitation cible (`target_sw`) des critères CPE d'une CVE.
 *
 * Un même produit NVD peut être vulnérable dans des plages de versions différentes selon le
 * système : CVE-2024-50570 sur fortinet:forticlient vise Windows de 7.2.0 à 7.2.7 et Linux de 7.0.0
 * à 7.2.8 (critères `cpe:2.3:a:fortinet:forticlient:*:*:*:*:*:windows:*:*` et `...:linux:*:*`).
 * La recherche par version (`virtualMatchString`) ne porte que sur l'éditeur, le produit et la
 * version : la 7.2.8 sous Windows recevait la CVE alors que seul le critère Linux la couvre.
 *
 * Structure lue (https://nvd.nist.gov/developers/vulnerabilities, objet `configurations`) :
 * `configurations[].nodes[].cpeMatch[]` avec `vulnerable`, `criteria` (CPE 2.3 à 13 champs :
 * cpe:2.3:part:vendor:product:version:update:edition:language:sw_edition:target_sw:target_hw:other)
 * et les bornes `versionStart*` / `versionEnd*`, déjà réduits par NvdCveParser::affectedCpes().
 *
 * Règle, prudente : parmi les critères vulnérables du produit dont la plage contient la version
 * installée (ou ne permet pas de conclure), si TOUS visent un système précis, la CVE ne vise que
 * ces systèmes. Un critère sans système précis (`*`, `-`) ou visant un environnement qui n'est pas
 * un système (wordpress, node.js...) la rend applicable partout. Aucun critère lisible : partout.
 * Côté machine, un système inconnu ou non classable reçoit toujours la CVE (comportement d'avant).
 *
 * Règles pures, sans base ni réseau, testées seules.
 */
final class CpePlatform
{
    public const WINDOWS = 'windows';

    public const LINUX = 'linux';

    public const MACOS = 'macos';

    public const IOS = 'ios';

    public const ANDROID = 'android';

    /** Index du champ `target_sw` dans un CPE 2.3 découpé sur les « : » non échappés. */
    private const TARGET_SW_INDEX = 10;

    private const UNESCAPED_COLON = '/(?<!\\\\):/';

    /** Familles de systèmes Linux reconnues par OperatingSystemVersion::family() (#780). */
    private const LINUX_FAMILIES = [
        'debian', 'ubuntu', 'rhel', 'centos', 'centos-stream', 'rocky-linux', 'almalinux',
        'alpine-linux', 'fedora', 'linuxmint', 'sles', 'oracle-linux', 'proxmox-ve',
    ];

    /**
     * Système visé par une valeur de `target_sw`, ou null si elle ne désigne pas un système.
     */
    public static function fromTargetSw(string $targetSw): ?string
    {
        $target = strtolower(trim($targetSw));
        if ($target === '' || $target === '*' || $target === '-') {
            return null;
        }
        if (str_starts_with($target, 'windows')) {
            return self::WINDOWS;
        }
        if ($target === 'linux' || str_starts_with($target, 'linux_') || str_ends_with($target, '_linux')) {
            return self::LINUX;
        }
        if (in_array($target, ['mac_os', 'mac_os_x', 'macos', 'macosx', 'mac', 'os_x', 'osx'], true)) {
            return self::MACOS;
        }
        if (in_array($target, ['iphone_os', 'ios', 'ipados', 'iphone'], true)) {
            return self::IOS;
        }
        if ($target === 'android') {
            return self::ANDROID;
        }

        return null;
    }

    /**
     * Système visé par un critère CPE 2.3 complet, ou null (tous systèmes).
     */
    public static function ofCriteria(string $cpe23Uri): ?string
    {
        $fields = preg_split(self::UNESCAPED_COLON, $cpe23Uri) ?: [];

        return self::fromTargetSw((string) ($fields[self::TARGET_SW_INDEX] ?? ''));
    }

    /**
     * Systèmes visés par une CVE pour une version installée d'un produit, ou liste vide si elle
     * s'applique à tous (voir la règle en tête de classe).
     *
     * @param list<array{
     *     cpe23_uri: string, version_start_including: ?string, version_start_excluding: ?string,
     *     version_end_including: ?string, version_end_excluding: ?string
     * }> $affectedCpes Critères vulnérables de la CVE (NvdCveParser).
     * @return list<string>
     */
    public static function platformsFor(array $affectedCpes, string $prefix, string $version): array
    {
        $prefix = strtolower($prefix);
        $platforms = [];
        $seen = false;
        foreach ($affectedCpes as $affected) {
            $uri = (string) ($affected['cpe23_uri'] ?? '');
            if (strtolower(CpeIdentity::prefixOf($uri)) !== $prefix) {
                continue;
            }
            if (CpeVersionMatch::evaluate($affected, $version) === CpeVersionMatch::EXCLUDED) {
                continue;
            }
            $seen = true;
            $platform = self::ofCriteria($uri);
            if ($platform === null) {
                return [];
            }
            $platforms[$platform] = $platform;
        }
        if (!$seen) {
            return [];
        }
        $platforms = array_values($platforms);
        sort($platforms);

        return $platforms;
    }

    /**
     * Système d'une machine d'après le nom de son système d'exploitation dans GLPI, ou null s'il est
     * inconnu ou non classable.
     */
    public static function ofOperatingSystem(string $osName): ?string
    {
        $name = strtolower(trim($osName));
        if ($name === '') {
            return null;
        }
        $family = OperatingSystemVersion::family($osName);
        if (str_starts_with($family, 'windows') || str_contains($name, 'windows')) {
            return self::WINDOWS;
        }
        if ($family === 'macos' || preg_match('/\b(mac ?os|os x|darwin)\b/', $name) === 1) {
            return self::MACOS;
        }
        if (in_array($family, self::LINUX_FAMILIES, true)) {
            return self::LINUX;
        }
        if (str_contains($name, 'android')) {
            return self::ANDROID;
        }
        if (preg_match('/\b(ios|ipados)\b/', $name) === 1) {
            return self::IOS;
        }
        $linux = '/\b(linux|debian|ubuntu|red ?hat|rhel|centos|fedora|suse|sles|rocky|alma|mint|alpine|kali)\b/';

        return preg_match($linux, $name) === 1 ? self::LINUX : null;
    }

    /**
     * La CVE s'applique-t-elle à une machine ? Liste vide (tous systèmes) ou système de la machine
     * inconnu : oui, par prudence.
     *
     * @param list<string> $platforms
     */
    public static function applies(array $platforms, ?string $machinePlatform): bool
    {
        return $platforms === [] || $machinePlatform === null || in_array($machinePlatform, $platforms, true);
    }

    /**
     * Aucune des machines n'est sur un système visé, et le système de chacune est connu : la CVE
     * peut être écartée pour toute la version. Sans machine ou avec un système inconnu : non.
     *
     * @param list<string> $platforms
     * @param list<?string> $machinePlatforms
     */
    public static function noneApplies(array $platforms, array $machinePlatforms): bool
    {
        if ($platforms === [] || $machinePlatforms === []) {
            return false;
        }
        foreach ($machinePlatforms as $machinePlatform) {
            if (self::applies($platforms, $machinePlatform)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<string> $platforms
     */
    public static function encode(array $platforms): string
    {
        $platforms = array_values(array_unique(array_filter($platforms, static fn (string $p): bool => $p !== '')));
        sort($platforms);

        return implode(',', $platforms);
    }

    /**
     * @return list<string>
     */
    public static function decode(?string $platforms): array
    {
        $list = array_values(array_filter(array_map('trim', explode(',', (string) $platforms))));
        sort($list);

        return $list;
    }

    /**
     * Systèmes d'une CVE sur plusieurs versions : liste vide dès qu'une version s'applique à tous.
     *
     * @param list<list<string>> $perVersion
     * @return list<string>
     */
    public static function union(array $perVersion): array
    {
        $all = [];
        foreach ($perVersion as $platforms) {
            if ($platforms === []) {
                return [];
            }
            $all = array_merge($all, $platforms);
        }

        return self::decode(self::encode($all));
    }

    /**
     * Libellé lisible d'un système (noms propres, non traduits).
     */
    public static function label(string $platform): string
    {
        return [
            self::WINDOWS => 'Windows',
            self::LINUX   => 'Linux',
            self::MACOS   => 'macOS',
            self::IOS     => 'iOS',
            self::ANDROID => 'Android',
        ][$platform] ?? $platform;
    }
}
