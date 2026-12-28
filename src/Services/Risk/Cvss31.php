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
 * Issue #1904 : formules de CVSS 3.1 (spécification de FIRST, section 7 et annexe A pour l'arrondi :
 * https://www.first.org/cvss/v3-1/specification-document). Comparées au calculateur de référence de
 * FIRST et aux exemples publiés (https://www.first.org/cvss/v3-1/examples).
 */
final class Cvss31
{
    private const AV = ['N' => 0.85, 'A' => 0.62, 'L' => 0.55, 'P' => 0.2];
    private const AC = ['L' => 0.77, 'H' => 0.44];
    private const PR = [
        'U' => ['N' => 0.85, 'L' => 0.62, 'H' => 0.27],
        'C' => ['N' => 0.85, 'L' => 0.68, 'H' => 0.5],
    ];
    private const UI = ['N' => 0.85, 'R' => 0.62];
    private const CIA = ['H' => 0.56, 'L' => 0.22, 'N' => 0.0];
    private const E = ['H' => 1.0, 'F' => 0.97, 'P' => 0.94, 'U' => 0.91];
    private const RL = ['U' => 1.0, 'W' => 0.97, 'T' => 0.96, 'O' => 0.95];
    private const RC = ['C' => 1.0, 'R' => 0.96, 'U' => 0.92];
    private const REQUIREMENT = ['H' => 1.5, 'M' => 1.0, 'L' => 0.5];

    /**
     * Score environnemental si $environmental, sinon temporel (égal au score de base sans métrique
     * temporelle).
     *
     * @param array<string, string> $m métriques renseignées (sans « X »), les huit de base au moins
     */
    public static function score(array $m, bool $environmental): float
    {
        $temporal = (self::E[$m['E'] ?? 'H']) * (self::RL[$m['RL'] ?? 'U']) * (self::RC[$m['RC'] ?? 'C']);
        $value = static fn (string $metric): string => $environmental
            ? ($m['M' . $metric] ?? $m[$metric]) : $m[$metric];
        $changed = $value('S') === 'C';
        $impact = self::impact($m, $value, $changed, $environmental);
        if ($impact <= 0) {
            return 0.0;
        }
        $exploitability = 8.22 * self::AV[$value('AV')] * self::AC[$value('AC')]
            * self::PR[$changed ? 'C' : 'U'][$value('PR')] * self::UI[$value('UI')];

        return self::roundUp(
            self::roundUp(min(($changed ? 1.08 : 1.0) * ($impact + $exploitability), 10.0)) * $temporal
        );
    }

    /**
     * Sous-score d'impact, de base ou modifié (exigences de l'environnement, plafond de 0,915).
     *
     * @param array<string, string> $m
     * @param \Closure(string): string $value
     */
    private static function impact(array $m, \Closure $value, bool $changed, bool $environmental): float
    {
        $remaining = 1.0;
        foreach (['C' => 'CR', 'I' => 'IR', 'A' => 'AR'] as $metric => $requirement) {
            $weight = $environmental ? self::REQUIREMENT[$m[$requirement] ?? 'M'] : 1.0;
            $remaining *= 1 - $weight * self::CIA[$value($metric)];
        }
        $iss = 1 - $remaining;
        if ($environmental) {
            $iss = min($iss, 0.915);
        }
        if (!$changed) {
            return 6.42 * $iss;
        }

        return 7.52 * ($iss - 0.029) - 3.25 * ($environmental
            ? ($iss * 0.9731 - 0.02) ** 13
            : ($iss - 0.02) ** 15);
    }

    /** Arrondi au dixième supérieur, sur des entiers (annexe A de la spécification). */
    private static function roundUp(float $value): float
    {
        $integer = (int) round($value * 100000);

        return $integer % 10000 === 0 ? $integer / 100000 : (intdiv($integer, 10000) + 1) / 10;
    }
}
