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
 * Issue #1904 : méthode DREAD, d'après deux sources de Microsoft (idées et valeurs seulement, aucun
 * texte repris) :
 * - « Improving Web Application Security », chapitre 3, Threat Modeling
 *   (https://learn.microsoft.com/en-us/previous-versions/msp-n-p/ff648644(v=pandp.10)) : cinq
 *   facteurs notés de 1 à 3, total de 5 à 15 ; 12 à 15 élevé, 8 à 11 moyen, 5 à 7 faible ;
 * - David LeBlanc, coauteur de la méthode, « DREADful »
 *   (https://learn.microsoft.com/en-us/archive/blogs/david_leblanc/dreadful) : dommages,
 *   reproductibilité et utilisateurs touchés disent la gravité ; exploitabilité et facilité de
 *   découverte varient selon la situation. Il y reconnaît aussi les limites de la méthode (aucune
 *   rigueur scientifique, total trompeur).
 *
 * Les moyennes par axe (impact et vraisemblance) sont un choix du plugin, fondé sur ce regroupement.
 */
final class DreadRating
{
    public const MIN = 1;
    public const MAX = 3;

    public const IMPACT = ['damage', 'reproducibility', 'affected'];
    public const LIKELIHOOD = ['exploitability', 'discoverability'];

    /** Facteurs dans l'ordre du sigle. */
    public const FACTORS = ['damage', 'reproducibility', 'exploitability', 'affected', 'discoverability'];

    /**
     * @param array<mixed> $input facteur => note
     * @return array<string, int>
     */
    public static function sanitize(array $input): array
    {
        $ratings = [];
        foreach (self::FACTORS as $factor) {
            $value = $input[$factor] ?? '';
            if (is_scalar($value) && in_array((string) $value, ['1', '2', '3'], true)) {
                $ratings[$factor] = (int) $value;
            }
        }

        return $ratings;
    }

    /**
     * Résultat, null s'il manque un facteur.
     *
     * @param array<string, int> $ratings
     * @return array{total: int, severity: string, likelihood: float, impact: float}|null
     */
    public static function evaluate(array $ratings): ?array
    {
        $ratings = array_intersect_key($ratings, array_flip(self::FACTORS));
        if (count($ratings) !== count(self::FACTORS)) {
            return null;
        }
        $total = array_sum($ratings);

        return [
            'total'      => $total,
            'severity'   => match (true) {
                $total >= 12 => 'high',
                $total >= 8  => 'medium',
                default      => 'low',
            },
            'likelihood' => self::mean($ratings, self::LIKELIHOOD),
            'impact'     => self::mean($ratings, self::IMPACT),
        ];
    }

    /**
     * @param array<string, int> $ratings
     * @param list<string>       $factors
     */
    private static function mean(array $ratings, array $factors): float
    {
        return array_sum(array_intersect_key($ratings, array_flip($factors))) / count($factors);
    }
}
