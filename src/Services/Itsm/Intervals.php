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

namespace GlpiPlugin\Grcmanager\Services\Itsm;

/**
 * Issue #1900 : opérations sur des intervalles de temps [début, fin[ en secondes. Des intervalles qui se
 * chevauchent sont fusionnés avant tout calcul : aucune seconde n'est comptée deux fois.
 *
 * @phpstan-type Interval array{0: int, 1: int}
 */
final class Intervals
{
    /**
     * Intervalles triés et disjoints ; les vides et les inversés sont retirés.
     *
     * @param list<Interval> $intervals
     * @return list<Interval>
     */
    public static function merge(array $intervals): array
    {
        $intervals = array_values(array_filter($intervals, static fn (array $i): bool => $i[1] > $i[0]));
        usort($intervals, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $merged = [];
        foreach ($intervals as [$start, $end]) {
            $last = count($merged) - 1;
            if ($last >= 0 && $start <= $merged[$last][1]) {
                $merged[$last] = [$merged[$last][0], max($merged[$last][1], $end)];
            } else {
                $merged[] = [$start, $end];
            }
        }

        return $merged;
    }

    /**
     * @param list<Interval> $intervals
     * @return list<Interval>
     */
    public static function clip(array $intervals, int $from, int $to): array
    {
        return self::intersect($intervals, [[$from, $to]]);
    }

    /**
     * Parties communes aux deux listes.
     *
     * @param list<Interval> $a
     * @param list<Interval> $b
     * @return list<Interval>
     */
    public static function intersect(array $a, array $b): array
    {
        $a = self::merge($a);
        $b = self::merge($b);
        $common = [];
        $i = 0;
        $j = 0;
        while ($i < count($a) && $j < count($b)) {
            $start = max($a[$i][0], $b[$j][0]);
            $end = min($a[$i][1], $b[$j][1]);
            if ($end > $start) {
                $common[] = [$start, $end];
            }
            if ($a[$i][1] < $b[$j][1]) {
                $i++;
            } else {
                $j++;
            }
        }

        return $common;
    }

    /** @param list<Interval> $intervals */
    public static function seconds(array $intervals): int
    {
        return array_sum(array_map(static fn (array $i): int => $i[1] - $i[0], self::merge($intervals)));
    }
}
