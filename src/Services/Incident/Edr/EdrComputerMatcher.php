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

namespace GlpiPlugin\Grcmanager\Services\Incident\Edr;

use Computer;

/**
 * Issue #850 : rapprochement d'un poste vu par un EDR (SentinelOne, Sophos Central...) avec un
 * ordinateur GLPI, commun à tous les connecteurs (extrait de SentinelOneAlert, #707).
 *
 * Numéro de série d'abord, puis nom exact (ou nom court d'un nom complet). Un nom ou un numéro
 * partagé par plusieurs ordinateurs ne rapproche rien : jamais de rapprochement par ressemblance.
 */
final class EdrComputerMatcher
{
    public static function match(string $name, string $serial): int
    {
        $base = ['is_deleted' => 0, 'is_template' => 0];
        $serial = trim($serial);
        if ($serial !== '') {
            $ids = self::computerIds($base + ['serial' => $serial]);
            if (count($ids) === 1) {
                return $ids[0];
            }
        }
        $name = trim($name);
        if ($name === '') {
            return 0;
        }
        $short = strtok($name, '.') ?: $name;
        foreach (array_unique([$name, $short]) as $candidate) {
            $ids = self::computerIds($base + ['name' => $candidate]);
            if (count($ids) === 1) {
                return $ids[0];
            }
            if (count($ids) > 1) {
                return 0;
            }
        }

        return 0;
    }

    /** Entité d'un ordinateur reconnu, sinon l'entité par défaut du connecteur. */
    public static function entityOf(int $computerId, int $defaultEntity): int
    {
        if ($computerId <= 0) {
            return $defaultEntity;
        }
        $computer = new Computer();

        return $computer->getFromDB($computerId) ? (int) $computer->fields['entities_id'] : $defaultEntity;
    }

    /**
     * @param array<string, mixed> $criteria
     * @return list<int>
     */
    private static function computerIds(array $criteria): array
    {
        global $DB;

        $ids = [];
        $request = ['SELECT' => ['id'], 'FROM' => Computer::getTable(), 'WHERE' => $criteria, 'LIMIT' => 2];
        foreach ($DB->request($request) as $row) {
            $ids[] = (int) $row['id'];
        }

        return $ids;
    }
}
