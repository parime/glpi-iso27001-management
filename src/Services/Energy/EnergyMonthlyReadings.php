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

namespace GlpiPlugin\Grcmanager\Services\Energy;

/**
 * Issue #1902 : consommation de chaque mois civil d'après les relevés d'un usage énergétique, sans
 * accès à la base.
 *
 * Un mois n'a une valeur que s'il est sûr : chaque compteur attendu (énergie, lieu, élément du parc)
 * couvre tous ses jours, une seule fois, avec des relevés qui ne débordent pas sur un autre mois.
 * Sinon le mois n'a pas de valeur et son état dit pourquoi : rien n'est réparti ni estimé.
 *
 * @phpstan-type Reading array{series: string, start: string, end: string, kwh: float}
 * @phpstan-type Month array{state: string, kwh: float|null}
 */
final class EnergyMonthlyReadings
{
    public const STATE_OK = 'ok';
    public const STATE_NONE = 'none';
    public const STATE_PARTIAL = 'partial';
    public const STATE_OVERLAP = 'overlap';
    public const STATE_SPANNING = 'spanning';

    /** Compteur d'un relevé : énergie, lieu et élément du parc. */
    public static function series(string $energy, int $locationId, string $itemtype, int $itemsId): string
    {
        return implode('|', [$energy, $locationId, $itemtype, $itemsId]);
    }

    /** Mois (AAAA-MM) d'une date AAAA-MM-JJ. */
    public static function monthOf(string $date): string
    {
        return substr($date, 0, 7);
    }

    /** Dernier jour (AAAA-MM-JJ) d'un mois AAAA-MM. */
    public static function lastDay(string $month): string
    {
        return (new \DateTimeImmutable($month . '-01'))->format('Y-m-t');
    }

    public static function nextMonth(string $month): string
    {
        return (new \DateTimeImmutable($month . '-01'))->modify('+1 month')->format('Y-m');
    }

    /**
     * Mois civils entiers compris entre deux dates, $limit au plus.
     *
     * @return list<string>
     */
    public static function wholeMonths(string $start, string $end, int $limit): array
    {
        $month = self::monthOf($start);
        if ($start !== $month . '-01') {
            $month = self::nextMonth($month);
        }
        $months = [];
        while (count($months) < $limit && self::lastDay($month) <= $end) {
            $months[] = $month;
            $month = self::nextMonth($month);
        }

        return $months;
    }

    /**
     * Compteurs qui ont au moins un relevé dans ces mois.
     *
     * @param list<Reading> $readings
     * @param list<string> $months
     * @return list<string>
     */
    public static function seriesIn(array $readings, array $months): array
    {
        $names = [];
        foreach ($readings as $reading) {
            foreach ($months as $month) {
                if (self::touches($reading, $month)) {
                    $names[] = $reading['series'];
                    break;
                }
            }
        }
        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    /**
     * État et consommation de chaque mois.
     *
     * @param list<Reading> $readings
     * @param list<string> $months
     * @param list<string> $expected compteurs qui doivent couvrir chaque mois
     * @return array<string, Month>
     */
    public static function months(array $readings, array $months, array $expected): array
    {
        $result = [];
        foreach ($months as $month) {
            $touching = array_filter($readings, static fn (array $reading): bool => self::touches($reading, $month));
            $result[$month] = self::month(array_values($touching), $month, $expected);
        }

        return $result;
    }

    /** @param Reading $reading */
    private static function touches(array $reading, string $month): bool
    {
        return self::monthOf($reading['start']) <= $month && self::monthOf($reading['end']) >= $month;
    }

    /**
     * @param list<Reading> $readings relevés qui touchent ce mois
     * @param list<string> $expected
     * @return Month
     */
    private static function month(array $readings, string $month, array $expected): array
    {
        if ($readings === []) {
            return ['state' => self::STATE_NONE, 'kwh' => null];
        }
        $days = array_fill_keys($expected, []);
        $kwh = 0.0;
        foreach ($readings as $reading) {
            if (self::monthOf($reading['start']) !== $month || self::monthOf($reading['end']) !== $month) {
                return ['state' => self::STATE_SPANNING, 'kwh' => null];
            }
            $kwh += $reading['kwh'];
            for ($day = (int) substr($reading['start'], 8); $day <= (int) substr($reading['end'], 8); $day++) {
                if (isset($days[$reading['series']][$day])) {
                    return ['state' => self::STATE_OVERLAP, 'kwh' => null];
                }
                $days[$reading['series']][$day] = true;
            }
        }
        $length = (int) substr(self::lastDay($month), 8);
        foreach ($days as $covered) {
            if (count($covered) < $length) {
                return ['state' => self::STATE_PARTIAL, 'kwh' => null];
            }
        }

        return ['state' => self::STATE_OK, 'kwh' => round($kwh, 3)];
    }
}
