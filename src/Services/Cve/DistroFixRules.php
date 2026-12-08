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
 * Issue #1338 : correctifs des distributions Debian et Ubuntu, au format OSV. PHP pur.
 *
 * Sources (publiques, gratuites) :
 * - Debian Security Tracker (https://security-tracker.debian.org/tracker/), publié au format OSV
 *   par OSV.dev : enregistrements `DEBIAN-CVE-<CVE>` ;
 * - Ubuntu CVE Tracker (https://ubuntu.com/security/cves), publié au format OSV par Canonical
 *   (https://github.com/canonical/ubuntu-security-notices) et repris par OSV.dev :
 *   enregistrements `UBUNTU-CVE-<CVE>`.
 * Un enregistrement se lit à l'adresse publique documentée par OSV.dev
 * (https://google.github.io/osv.dev/data/#data-dumps : `gs://osv-vulnerabilities/<ECOSYSTEM>/<ID>.json`,
 * servi en HTTPS par https://osv-vulnerabilities.storage.googleapis.com/<ECOSYSTEM>/<ID>.json).
 *
 * Format : spécification OSV, https://ossf.github.io/osv-schema/
 * - `affected[].package` : `ecosystem` « Debian:<version> » (« Debian:12 ») ou
 *   « Ubuntu:<AA.MM>[:LTS] » (« Ubuntu:22.04:LTS ») ; « Ubuntu:Pro:... » désigne les correctifs
 *   réservés à Ubuntu Pro (ESM), jamais retenus ici ; `name` est le paquet SOURCE ;
 * - `affected[].ranges[]` de type ECOSYSTEM : événements `introduced` (« 0 » = avant toute
 *   version), `fixed`, `last_affected`, `limit`, comparés selon l'ordre de l'écosystème (dpkg pour
 *   Debian et Ubuntu, DpkgVersion) ; `affected[].versions` : versions touchées énumérées ;
 * - `withdrawn` : enregistrement retiré, ignoré ;
 * - Ubuntu ajoute `affected[].ecosystem_specific.binaries[].binary_name` (paquets binaires).
 * L'évaluation (IsVulnerable, section « Evaluation » de la spécification) est reprise telle quelle
 * dans isAffected().
 *
 * Règle d'écart (verdict()) : une CVE n'est écartée pour une version installée que si CHAQUE
 * version de distribution des machines qui la portent a un enregistrement pour un des paquets
 * concernés, avec au moins un événement `fixed`, et que la version installée n'y est pas touchée.
 * Tout le reste (machine sans système connu, distribution absente, paquet absent, version non
 * comparable) garde la vulnérabilité : aucune supposition.
 */
final class DistroFixRules
{
    public const DEBIAN = 'debian';

    public const UBUNTU = 'ubuntu';

    /** Adresse publique des enregistrements OSV.dev (voir l'en-tête). */
    public const OSV_BUCKET_URL = 'https://osv-vulnerabilities.storage.googleapis.com/';

    /** Dossier OSV.dev et préfixe d'identifiant par distribution. */
    private const SOURCES = [
        self::DEBIAN => ['dir' => 'Debian', 'prefix' => 'DEBIAN-'],
        self::UBUNTU => ['dir' => 'Ubuntu', 'prefix' => 'UBUNTU-'],
    ];

    private const CVE_PATTERN = '/^CVE-\d{4}-\d{4,}$/';

    /**
     * Adresse de l'enregistrement OSV d'une CVE pour une distribution, null si l'identifiant
     * n'est pas celui d'une CVE (rien d'autre n'est jamais placé dans l'adresse).
     */
    public static function recordUrl(string $distro, string $cveId): ?string
    {
        if (!isset(self::SOURCES[$distro]) || preg_match(self::CVE_PATTERN, $cveId) !== 1) {
            return null;
        }
        $source = self::SOURCES[$distro];

        return self::OSV_BUCKET_URL . $source['dir'] . '/' . $source['prefix'] . $cveId . '.json';
    }

    /**
     * @return list<string>
     */
    public static function distros(): array
    {
        return array_keys(self::SOURCES);
    }

    /**
     * Version de distribution d'une machine, au sens des écosystèmes OSV : « 12 » pour Debian,
     * « 22.04 » pour Ubuntu ; null si le système n'est ni Debian ni Ubuntu ou si sa version ne se
     * lit pas. $family et $release viennent de OperatingSystemVersion::family() et release()
     * (« debian » et « 12.0 », « ubuntu » et « 22.04 »).
     *
     * @return array{distro: string, release: string}|null
     */
    public static function machineRelease(string $family, string $release): ?array
    {
        if ($family === self::DEBIAN && preg_match('/^(\d{1,2})(\.0)?$/', $release, $m) === 1) {
            return ['distro' => self::DEBIAN, 'release' => $m[1]];
        }
        if ($family === self::UBUNTU && preg_match('/^\d{2}\.\d{2}$/', $release) === 1) {
            return ['distro' => self::UBUNTU, 'release' => $release];
        }

        return null;
    }

    /**
     * L'écosystème OSV désigne-t-il cette version de distribution ? « Debian:12 » ;
     * « Ubuntu:22.04:LTS » ou « Ubuntu:24.10 » ; jamais « Ubuntu:Pro:... ».
     */
    public static function ecosystemMatches(string $ecosystem, string $distro, string $release): bool
    {
        if ($distro === self::DEBIAN) {
            return $ecosystem === 'Debian:' . $release;
        }
        if ($distro === self::UBUNTU) {
            return $ecosystem === 'Ubuntu:' . $release || $ecosystem === 'Ubuntu:' . $release . ':LTS';
        }

        return false;
    }

    /**
     * Entrées utiles d'un enregistrement OSV : une par écosystème Debian ou Ubuntu et par paquet,
     * avec ce qu'il faut pour l'évaluation. Enregistrement retiré, mal formé ou d'une autre CVE :
     * liste vide.
     *
     * @param array<mixed> $record Enregistrement OSV décodé.
     * @return list<array{ecosystem: string, package: string, fixed: string, events: list<list<array<string, string>>>,
     *     versions: list<string>, binaries: list<string>}>
     */
    public static function parseRecord(array $record, string $distro, string $cveId): array
    {
        $source = self::SOURCES[$distro] ?? null;
        if ($source === null || !empty($record['withdrawn'])) {
            return [];
        }
        $id = (string) ($record['id'] ?? '');
        $upstream = is_array($record['upstream'] ?? null) ? $record['upstream'] : [];
        if ($id !== $source['prefix'] . $cveId && !in_array($cveId, $upstream, true)) {
            return [];
        }
        $entries = [];
        foreach (is_array($record['affected'] ?? null) ? $record['affected'] : [] as $affected) {
            if (!is_array($affected) || !is_array($affected['package'] ?? null)) {
                continue;
            }
            $ecosystem = (string) ($affected['package']['ecosystem'] ?? '');
            $package = strtolower(trim((string) ($affected['package']['name'] ?? '')));
            if ($package === '' || !self::isDistroEcosystem($ecosystem, $distro)) {
                continue;
            }
            $ranges = [];
            $fixed = '';
            foreach (is_array($affected['ranges'] ?? null) ? $affected['ranges'] : [] as $range) {
                if (
                    !is_array($range)
                    || ($range['type'] ?? '') !== 'ECOSYSTEM'
                    || !is_array($range['events'] ?? null)
                ) {
                    continue;
                }
                $events = [];
                foreach ($range['events'] as $event) {
                    if (!is_array($event)) {
                        continue;
                    }
                    foreach (['introduced', 'fixed', 'last_affected', 'limit'] as $kind) {
                        if (isset($event[$kind]) && is_string($event[$kind])) {
                            $events[] = [$kind => $event[$kind]];
                            if ($kind === 'fixed') {
                                $fixed = $event[$kind];
                            }
                        }
                    }
                }
                if ($events !== []) {
                    $ranges[] = $events;
                }
            }
            $versions = array_values(array_filter(
                is_array($affected['versions'] ?? null) ? $affected['versions'] : [],
                'is_string'
            ));
            $binaries = [];
            $specific = is_array($affected['ecosystem_specific'] ?? null) ? $affected['ecosystem_specific'] : [];
            foreach (is_array($specific['binaries'] ?? null) ? $specific['binaries'] : [] as $binary) {
                if (is_array($binary) && is_string($binary['binary_name'] ?? null) && $binary['binary_name'] !== '') {
                    $binaries[strtolower($binary['binary_name'])] = true;
                }
            }
            $entries[] = [
                'ecosystem' => $ecosystem,
                'package'   => $package,
                'fixed'     => $fixed,
                'events'    => $ranges,
                'versions'  => $versions,
                'binaries'  => array_keys($binaries),
            ];
        }

        return $entries;
    }

    /**
     * IncludedInVersions() || IncludedInRanges() de la spécification OSV (section « Evaluation »),
     * avec l'ordre dpkg. null si une comparaison est impossible (version non valide) : l'appelant
     * garde alors la vulnérabilité.
     *
     * @param list<list<array<string, string>>> $ranges
     * @param list<string> $versions
     */
    public static function isAffected(string $version, array $ranges, array $versions): ?bool
    {
        if (!DpkgVersion::isValid($version)) {
            return null;
        }
        foreach ($versions as $listed) {
            if (DpkgVersion::compare($version, $listed) === 0) {
                return true;
            }
        }
        foreach ($ranges as $events) {
            $inRange = self::includedInRange($version, $events);
            if ($inRange !== false) {
                return $inRange;
            }
        }

        return false;
    }

    /**
     * Verdict pour une CVE et une version installée.
     *
     * @param list<array{distro: string, release: string}> $releases Versions de distribution des
     *        machines qui portent la version (une entrée par version distincte). Vide, ou une
     *        machine hors Debian/Ubuntu (l'appelant ne la met pas dans la liste et passe
     *        $allKnown = false) : jamais écartée.
     * @param list<string> $packages Noms des paquets installés de ce produit dans cette version.
     * @param list<array{ecosystem: string, package: string, fixed: string, events: list<list<array<string, string>>>,
     *     versions: list<string>, binaries: list<string>}> $entries Entrées des enregistrements de la CVE.
     * @return list<array{distro: string, release: string, package: string, fixed: string}>|null Les
     *         correctifs qui couvrent chaque version de distribution, ou null si la CVE reste.
     */
    public static function verdict(
        string $version,
        array $releases,
        bool $allKnown,
        array $packages,
        array $entries
    ): ?array {
        if (!$allKnown || $releases === [] || !DpkgVersion::isValid($version)) {
            return null;
        }
        $wanted = array_fill_keys(array_map('strtolower', $packages), true);
        $reasons = [];
        foreach ($releases as $release) {
            $covered = null;
            foreach ($entries as $entry) {
                if (!self::ecosystemMatches($entry['ecosystem'], $release['distro'], $release['release'])) {
                    continue;
                }
                $names = [$entry['package'], ...$entry['binaries']];
                if (array_intersect_key($wanted, array_fill_keys($names, true)) === []) {
                    continue;
                }
                $affected = self::isAffected($version, $entry['events'], $entry['versions']);
                if ($affected !== false || $entry['fixed'] === '') {
                    // Touchée, non comparable, ou sans correctif publié : la CVE reste.
                    return null;
                }
                $covered ??= [
                    'distro'  => $release['distro'],
                    'release' => $release['release'],
                    'package' => $entry['package'],
                    'fixed'   => $entry['fixed'],
                ];
            }
            if ($covered === null) {
                return null;
            }
            $reasons[] = $covered;
        }

        return $reasons;
    }

    /**
     * Libellé de la distribution pour l'écran : « Debian 12 », « Ubuntu 22.04 ».
     */
    public static function releaseLabel(string $distro, string $release): string
    {
        return ($distro === self::UBUNTU ? 'Ubuntu ' : 'Debian ') . $release;
    }

    private static function isDistroEcosystem(string $ecosystem, string $distro): bool
    {
        if ($distro === self::DEBIAN) {
            return preg_match('/^Debian:\d{1,2}$/', $ecosystem) === 1;
        }

        return preg_match('/^Ubuntu:\d{2}\.\d{2}(:LTS)?$/', $ecosystem) === 1;
    }

    /**
     * BeforeLimits() puis la boucle de IncludedInRanges() pour une plage, événements triés selon
     * l'ordre dpkg (« introduced: 0 » avant tout). null : comparaison impossible.
     *
     * @param list<array<string, string>> $events
     */
    private static function includedInRange(string $version, array $events): ?bool
    {
        $limits = [];
        $sortable = [];
        foreach ($events as $event) {
            $kind = (string) array_key_first($event);
            $value = $event[$kind];
            if ($kind === 'limit') {
                $limits[] = $value;
                continue;
            }
            if (!($kind === 'introduced' && $value === '0') && !DpkgVersion::isValid($value)) {
                return null;
            }
            $sortable[] = ['kind' => $kind, 'value' => $value];
        }
        if ($limits !== []) {
            $before = false;
            foreach ($limits as $limit) {
                $cmp = $limit === '*' ? -1 : DpkgVersion::compare($version, $limit);
                if ($cmp === null) {
                    return null;
                }
                $before = $before || $cmp < 0;
            }
            if (!$before) {
                return false;
            }
        }
        usort($sortable, static function (array $a, array $b): int {
            $zeroA = $a['kind'] === 'introduced' && $a['value'] === '0';
            $zeroB = $b['kind'] === 'introduced' && $b['value'] === '0';
            if ($zeroA || $zeroB) {
                return $zeroB <=> $zeroA;
            }

            return (int) DpkgVersion::compare($a['value'], $b['value']);
        });
        $vulnerable = false;
        foreach ($sortable as $event) {
            $isZero = $event['kind'] === 'introduced' && $event['value'] === '0';
            $cmp = $isZero ? 1 : (int) DpkgVersion::compare($version, $event['value']);
            if ($event['kind'] === 'introduced' && $cmp >= 0) {
                $vulnerable = true;
            } elseif ($event['kind'] === 'fixed' && $cmp >= 0) {
                $vulnerable = false;
            } elseif ($event['kind'] === 'last_affected' && $cmp > 0) {
                $vulnerable = false;
            }
        }

        return $vulnerable;
    }
}
