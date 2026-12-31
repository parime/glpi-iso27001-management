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

namespace GlpiPlugin\Grcmanager\Services\License;

/**
 * Issue #2007 : règles pures (sans GLPI) de l'alerte des licences arrivant à échéance.
 *
 * Une licence est signalée une fois par date d'échéance : une licence renouvelée (nouvelle date) puis
 * de nouveau proche de sa fin est signalée encore. Une alerte par entité des licences.
 *
 * @phpstan-type Entry array{id: int, name: string, software: string, publisher: string, expire: string}
 */
final class LicenseExpiryRules
{
    /** Licences citées dans un envoi : au-delà, le nombre seul est donné. */
    public const MAX_LISTED = 50;

    public static function key(int $licenceId, string $expire): string
    {
        return $licenceId . '|' . $expire;
    }

    /**
     * Licences pas encore signalées pour cette échéance, par entité, la plus proche d'abord.
     *
     * @param list<array{licence_id: int, licence_name: string, software_name: string, manufacturer: string,
     *     entity_id: int, expire: string, ...}> $findings
     * @param array<string, true> $known clés déjà signalées
     * @return array<int, list<Entry>>
     */
    public static function plan(array $findings, array $known): array
    {
        $byEntity = [];
        foreach ($findings as $finding) {
            if (isset($known[self::key($finding['licence_id'], $finding['expire'])])) {
                continue;
            }
            $byEntity[$finding['entity_id']][$finding['licence_id']] = [
                'id'        => $finding['licence_id'],
                'name'      => self::ownName($finding['licence_name']),
                'software'  => $finding['software_name'],
                'publisher' => $finding['manufacturer'],
                'expire'    => $finding['expire'],
            ];
        }
        ksort($byEntity);

        return array_map(static function (array $entries): array {
            usort($entries, static fn (array $a, array $b): int => [$a['expire'], $a['software'], $a['id']]
                <=> [$b['expire'], $b['software'], $b['id']]);

            return $entries;
        }, $byEntity);
    }

    /**
     * Nom propre de la licence, sans celui de ses licences mères (« Mère > Fille ») : la mère peut
     * être dans une entité que le destinataire ne lit pas.
     */
    public static function ownName(string $completeName): string
    {
        $parts = explode(' > ', $completeName);

        return (string) end($parts);
    }

    /**
     * Licences relues d'une alerte enregistrée (JSON).
     *
     * @return list<Entry>
     */
    public static function decode(string $json): array
    {
        $rows = json_decode($json, true);
        $entries = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row) && isset($row['id'], $row['expire'])) {
                $entries[] = [
                    'id'        => (int) $row['id'],
                    'name'      => (string) ($row['name'] ?? ''),
                    'software'  => (string) ($row['software'] ?? ''),
                    'publisher' => (string) ($row['publisher'] ?? ''),
                    'expire'    => (string) $row['expire'],
                ];
            }
        }

        return $entries;
    }
}
