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
 * Issue #1904 : score de CVSS 4.0 (spécification de FIRST, section 8 :
 * https://www.first.org/cvss/v4.0/specification-document). Le vecteur appartient à un MacroVector
 * (six classes EQ1 à EQ6) dont le score est publié (Cvss40Scores) ; ce score est diminué de la
 * moyenne des écarts vers le MacroVector inférieur, en proportion de la distance du vecteur au plus
 * grave de son MacroVector. Écrit d'après la spécification ; vecteurs les plus graves et profondeurs
 * (tables 24 à 29) identiques à ceux du calculateur de référence, auquel il est comparé.
 */
final class Cvss40
{
    /**
     * Rang de chaque valeur, de la plus grave (0) à la moins grave.
     *
     * @var array<string, array<string, int>>
     */
    private const RANKS = [
        'AV' => ['N' => 0, 'A' => 1, 'L' => 2, 'P' => 3],
        'PR' => ['N' => 0, 'L' => 1, 'H' => 2],
        'UI' => ['N' => 0, 'P' => 1, 'A' => 2],
        'AC' => ['L' => 0, 'H' => 1],
        'AT' => ['N' => 0, 'P' => 1],
        'VC' => ['H' => 0, 'L' => 1, 'N' => 2],
        'VI' => ['H' => 0, 'L' => 1, 'N' => 2],
        'VA' => ['H' => 0, 'L' => 1, 'N' => 2],
        'SC' => ['H' => 1, 'L' => 2, 'N' => 3],
        'SI' => ['S' => 0, 'H' => 1, 'L' => 2, 'N' => 3],
        'SA' => ['S' => 0, 'H' => 1, 'L' => 2, 'N' => 3],
        'CR' => ['H' => 0, 'M' => 1, 'L' => 2],
        'IR' => ['H' => 0, 'M' => 1, 'L' => 2],
        'AR' => ['H' => 0, 'M' => 1, 'L' => 2],
    ];

    /** Métriques de chaque classe (EQ3 et EQ6 sont liées), dans l'ordre des valeurs de HIGHEST. */
    private const GROUPS = [
        'eq1'    => ['AV', 'PR', 'UI'],
        'eq2'    => ['AC', 'AT'],
        'eq3eq6' => ['VC', 'VI', 'VA', 'CR', 'IR', 'AR'],
        'eq4'    => ['SC', 'SI', 'SA'],
    ];

    /**
     * Vecteurs les plus graves de chaque niveau d'une classe, une lettre par métrique.
     *
     * @var array<string, array<array-key, list<string>>>
     */
    private const HIGHEST = [
        'eq1'    => ['0' => ['NNN'], '1' => ['ANN', 'NLN', 'NNP'], '2' => ['PNN', 'ALP']],
        'eq2'    => ['0' => ['LN'], '1' => ['HN', 'LP']],
        'eq3eq6' => [
            '00' => ['HHHHHH'],
            '01' => ['HHLMMH', 'HHHMMM'],
            '10' => ['LHHHHH', 'HLHHHH'],
            '11' => ['LHLHMH', 'LHHHMM', 'HLHMHM', 'HLLMHH', 'LLHHHM'],
            '21' => ['LLLHHH'],
        ],
        'eq4'    => ['0' => ['HSS'], '1' => ['HHH'], '2' => ['LLL']],
    ];

    /**
     * Profondeur de chaque niveau d'une classe, en nombre de pas.
     *
     * @var array<string, array<array-key, int>>
     */
    private const DEPTHS = [
        'eq1'    => ['0' => 1, '1' => 4, '2' => 5],
        'eq2'    => ['0' => 1, '1' => 2],
        'eq3eq6' => ['00' => 7, '01' => 6, '10' => 8, '11' => 8, '21' => 10],
        'eq4'    => ['0' => 6, '1' => 5, '2' => 4],
    ];

    /**
     * @param array<string, string> $metrics métriques renseignées (sans « X »), les onze de base au moins
     */
    public static function score(array $metrics): float
    {
        $m = self::effective($metrics);
        if ($m['VC'] . $m['VI'] . $m['VA'] . $m['SC'] . $m['SI'] . $m['SA'] === 'NNNNNN') {
            return 0.0;
        }
        [$eq1, $eq2, $eq3, $eq4, $eq5, $eq6] = self::macroVector($m);
        $value = (float) Cvss40Scores::get($eq1, $eq2, $eq3, $eq4, $eq5, $eq6);
        $lower = [
            'eq1'    => Cvss40Scores::get($eq1 + 1, $eq2, $eq3, $eq4, $eq5, $eq6),
            'eq2'    => Cvss40Scores::get($eq1, $eq2 + 1, $eq3, $eq4, $eq5, $eq6),
            // EQ3 et EQ6 liées : le plus élevé des niveaux inférieurs qui existent.
            'eq3eq6' => max(
                Cvss40Scores::get($eq1, $eq2, $eq3 + 1, $eq4, $eq5, $eq6),
                $eq6 === 0 ? Cvss40Scores::get($eq1, $eq2, $eq3, $eq4, $eq5, 1) : null
            ),
            'eq4'    => Cvss40Scores::get($eq1, $eq2, $eq3, $eq4 + 1, $eq5, $eq6),
        ];
        $levels = ['eq1' => (string) $eq1, 'eq2' => (string) $eq2, 'eq3eq6' => $eq3 . $eq6, 'eq4' => (string) $eq4];
        // EQ5 n'a qu'une valeur par niveau : distance nulle, mais elle compte dans la moyenne.
        $count = Cvss40Scores::get($eq1, $eq2, $eq3, $eq4, $eq5 + 1, $eq6) === null ? 0 : 1;
        $sum = 0.0;
        foreach ($lower as $group => $next) {
            if ($next === null) {
                continue;
            }
            $count++;
            $level = $levels[$group];
            $sum += ($value - $next) * self::distance($m, $group, $level) / self::DEPTHS[$group][$level];
        }
        $score = $value - ($count === 0 ? 0.0 : $sum / $count);

        // Un demi-dixième exact arrondit vers le haut malgré l'imprécision des nombres décimaux (même
        // correction que la version actuelle du calculateur, RedHatProductSecurity/cvss-v4-calculator).
        return round(max(0.0, min(10.0, $score)) + 0.000001, 1);
    }

    /**
     * Valeurs retenues : la métrique modifiée si elle est renseignée ; E et les exigences non
     * renseignées valent le pire cas (A et H).
     *
     * @param array<string, string> $metrics
     * @return array<string, string>
     */
    private static function effective(array $metrics): array
    {
        $effective = ['E' => $metrics['E'] ?? 'A'];
        foreach (array_keys(self::RANKS) as $metric) {
            $effective[$metric] = $metrics['M' . $metric] ?? $metrics[$metric] ?? 'H';
        }

        return $effective;
    }

    /**
     * Niveaux des six classes d'équivalence (tables 24 à 29 de la spécification).
     *
     * @param array<string, string> $m
     * @return array{0: int, 1: int, 2: int, 3: int, 4: int, 5: int}
     */
    private static function macroVector(array $m): array
    {
        $easy = (int) ($m['AV'] === 'N') + (int) ($m['PR'] === 'N') + (int) ($m['UI'] === 'N');
        $high = static fn (string ...$names): bool => in_array('H', array_map(
            static fn (string $name): string => $m[$name],
            $names
        ), true);
        $critical = ($m['CR'] === 'H' && $m['VC'] === 'H')
            || ($m['IR'] === 'H' && $m['VI'] === 'H')
            || ($m['AR'] === 'H' && $m['VA'] === 'H');

        return [
            match (true) {
                $easy === 3                    => 0,
                $easy > 0 && $m['AV'] !== 'P'  => 1,
                default                        => 2,
            },
            $m['AC'] === 'L' && $m['AT'] === 'N' ? 0 : 1,
            match (true) {
                $m['VC'] === 'H' && $m['VI'] === 'H' => 0,
                $high('VC', 'VI', 'VA')              => 1,
                default                              => 2,
            },
            match (true) {
                $m['SI'] === 'S' || $m['SA'] === 'S' => 0,
                $high('SC', 'SI', 'SA')              => 1,
                default                              => 2,
            },
            ['A' => 0, 'P' => 1, 'U' => 2][$m['E']] ?? 0,
            $critical ? 0 : 1,
        ];
    }

    /**
     * Distance, en pas, entre le vecteur et le premier des plus graves de son niveau qui le domine.
     *
     * @param array<string, string> $m
     */
    private static function distance(array $m, string $group, string $level): int
    {
        $sum = 0;
        foreach (self::HIGHEST[$group][$level] as $highest) {
            $sum = 0;
            foreach (self::GROUPS[$group] as $index => $metric) {
                $gap = self::RANKS[$metric][$m[$metric]] - self::RANKS[$metric][$highest[$index]];
                if ($gap < 0) {
                    continue 2;
                }
                $sum += $gap;
            }

            return $sum;
        }

        return $sum;
    }
}
