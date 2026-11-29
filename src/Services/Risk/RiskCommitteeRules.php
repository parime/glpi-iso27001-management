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

namespace GlpiPlugin\Grcmanager\Services\Risk;

/**
 * Issue #1184 : règles du rapport trimestriel au comité de direction (trimestres, comparaison avec
 * le trimestre précédent). PHP pur, sans GLPI.
 */
final class RiskCommitteeRules
{
    /** Trimestre d'une date AAAA-MM-JJ, au format AAAA-Qn (Q1 à Q4). */
    public static function quarterOf(string $date): string
    {
        $time = strtotime($date);
        if ($time === false) {
            $time = time();
        }
        $month = (int) date('n', $time);

        return date('Y', $time) . '-Q' . (int) ceil($month / 3);
    }

    public static function isQuarter(string $quarter): bool
    {
        return preg_match('/^\d{4}-Q[1-4]$/', $quarter) === 1;
    }

    /** Trimestre précédent : 2026-Q1 donne 2025-Q4. */
    public static function previousQuarter(string $quarter): string
    {
        if (!self::isQuarter($quarter)) {
            return '';
        }
        $year = (int) substr($quarter, 0, 4);
        $number = (int) substr($quarter, -1);

        return $number === 1 ? ($year - 1) . '-Q4' : $year . '-Q' . ($number - 1);
    }

    /**
     * Premier et dernier jour d'un trimestre.
     *
     * @return array{start: string, end: string}|null
     */
    public static function bounds(string $quarter): ?array
    {
        if (!self::isQuarter($quarter)) {
            return null;
        }
        $year = (int) substr($quarter, 0, 4);
        $firstMonth = ((int) substr($quarter, -1) - 1) * 3 + 1;
        $start = sprintf('%04d-%02d-01', $year, $firstMonth);
        $end = date('Y-m-t', (int) strtotime(sprintf('%04d-%02d-01', $year, $firstMonth + 2)));

        return ['start' => $start, 'end' => $end];
    }

    /**
     * Écart entre deux valeurs et son sens pour le comité : une hausse est mauvaise quand
     * $higherIsWorse (risques ouverts, KRI au rouge...), bonne sinon.
     *
     * @return array{delta: float|null, trend: string} trend : up, down, same ou none (pas de point de comparaison)
     */
    public static function compare(?float $current, ?float $previous): array
    {
        if ($current === null || $previous === null) {
            return ['delta' => null, 'trend' => 'none'];
        }
        $delta = round($current - $previous, 2);

        return ['delta' => $delta, 'trend' => $delta > 0 ? 'up' : ($delta < 0 ? 'down' : 'same')];
    }

    /**
     * La variation est-elle une dégradation ? Hausse d'un indicateur où une valeur haute est
     * mauvaise, ou baisse d'un indicateur où une valeur basse est mauvaise.
     */
    public static function isWorse(string $trend, bool $higherIsWorse): bool
    {
        return ($trend === 'up' && $higherIsWorse) || ($trend === 'down' && !$higherIsWorse);
    }

    /**
     * Ancêtres d'entités à ajouter pour qu'une entité parente ait son instantané dès qu'une
     * sous-entité a des risques ou des KRI.
     *
     * @param list<int>             $entities entités qui ont des données
     * @param array<int, list<int>> $ancestors entité => ses ancêtres
     * @return list<int>
     */
    public static function snapshotEntities(array $entities, array $ancestors): array
    {
        $all = [];
        foreach ($entities as $entity) {
            $all[$entity] = true;
            foreach ($ancestors[$entity] ?? [] as $ancestor) {
                $all[(int) $ancestor] = true;
            }
        }
        $result = array_map('intval', array_keys($all));
        sort($result);

        return $result;
    }
}
