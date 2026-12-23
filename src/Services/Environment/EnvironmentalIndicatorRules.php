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

namespace GlpiPlugin\Grcmanager\Services\Environment;

/**
 * Issue #1506 (lot 3) : règles des indicateurs de performance environnementale rattachés aux
 * objectifs (ISO 14001, exigences 6.2 et 9.1.1), sans accès à la base.
 *
 * Aucun texte de norme n'est repris. Source publique suivie : le règlement (CE) n° 1221/2009 (EMAS),
 * version consolidée, https://eur-lex.europa.eu/legal-content/FR/TXT/?uri=CELEX:02009R1221-20190109 :
 * annexe IV, section C, point 2 : indicateurs de base dans les domaines de l'énergie, des matières, de
 * l'eau, des déchets, de l'utilisation des sols au regard de la biodiversité et des émissions, chacun
 * exprimé par une valeur annuelle (consommation ou impact, avec son unité) rapportée au besoin à
 * l'activité. D'où les domaines proposés (plus « autre ») et l'unité libre. Le sens attendu (baisse ou
 * hausse), la cible, la valeur de départ et la périodicité de mesure (3 mois par défaut, 12 au plus)
 * sont des choix de l'organisation ; ces valeurs par défaut sont des choix du plugin.
 */
final class EnvironmentalIndicatorRules
{
    public const AREA_ENERGY = 'energy';
    public const AREA_MATERIALS = 'materials';
    public const AREA_WATER = 'water';
    public const AREA_WASTE = 'waste';
    public const AREA_BIODIVERSITY = 'biodiversity';
    public const AREA_EMISSIONS = 'emissions';
    public const AREA_OTHER = 'other';

    public const AREAS = [
        self::AREA_ENERGY, self::AREA_MATERIALS, self::AREA_WATER, self::AREA_WASTE,
        self::AREA_BIODIVERSITY, self::AREA_EMISSIONS, self::AREA_OTHER,
    ];

    public const DIRECTION_DECREASE = 'decrease';
    public const DIRECTION_INCREASE = 'increase';

    public const STATE_NO_DATA = 'no_data';
    public const STATE_OVERDUE = 'overdue';
    public const STATE_OFF_TARGET = 'off_target';
    public const STATE_ON_TARGET = 'on_target';
    public const STATE_NO_TARGET = 'no_target';

    public const TREND_NONE = '';
    public const TREND_BETTER = 'better';
    public const TREND_WORSE = 'worse';
    public const TREND_STABLE = 'stable';

    /** Périodicité de mesure, en mois : 3 par défaut, une fois par an au moins (valeur annuelle EMAS). */
    public const DEFAULT_MONTHS = 3;
    public const MAX_MONTHS = 12;

    /** Bornes d'une valeur (colonnes decimal(14,3)). */
    public const MAX_ABS = 99999999999.0;

    public const ERROR_MEASURE_FUTURE = 'measure_future';
    public const ERROR_VALUE_WITHOUT_DATE = 'value_without_date';
    public const ERROR_DATE_WITHOUT_VALUE = 'date_without_value';
    public const ERROR_OUT_OF_RANGE = 'out_of_range';

    public static function area(mixed $value): string
    {
        return is_string($value) && in_array($value, self::AREAS, true) ? $value : self::AREA_OTHER;
    }

    public static function direction(mixed $value): string
    {
        return $value === self::DIRECTION_INCREASE ? self::DIRECTION_INCREASE : self::DIRECTION_DECREASE;
    }

    /** Périodicité de 1 à 12 mois ; vide ou illisible : 3. */
    public static function months(mixed $value): int
    {
        if (!is_numeric($value) || (int) $value <= 0) {
            return self::DEFAULT_MONTHS;
        }

        return min((int) $value, self::MAX_MONTHS);
    }

    /** Date AAAA-MM-JJ valide, null sinon. */
    public static function date(mixed $value): ?string
    {
        return EnvironmentalAspectRules::date($value);
    }

    /** Nombre saisi (virgule décimale acceptée, espaces retirés), null si vide ou illisible. */
    public static function number(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        if (!is_string($value)) {
            return null;
        }
        $clean = str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], trim($value));

        return $clean !== '' && is_numeric($clean) ? (float) $clean : null;
    }

    /** Prochaine mesure attendue : dernière mesure + périodicité ; null sans mesure. */
    public static function nextMeasure(?string $last, int $months): ?string
    {
        return EnvironmentalEmergencyRules::nextExercise($last, self::months($months));
    }

    /** Cible atteinte par $value, selon le sens attendu ? */
    public static function reached(float $value, float $target, string $direction): bool
    {
        return self::direction($direction) === self::DIRECTION_INCREASE ? $value >= $target : $value <= $target;
    }

    /**
     * Cible atteinte par la dernière valeur : 1 oui, 0 non, null sans valeur ou sans cible (colonne
     * calculée target_reached, filtre de la liste).
     *
     * @param array<string, mixed> $fields
     */
    public static function targetReached(array $fields): ?int
    {
        $value = self::number($fields['last_value'] ?? null);
        $target = self::number($fields['target_value'] ?? null);
        if ($value === null || $target === null) {
            return null;
        }

        return self::reached($value, $target, (string) ($fields['direction'] ?? '')) ? 1 : 0;
    }

    /**
     * État de l'indicateur : jamais mesuré, mesure en retard, cible non atteinte, atteinte, ou sans
     * cible chiffrée. Le retard passe avant la cible : une valeur périmée ne dit plus rien.
     *
     * @param array<string, mixed> $fields
     */
    public static function state(array $fields, string $today): string
    {
        $value = self::number($fields['last_value'] ?? null);
        $date = self::date($fields['last_measure_date'] ?? null);
        if ($value === null || $date === null) {
            return self::STATE_NO_DATA;
        }
        $next = self::nextMeasure($date, self::months($fields['measure_months'] ?? null));
        if ($next !== null && $next < $today) {
            return self::STATE_OVERDUE;
        }
        return match (self::targetReached($fields)) {
            null    => self::STATE_NO_TARGET,
            1       => self::STATE_ON_TARGET,
            default => self::STATE_OFF_TARGET,
        };
    }

    /**
     * Évolution depuis la mesure précédente, selon le sens attendu ; rien sans deux mesures.
     *
     * @param array<string, mixed> $fields
     */
    public static function trend(array $fields): string
    {
        $value = self::number($fields['last_value'] ?? null);
        $previous = self::number($fields['previous_value'] ?? null);
        if ($value === null || $previous === null) {
            return self::TREND_NONE;
        }
        if (abs($value - $previous) < 0.0005) {
            return self::TREND_STABLE;
        }
        $up = $value > $previous;

        return $up === (self::direction($fields['direction'] ?? '') === self::DIRECTION_INCREASE)
            ? self::TREND_BETTER
            : self::TREND_WORSE;
    }

    /**
     * Erreur de saisie, ou chaîne vide : mesure pas dans le futur, valeur et date données ensemble,
     * valeurs dans les bornes des colonnes.
     *
     * @param array<string, mixed> $fields
     */
    public static function error(array $fields, string $today): string
    {
        $value = self::number($fields['last_value'] ?? null);
        $date = self::date($fields['last_measure_date'] ?? null);
        foreach (['last_value', 'target_value', 'baseline_value'] as $field) {
            $number = self::number($fields[$field] ?? null);
            if ($number !== null && abs($number) > self::MAX_ABS) {
                return self::ERROR_OUT_OF_RANGE;
            }
        }

        return match (true) {
            $date !== null && $date > $today => self::ERROR_MEASURE_FUTURE,
            $value !== null && $date === null => self::ERROR_VALUE_WITHOUT_DATE,
            $value === null && $date !== null => self::ERROR_DATE_WITHOUT_VALUE,
            default                           => '',
        };
    }

    /** @return array{color: string, icon: string} */
    public static function stateStyle(string $state): array
    {
        return match ($state) {
            self::STATE_OFF_TARGET => ['color' => 'red', 'icon' => 'ti-target-off'],
            self::STATE_OVERDUE    => ['color' => 'orange', 'icon' => 'ti-calendar-exclamation'],
            self::STATE_NO_DATA    => ['color' => 'secondary', 'icon' => 'ti-chart-dots'],
            self::STATE_NO_TARGET  => ['color' => 'blue', 'icon' => 'ti-chart-line'],
            default                => ['color' => 'green', 'icon' => 'ti-target-arrow'],
        };
    }

    /** @return array{color: string, icon: string} */
    public static function trendStyle(string $trend): array
    {
        return match ($trend) {
            self::TREND_BETTER => ['color' => 'green', 'icon' => 'ti-trending-up'],
            self::TREND_WORSE  => ['color' => 'red', 'icon' => 'ti-trending-down'],
            default            => ['color' => 'secondary', 'icon' => 'ti-arrows-horizontal'],
        };
    }
}
