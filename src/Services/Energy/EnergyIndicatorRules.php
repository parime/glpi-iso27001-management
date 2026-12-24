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

use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalIndicatorRules as IndicatorRules;

/**
 * Issue #1812 : règles des indicateurs de performance énergétique (IPÉ) et de leur situation
 * énergétique de référence (ISO 50001:2018, exigences 6.4 et 6.5), sans accès à la base.
 *
 * Mêmes règles de mesure que les indicateurs environnementaux d'ISO 14001
 * (EnvironmentalIndicatorRules : nombre saisi, sens attendu, prochaine mesure, cible atteinte, état,
 * évolution), reprises telles quelles. S'y ajoutent la période de la situation de référence (début
 * avant la fin, pas dans le futur) et l'échéance de la cible. Aucun texte de norme n'est repris.
 */
final class EnergyIndicatorRules
{
    public const ERROR_BASELINE_PERIOD = 'baseline_period';
    public const ERROR_BASELINE_FUTURE = 'baseline_future';

    /**
     * Erreur de saisie, ou chaîne vide : celles des indicateurs environnementaux, puis la période de
     * référence (début au plus tard à la fin, fin pas dans le futur).
     *
     * @param array<string, mixed> $fields
     */
    public static function error(array $fields, string $today): string
    {
        $error = IndicatorRules::error($fields, $today);
        if ($error !== '') {
            return $error;
        }
        $start = IndicatorRules::date($fields['baseline_start'] ?? null);
        $end = IndicatorRules::date($fields['baseline_end'] ?? null);
        if ($start !== null && $end !== null && $start > $end) {
            return self::ERROR_BASELINE_PERIOD;
        }

        return ($end ?? $start) !== null && ($end ?? $start) > $today ? self::ERROR_BASELINE_FUTURE : '';
    }

    /**
     * Écart de la dernière valeur à la référence, en pourcentage arrondi à l'unité (négatif : baisse) ;
     * null sans valeur ou sans référence non nulle.
     *
     * @param array<string, mixed> $fields
     */
    public static function changeFromBaseline(array $fields): ?int
    {
        $value = IndicatorRules::number($fields['last_value'] ?? null);
        $baseline = IndicatorRules::number($fields['baseline_value'] ?? null);
        if ($value === null || $baseline === null || abs($baseline) < 0.0005) {
            return null;
        }

        return (int) round(100 * ($value - $baseline) / abs($baseline));
    }
}
