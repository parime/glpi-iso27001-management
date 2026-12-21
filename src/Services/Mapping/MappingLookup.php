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

namespace GlpiPlugin\Grcmanager\Services\Mapping;

/**
 * Issue #1448 : correspondances d'une exigence, lues dans toutes les tables importées et dans les
 * deux sens, sans passer par l'Annexe A. La relation est toujours donnée du point de vue de
 * l'exigence cherchée : SOURCE_IN_TARGET signifie « l'exigence cherchée est couverte par l'autre ».
 * Sans dépendance à GLPI (testée unitairement).
 */
final class MappingLookup
{
    /**
     * @param list<array{id: int, name: string, source_framework: string, target_framework: string,
     *     entries: list<array{source_code: string, target_code: string, relationship: string}>}> $tables
     * @return list<array{mapping_id: int, mapping_name: string, framework: string, code: string,
     *     relationship: string}>
     */
    public static function find(array $tables, string $framework, string $code): array
    {
        $needle = mb_strtolower(trim($code));
        if ($needle === '') {
            return [];
        }
        $found = [];
        foreach ($tables as $table) {
            $asSource = $table['source_framework'] === $framework;
            $asTarget = $table['target_framework'] === $framework;
            if (!$asSource && !$asTarget) {
                continue;
            }
            foreach ($table['entries'] as $entry) {
                if ($asSource && mb_strtolower($entry['source_code']) === $needle) {
                    $found[] = self::match(
                        $table,
                        $table['target_framework'],
                        $entry['target_code'],
                        $entry['relationship']
                    );
                }
                // Table d'un référentiel vers lui-même : les deux sens sont lus.
                if ($asTarget && mb_strtolower($entry['target_code']) === $needle) {
                    $found[] = self::match(
                        $table,
                        $table['source_framework'],
                        $entry['source_code'],
                        MappingRelationship::inverse($entry['relationship'])
                    );
                }
            }
        }

        return $found;
    }

    /**
     * Nombre de couples par relation, pour les badges de la liste.
     *
     * @param list<array{relationship: string}> $entries
     * @return array<string, int> relation => nombre, toutes les relations présentes
     */
    public static function countByRelationship(array $entries): array
    {
        $counts = array_fill_keys(MappingRelationship::ALL, 0);
        foreach ($entries as $entry) {
            if (isset($counts[$entry['relationship']])) {
                $counts[$entry['relationship']]++;
            }
        }

        return $counts;
    }

    /**
     * @param array{id: int, name: string} $table
     * @return array{mapping_id: int, mapping_name: string, framework: string, code: string, relationship: string}
     */
    private static function match(array $table, string $framework, string $code, string $relationship): array
    {
        return [
            'mapping_id'   => $table['id'],
            'mapping_name' => $table['name'],
            'framework'    => $framework,
            'code'         => $code,
            'relationship' => $relationship,
        ];
    }
}
