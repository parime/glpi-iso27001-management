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
 * Issue #1904 : scores des 270 « MacroVectors » de CVSS 4.0, tels que FIRST les publie dans son
 * calculateur de référence (https://github.com/FIRSTdotorg/cvss-v4-calculator, cvss_lookup.js),
 * Copyright (c) 2023 FIRST.ORG, Inc., Red Hat, and contributors, licence BSD-2-Clause (texte
 * complet : resources/cvss-v4-LICENSE.txt). Modification : mêmes valeurs, rangées par groupe.
 *
 * Clé : niveaux des classes EQ1, EQ2, EQ3 et EQ6 ; liste : scores pour EQ4 puis EQ5, de (0, 0) à
 * (2, 2). EQ3 = 2 avec EQ6 = 0 n'existe pas.
 */
final class Cvss40Scores
{
    /** @var array<array-key, list<float>> */
    private const SCORES = [
        '0000' => [10.0, 9.8, 9.5, 10.0, 9.3, 9.1, 9.3, 8.9, 8.1],
        '0001' => [9.9, 9.5, 9.2, 9.6, 8.7, 8.1, 9.0, 8.0, 6.8],
        '0010' => [9.8, 9.5, 9.0, 9.3, 8.9, 8.1, 8.8, 7.8, 6.9],
        '0011' => [9.5, 9.2, 8.4, 9.2, 8.1, 6.5, 8.0, 7.0, 4.8],
        '0021' => [9.2, 8.2, 7.2, 7.9, 6.9, 5.0, 6.9, 5.5, 2.7],
        '0100' => [9.9, 9.5, 9.2, 9.5, 9.0, 8.4, 9.2, 8.2, 7.2],
        '0101' => [9.7, 9.2, 8.5, 9.1, 8.3, 7.1, 8.1, 7.1, 5.3],
        '0110' => [9.5, 9.2, 8.5, 9.2, 8.0, 7.0, 8.4, 7.1, 5.0],
        '0111' => [9.3, 8.5, 7.3, 8.2, 7.2, 5.9, 7.0, 5.2, 3.0],
        '0121' => [8.6, 7.5, 5.2, 7.1, 5.2, 2.9, 6.3, 2.9, 1.7],
        '1000' => [9.8, 9.4, 9.1, 9.4, 8.6, 7.7, 8.7, 7.4, 6.3],
        '1001' => [9.5, 8.7, 8.1, 8.9, 7.4, 6.4, 7.5, 6.3, 4.9],
        '1010' => [9.4, 8.8, 7.6, 8.6, 7.4, 5.9, 7.2, 5.7, 5.2],
        '1011' => [8.9, 7.7, 6.7, 7.6, 5.8, 5.0, 5.7, 5.2, 2.5],
        '1021' => [8.3, 7.0, 5.4, 6.5, 5.8, 2.6, 5.3, 2.1, 1.3],
        '1100' => [9.5, 8.8, 7.6, 9.0, 7.5, 6.1, 7.7, 6.8, 5.2],
        '1101' => [9.0, 7.6, 7.0, 7.7, 6.2, 5.3, 6.6, 5.9, 3.0],
        '1110' => [8.9, 7.6, 6.2, 7.4, 5.7, 4.7, 6.1, 5.7, 2.4],
        '1111' => [7.8, 6.7, 5.8, 5.9, 5.7, 2.3, 5.2, 2.9, 1.6],
        '1121' => [7.1, 5.9, 3.0, 5.8, 2.6, 1.5, 2.3, 1.3, 0.6],
        '2000' => [9.3, 8.6, 7.5, 8.6, 7.4, 5.6, 7.0, 5.2, 4.0],
        '2001' => [8.7, 7.2, 5.8, 7.4, 6.1, 3.4, 5.4, 4.0, 2.2],
        '2010' => [8.5, 7.4, 6.2, 7.2, 5.5, 4.6, 5.3, 3.4, 1.9],
        '2011' => [7.5, 5.5, 5.1, 5.7, 4.1, 1.9, 3.6, 1.9, 0.8],
        '2021' => [6.4, 5.1, 2.0, 4.7, 2.1, 1.1, 2.4, 0.9, 0.4],
        '2100' => [8.8, 7.3, 6.0, 7.3, 5.9, 4.1, 5.4, 4.5, 2.0],
        '2101' => [7.5, 5.3, 5.0, 5.5, 4.0, 2.0, 4.3, 2.2, 1.1],
        '2110' => [7.5, 5.8, 4.0, 6.1, 4.8, 2.0, 4.6, 1.7, 0.8],
        '2111' => [5.5, 4.5, 2.1, 5.1, 1.8, 0.9, 1.8, 0.7, 0.2],
        '2121' => [5.3, 2.4, 1.4, 2.4, 1.2, 0.5, 1.0, 0.3, 0.1],
    ];

    /** Score d'un MacroVector, null s'il n'existe pas (aucun niveau plus bas pour cette classe). */
    public static function get(int $eq1, int $eq2, int $eq3, int $eq4, int $eq5, int $eq6): ?float
    {
        if ($eq4 > 2 || $eq5 > 2) {
            return null;
        }

        return self::SCORES[$eq1 . $eq2 . $eq3 . $eq6][3 * $eq4 + $eq5] ?? null;
    }
}
