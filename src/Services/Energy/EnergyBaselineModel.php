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
 * Issue #1902 : choix du modèle de la référence énergétique normalisée, sans accès à la base.
 *
 * Toutes les combinaisons d'une à trois variables sont calculées par régression linéaire
 * (LinearRegression) sur les mois complets de la période de référence. Un modèle est :
 * - impossible, sans aucun chiffre : trop peu de mois, variable constante, variables liées entre
 *   elles, consommation constante ;
 * - fragile : calculé, mais une raison au moins de s'en méfier est affichée ;
 * - valide sinon ; le meilleur R² ajusté est alors proposé, la personne choisit.
 *
 * Seuils statistiques : protocole public de mesure et vérification du programme Superior Energy
 * Performance du département de l'Énergie des États-Unis (19 novembre 2012), 3.4.5 : p du modèle sous
 * 0,10, p de chaque variable sous 0,20, une au moins sous 0,10, R² d'au moins 0,5 ; et 3.4.2 : au moins
 * douze mois dans la plupart des cas.
 * https://www.energy.gov/sites/prod/files/2014/05/f15/SEP_MV_Protocol.pdf
 * Le minimum de mois sous lequel rien n'est calculé et l'alerte de colinéarité (facteur d'inflation de
 * la variance au-delà de 10, usage statistique courant) sont des choix du plugin. Aucun seuil n'est
 * présenté comme venant d'ISO 50001 ou d'ISO 50006.
 *
 * @phpstan-import-type Fit from LinearRegression
 * @phpstan-type Observation array{month: string, state: string, kwh: float|null, values: array<int, float|null>}
 * @phpstan-type Reason array{code: string, variable: int}
 * @phpstan-type Model array{variables: list<int>, status: string, reasons: list<Reason>, months: list<string>,
 *     excluded: int, fit: Fit|null, ranges: array<int, array{min: float, max: float}>}
 */
final class EnergyBaselineModel
{
    public const MAX_VARIABLES = 3;
    public const MAX_MONTHS = 60;
    public const MIN_MONTHS = 6;
    public const RECOMMENDED_MONTHS = 12;

    public const DEFAULT_MIN_R2 = 0.5;
    public const MAX_MODEL_P = 0.10;
    public const MAX_VARIABLE_P = 0.20;
    public const MAX_BEST_VARIABLE_P = 0.10;
    public const MAX_VIF = 10.0;

    public const STATUS_VALID = 'valid';
    public const STATUS_FRAGILE = 'fragile';
    public const STATUS_IMPOSSIBLE = 'impossible';

    public const REASON_FEW_MONTHS = 'few_months';
    public const REASON_EXCLUDED = 'excluded_months';
    public const REASON_LOW_R2 = 'low_r2';
    public const REASON_MODEL_P = 'model_p';
    public const REASON_VARIABLE_P = 'variable_p';
    public const REASON_NO_STRONG_VARIABLE = 'no_strong_variable';
    public const REASON_VIF = 'vif';

    /** Seuil de R² réglé par l'administrateur, entre 0 et 0,99 ; illisible : celui du protocole cité. */
    public static function minR2(mixed $value): float
    {
        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }

        return is_numeric($value) && (float) $value >= 0.0 && (float) $value <= 0.99
            ? round((float) $value, 2)
            : self::DEFAULT_MIN_R2;
    }

    /** Nombre de mois sous lequel un modèle à $variables variables n'est pas calculé. */
    public static function minimumMonths(int $variables): int
    {
        return max(self::MIN_MONTHS, $variables + 4);
    }

    /**
     * Un modèle par combinaison de variables, le plus prometteur en premier : valides, fragiles, puis
     * impossibles ; à état égal, le meilleur R² ajusté.
     *
     * @param list<Observation> $observations
     * @param list<int> $variables
     * @return list<Model>
     */
    public static function candidates(array $observations, array $variables, float $minR2): array
    {
        $models = [];
        foreach (self::combinations(array_slice($variables, 0, self::MAX_VARIABLES)) as $combination) {
            $models[] = self::model($observations, $combination, $minR2);
        }
        usort($models, static fn (array $a, array $b): int => self::rank($a) <=> self::rank($b));

        return $models;
    }

    /**
     * @param Model $model
     * @return array{0: int, 1: float, 2: int}
     */
    private static function rank(array $model): array
    {
        $status = [self::STATUS_VALID => 0, self::STATUS_FRAGILE => 1];

        return [$status[$model['status']] ?? 2, -($model['fit']['adjusted_r2'] ?? 0.0), count($model['variables'])];
    }

    /**
     * @param list<int> $variables
     * @return list<list<int>> toutes les parties non vides, dans l'ordre des variables
     */
    private static function combinations(array $variables): array
    {
        $parts = [[]];
        foreach ($variables as $variable) {
            foreach ($parts as $part) {
                $parts[] = [...$part, $variable];
            }
        }

        return array_slice($parts, 1);
    }

    /**
     * @param list<Observation> $observations
     * @param list<int> $variables
     * @return Model
     */
    public static function model(array $observations, array $variables, float $minR2): array
    {
        [$months, $y, $columns] = self::usable($observations, $variables);
        $model = [
            'variables' => $variables,
            'status'    => self::STATUS_IMPOSSIBLE,
            'reasons'   => [],
            'months'    => $months,
            'excluded'  => count($observations) - count($months),
            'fit'       => null,
            'ranges'    => [],
        ];
        if (count($months) < self::minimumMonths(count($variables))) {
            $model['reasons'][] = ['code' => LinearRegression::ERROR_TOO_FEW, 'variable' => 0];

            return $model;
        }
        $result = LinearRegression::fit($y, $columns);
        if ($result['fit'] === null) {
            $model['reasons'][] = ['code' => $result['error'], 'variable' => $variables[$result['column']] ?? 0];

            return $model;
        }
        foreach ($variables as $j => $variable) {
            $model['ranges'][$variable] = ['min' => min($columns[$j]), 'max' => max($columns[$j])];
        }
        $model['fit'] = $result['fit'];
        $model['reasons'] = self::doubts($result['fit'], $variables, $model['excluded'], $minR2);
        $model['status'] = $model['reasons'] === [] ? self::STATUS_VALID : self::STATUS_FRAGILE;

        return $model;
    }

    /**
     * Mois dont la consommation et toutes les variables sont connues.
     *
     * @param list<Observation> $observations
     * @param list<int> $variables
     * @return array{0: list<string>, 1: list<float>, 2: list<list<float>>}
     */
    private static function usable(array $observations, array $variables): array
    {
        $months = [];
        $y = [];
        $columns = array_map(static fn (int $variable): array => [], $variables);
        foreach ($observations as $observation) {
            $values = [];
            foreach ($variables as $variable) {
                $values[] = $observation['values'][$variable] ?? null;
            }
            if ($observation['kwh'] === null || in_array(null, $values, true)) {
                continue;
            }
            $months[] = $observation['month'];
            $y[] = $observation['kwh'];
            foreach ($values as $j => $value) {
                $columns[$j][] = (float) $value;
            }
        }

        return [$months, $y, $columns];
    }

    /**
     * Raisons de se méfier d'un modèle calculé.
     *
     * @param Fit $fit
     * @param list<int> $variables
     * @return list<Reason>
     */
    private static function doubts(array $fit, array $variables, int $excluded, float $minR2): array
    {
        $strong = array_filter(
            $fit['coefficients'],
            static fn (array $coefficient): bool => $coefficient['p'] < self::MAX_BEST_VARIABLE_P
        );
        $codes = array_keys(array_filter([
            self::REASON_FEW_MONTHS         => $fit['n'] < self::RECOMMENDED_MONTHS,
            self::REASON_EXCLUDED           => $excluded > 0,
            self::REASON_LOW_R2             => $fit['r2'] < $minR2,
            self::REASON_MODEL_P            => $fit['f_p'] >= self::MAX_MODEL_P,
            self::REASON_NO_STRONG_VARIABLE => $strong === [],
        ]));
        $reasons = array_map(static fn (string $code): array => ['code' => $code, 'variable' => 0], $codes);
        foreach ($fit['coefficients'] as $j => $coefficient) {
            if ($coefficient['p'] >= self::MAX_VARIABLE_P) {
                $reasons[] = ['code' => self::REASON_VARIABLE_P, 'variable' => $variables[$j]];
            }
            if ($coefficient['vif'] > self::MAX_VIF) {
                $reasons[] = ['code' => self::REASON_VIF, 'variable' => $variables[$j]];
            }
        }

        return $reasons;
    }
}
