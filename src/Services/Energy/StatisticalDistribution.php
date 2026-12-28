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
 * Issue #1902 : lois de Student et de Fisher, pour dire si un coefficient ou un modèle de régression
 * se distingue du hasard. PHP pur, sans extension ni dépendance.
 *
 * Fonction bêta incomplète régularisée par sa fraction continue (méthode de Lentz modifiée, DLMF
 * 8.17.22, https://dlmf.nist.gov/8.17#E22) et logarithme de gamma par l'approximation de Lanczos.
 */
final class StatisticalDistribution
{
    private const LANCZOS = [
        676.5203681218851, -1259.1392167224028, 771.32342877765313, -176.61502916214059,
        12.507343278686905, -0.13857109526572012, 9.9843695780195716e-6, 1.5056327351493116e-7,
    ];
    private const TINY = 1.0e-300;
    private const EPSILON = 1.0e-15;
    private const MAX_STEPS = 10000;

    /** Probabilité d'une statistique t au moins aussi grande en valeur absolue (test bilatéral). */
    public static function studentTwoSided(float $t, int $freedom): float
    {
        if ($freedom < 1 || is_nan($t)) {
            return 1.0;
        }
        if (is_infinite($t)) {
            return 0.0;
        }

        return self::incompleteBeta($freedom / ($freedom + $t * $t), $freedom / 2, 0.5);
    }

    /** Probabilité d'une statistique F au moins aussi grande. */
    public static function fisherUpper(float $f, int $numerator, int $denominator): float
    {
        if ($numerator < 1 || $denominator < 1 || is_nan($f) || $f <= 0.0) {
            return 1.0;
        }
        if (is_infinite($f)) {
            return 0.0;
        }

        return self::incompleteBeta($denominator / ($denominator + $numerator * $f), $denominator / 2, $numerator / 2);
    }

    /** Fonction bêta incomplète régularisée I_x(a, b), entre 0 et 1. */
    public static function incompleteBeta(float $x, float $a, float $b): float
    {
        if ($x <= 0.0) {
            return 0.0;
        }
        if ($x >= 1.0) {
            return 1.0;
        }
        $front = exp(
            self::logGamma($a + $b) - self::logGamma($a) - self::logGamma($b) + $a * log($x) + $b * log(1.0 - $x)
        );
        // La fraction converge vite d'un seul côté ; de l'autre, symétrie I_x(a, b) = 1 - I_(1-x)(b, a).
        $value = $x < ($a + 1.0) / ($a + $b + 2.0)
            ? $front * self::betaFraction($x, $a, $b) / $a
            : 1.0 - $front * self::betaFraction(1.0 - $x, $b, $a) / $b;

        return min(1.0, max(0.0, $value));
    }

    private static function betaFraction(float $x, float $a, float $b): float
    {
        $c = 1.0;
        $d = 1.0 / self::nonZero(1.0 - ($a + $b) * $x / ($a + 1.0));
        $result = $d;
        for ($m = 1; $m <= self::MAX_STEPS; $m++) {
            $even = $m * ($b - $m) * $x / (($a + 2 * $m - 1.0) * ($a + 2 * $m));
            $odd = -($a + $m) * ($a + $b + $m) * $x / (($a + 2 * $m) * ($a + 2 * $m + 1.0));
            $delta = 1.0;
            foreach ([$even, $odd] as $term) {
                $d = 1.0 / self::nonZero(1.0 + $term * $d);
                $c = self::nonZero(1.0 + $term / $c);
                $delta = $c * $d;
                $result *= $delta;
            }
            if (abs($delta - 1.0) < self::EPSILON) {
                break;
            }
        }

        return $result;
    }

    private static function nonZero(float $value): float
    {
        return abs($value) < self::TINY ? self::TINY : $value;
    }

    /** Logarithme de la fonction gamma, pour un argument positif. */
    private static function logGamma(float $x): float
    {
        if ($x < 0.5) {
            return log(M_PI / sin(M_PI * $x)) - self::logGamma(1.0 - $x);
        }
        $x -= 1.0;
        $sum = 0.99999999999980993;
        foreach (self::LANCZOS as $i => $coefficient) {
            $sum += $coefficient / ($x + $i + 1);
        }
        $t = $x + count(self::LANCZOS) - 0.5;

        return 0.5 * log(2 * M_PI) + ($x + 0.5) * log($t) - $t + log($sum);
    }
}
