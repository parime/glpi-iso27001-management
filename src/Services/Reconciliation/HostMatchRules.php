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

namespace GlpiPlugin\Grcmanager\Services\Reconciliation;

/**
 * Issue #945 : rapprochement d'un hôte vu par un outil extérieur (supervision, journalisation,
 * sauvegarde) avec un actif GLPI, sans base de données. Règles communes aux modules
 * ZabbixMonitoring (#836), LogCoverage (#853) et BackupCoverage (#838), qui gardent chacun leur
 * propre point d'entrée (ZabbixRules::match(), LogCoverageRules::match()) pour leurs appels.
 *
 * Ordre : numéro de série (s'il est fourni), noms complets, noms courts (sans le domaine), puis
 * adresses. Insensible à la casse.
 */
final class HostMatchRules
{
    /** Numéros de série trop génériques pour rapprocher un hôte. */
    public const GENERIC_SERIALS = [
        'to be filled by o.e.m.', 'default string', 'system serial number', 'none', 'n/a', '0', '123456789',
    ];

    /** Longueur minimale d'un numéro de série utilisable. */
    private const MIN_SERIAL_LENGTH = 4;

    /**
     * Nom d'hôte comparable : minuscules, sans le domaine. Une adresse IP est gardée entière.
     */
    public static function normalizeHost(string $host): string
    {
        $host = mb_strtolower(trim($host));
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $host;
        }
        $short = strstr($host, '.', true);

        return $short !== false && $short !== '' ? $short : $host;
    }

    /**
     * Numéro de série comparable (minuscules), ou '' s'il est trop court ou générique.
     */
    public static function usableSerial(string $serial): string
    {
        $serial = mb_strtolower(trim($serial));

        return mb_strlen($serial) >= self::MIN_SERIAL_LENGTH && !in_array($serial, self::GENERIC_SERIALS, true)
            ? $serial : '';
    }

    /**
     * Actif critique : classification C/I/D élevée sur au moins un axe, ou publié sur Internet
     * (même définition pour les correctifs, la journalisation, les sauvegardes et la supervision).
     */
    public static function isCritical(
        string $confidentiality,
        string $integrity,
        string $availability,
        bool $exposed
    ): bool {
        return $exposed || in_array('high', [$confidentiality, $integrity, $availability], true);
    }

    /**
     * Index de rapprochement d'une liste d'actifs : numéros de série uniques (un numéro porté par
     * deux actifs est écarté), noms complets et courts (le premier actif l'emporte), adresses.
     *
     * @param array<string, array{name: string, serial?: string}> $assets par clé « type:id »
     * @param array<string, string> $addresses adresse => clé, déjà lue dans l'inventaire
     * @return array{serials: array<string, string>, names: array<string, string>, ips: array<string, string>}
     */
    public static function index(array $assets, array $addresses = []): array
    {
        $names = [];
        $serials = [];
        $duplicates = [];
        foreach ($assets as $key => $asset) {
            $name = mb_strtolower(trim((string) $asset['name']));
            if ($name !== '') {
                $names[$name] ??= $key;
                $names[self::normalizeHost($name)] ??= $key;
            }
            $serial = self::usableSerial((string) ($asset['serial'] ?? ''));
            if ($serial !== '') {
                if (isset($serials[$serial])) {
                    $duplicates[$serial] = true;
                }
                $serials[$serial] = $key;
            }
        }
        foreach (array_keys($duplicates) as $serial) {
            unset($serials[$serial]);
        }
        $ips = [];
        foreach ($addresses as $address => $key) {
            $address = mb_strtolower(trim((string) $address));
            if ($address !== '') {
                $ips[$address] ??= $key;
            }
        }

        return ['serials' => $serials, 'names' => $names, 'ips' => $ips];
    }

    /**
     * Rapproche un hôte d'un actif. Clé « type:id » de l'actif, ou null.
     *
     * @param list<string> $names     noms de l'hôte (nom technique, nom visible, noms DNS)
     * @param list<string> $addresses adresses IP de l'hôte (ou nom tenu pour une adresse)
     * @param array<string, string> $bySerial numéro de série en minuscules => clé
     * @param array<string, string> $byName   nom en minuscules (complet et court) => clé
     * @param array<string, string> $byIp     adresse en minuscules => clé
     */
    public static function match(
        string $serial,
        array $names,
        array $addresses,
        array $bySerial,
        array $byName,
        array $byIp
    ): ?string {
        $serial = mb_strtolower(trim($serial));
        if ($serial !== '' && isset($bySerial[$serial])) {
            return $bySerial[$serial];
        }
        foreach ($names as $name) {
            $full = mb_strtolower(trim($name));
            if ($full !== '' && isset($byName[$full])) {
                return $byName[$full];
            }
        }
        foreach ($names as $name) {
            $short = self::normalizeHost($name);
            if ($short !== '' && isset($byName[$short])) {
                return $byName[$short];
            }
        }
        foreach ($addresses as $address) {
            $address = mb_strtolower(trim($address));
            if ($address !== '' && isset($byIp[$address])) {
                return $byIp[$address];
            }
        }

        return null;
    }

    /**
     * Issue #1969 : tous les actifs qui portent chaque nom, complet puis court, pour uniqueMatch().
     *
     * @param array<string, array<string, mixed>> $assets par clé « type:id »
     * @return array{full: array<string, list<string>>, short: array<string, list<string>>}
     */
    public static function nameOwners(array $assets): array
    {
        $owners = ['full' => [], 'short' => []];
        foreach ($assets as $key => $asset) {
            $name = mb_strtolower(trim((string) $asset['name']));
            if ($name !== '') {
                $owners['full'][$name][] = $key;
                $owners['short'][self::normalizeHost($name)][] = $key;
            }
        }

        return $owners;
    }

    /**
     * Issue #1969 : rapprochement seulement si un seul actif correspond. Même ordre que match() (noms
     * complets, noms courts, adresses), mais plusieurs actifs au même rang donnent null : l'hôte est
     * alors listé, sans rattachement automatique.
     *
     * @param list<string> $names     noms de l'hôte (nom technique, nom visible, nom DNS)
     * @param list<string> $addresses adresses IP de l'hôte
     * @param array{full: array<string, list<string>>, short: array<string, list<string>>} $byName
     * @param array<string, list<string>> $byIp adresse en minuscules => actifs
     */
    public static function uniqueMatch(array $names, array $addresses, array $byName, array $byIp): ?string
    {
        $lower = static fn (string $value): string => mb_strtolower(trim($value));
        $ranks = [
            [array_map($lower, $names), $byName['full']],
            [array_map(self::normalizeHost(...), $names), $byName['short']],
            [array_map($lower, $addresses), $byIp],
        ];
        foreach ($ranks as [$values, $owners]) {
            $found = [];
            foreach ($values as $value) {
                foreach ($owners[$value] ?? [] as $key) {
                    $found[$key] = $key;
                }
            }
            if ($found !== []) {
                return count($found) === 1 ? reset($found) : null;
            }
        }

        return null;
    }
}
