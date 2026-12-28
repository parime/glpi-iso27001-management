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
 * Issue #1902 : référence énergétique validée (figée) et ce qu'elle dit des mois suivants, sans accès
 * à la base.
 *
 * - freeze() garde tout ce qu'il faut pour relire la référence plus tard : variables (nom, unité,
 *   coefficient, plage), constante, qualité, seuil appliqué, compteurs et données d'apprentissage ;
 * - report() compare chaque mois mesuré à la consommation attendue. Un mois sans consommation sûre,
 *   sans valeur d'une variable ou hors de la plage d'apprentissage n'est jamais compté dans les
 *   totaux : la droite n'est pas prolongée au-delà de ce qui a été observé ;
 * - reviewReasons() dit pourquoi la référence doit être revue.
 *
 * @phpstan-import-type Model from EnergyBaselineModel
 * @phpstan-import-type Observation from EnergyBaselineModel
 * @phpstan-type FrozenVariable array{id: int, name: string, unit: string, coefficient: float, error: float,
 *     p: float, vif: float, min: float, max: float}
 * @phpstan-type FrozenRow array{month: string, kwh: float, values: array<int, float>}
 * @phpstan-type Frozen array{variables: list<FrozenVariable>, intercept: float, n: int, r2: float,
 *     adjusted_r2: float, f_p: float, residual_sd: float, min_r2: float, status: string,
 *     reasons: list<array{code: string, variable: int}>, series: list<string>, energyuses_id: int,
 *     data: list<FrozenRow>}
 * @phpstan-type Line array{month: string, kwh: float|null, expected: float|null, saving: float|null,
 *     state: string, reading_state: string, variables: list<int>}
 */
final class EnergyBaselineReport
{
    public const STATE_COUNTED = 'counted';
    public const STATE_NO_CONSUMPTION = 'no_consumption';
    public const STATE_NO_VARIABLE = 'no_variable';
    public const STATE_OUT_OF_RANGE = 'out_of_range';
    public const STATE_NOT_MEANINGFUL = 'not_meaningful';

    public const REVIEW_PERIOD = 'period';
    public const REVIEW_USE = 'use';
    public const REVIEW_DATA = 'data';
    public const REVIEW_METERS = 'meters';
    public const REVIEW_RANGE = 'range';
    public const REVIEW_CHANGE = 'change';

    /** Mois hors plage, parmi les douze derniers, à partir desquels la référence est à revoir. */
    public const RANGE_ALERT_MONTHS = 3;

    /** Écart d'arrondi des valeurs enregistrées (trois décimales). */
    private const ROUNDING = 0.0005;

    /**
     * Copie complète d'un modèle calculé, à garder telle quelle ; null s'il n'est pas calculable.
     *
     * @param Model $model
     * @param array<int, array{name: string, unit: string}> $names
     * @param list<Observation> $observations
     * @param list<string> $series
     * @return Frozen|null
     */
    public static function freeze(
        array $model,
        array $names,
        array $observations,
        array $series,
        int $useId,
        float $minR2
    ): ?array {
        $fit = $model['fit'];
        if ($fit === null) {
            return null;
        }
        $variables = [];
        foreach ($model['variables'] as $j => $id) {
            $coefficient = $fit['coefficients'][$j];
            $variables[] = [
                'id'          => $id,
                'name'        => $names[$id]['name'],
                'unit'        => $names[$id]['unit'],
                'coefficient' => $coefficient['value'],
                'error'       => $coefficient['error'],
                'p'           => $coefficient['p'],
                'vif'         => $coefficient['vif'],
                'min'         => $model['ranges'][$id]['min'],
                'max'         => $model['ranges'][$id]['max'],
            ];
        }
        $data = [];
        foreach ($observations as $observation) {
            if (!in_array($observation['month'], $model['months'], true)) {
                continue;
            }
            $values = [];
            foreach ($model['variables'] as $id) {
                $values[$id] = (float) $observation['values'][$id];
            }
            $data[] = ['month' => $observation['month'], 'kwh' => (float) $observation['kwh'], 'values' => $values];
        }

        return [
            'variables'     => $variables,
            'intercept'     => $fit['intercept'],
            'n'             => $fit['n'],
            'r2'            => $fit['r2'],
            'adjusted_r2'   => $fit['adjusted_r2'],
            'f_p'           => $fit['f_p'],
            'residual_sd'   => $fit['residual_sd'],
            'min_r2'        => $minR2,
            'status'        => $model['status'],
            'reasons'       => $model['reasons'],
            'series'        => $series,
            'energyuses_id' => $useId,
            'data'          => $data,
        ];
    }

    /**
     * Mois mesurés comparés à la référence.
     *
     * @param Frozen $frozen
     * @param list<Observation> $observations
     * @return list<Line>
     */
    public static function report(array $frozen, array $observations): array
    {
        return array_map(static fn (array $observation): array => self::line($frozen, $observation), $observations);
    }

    /**
     * @param Frozen $frozen
     * @param Observation $observation
     * @return Line
     */
    private static function line(array $frozen, array $observation): array
    {
        $missing = [];
        $outside = [];
        $expected = $frozen['intercept'];
        foreach ($frozen['variables'] as $variable) {
            $value = $observation['values'][$variable['id']] ?? null;
            if ($value === null) {
                $missing[] = $variable['id'];
                continue;
            }
            if ($value < $variable['min'] - self::ROUNDING || $value > $variable['max'] + self::ROUNDING) {
                $outside[] = $variable['id'];
            }
            $expected += $variable['coefficient'] * $value;
        }
        $state = match (true) {
            $missing !== []              => self::STATE_NO_VARIABLE,
            $outside !== []              => self::STATE_OUT_OF_RANGE,
            $expected <= 0.0             => self::STATE_NOT_MEANINGFUL,
            $observation['kwh'] === null => self::STATE_NO_CONSUMPTION,
            default                      => self::STATE_COUNTED,
        };
        $known = in_array($state, [self::STATE_COUNTED, self::STATE_NO_CONSUMPTION], true);

        return [
            'month'         => $observation['month'],
            'kwh'           => $observation['kwh'],
            'expected'      => $known ? $expected : null,
            'saving'        => $state === self::STATE_COUNTED ? $expected - (float) $observation['kwh'] : null,
            'state'         => $state,
            'reading_state' => $observation['state'],
            'variables'     => $missing !== [] ? $missing : $outside,
        ];
    }

    /**
     * Totaux par année civile, avec les seuls mois comptés ; la plus récente en premier.
     *
     * @param list<Line> $lines
     * @return array<int, array{months: int, skipped: int, kwh: float, expected: float, saving: float,
     *     percent: float|null}>
     */
    public static function years(array $lines): array
    {
        $years = [];
        foreach ($lines as $line) {
            $year = (int) substr($line['month'], 0, 4);
            $total = $years[$year] ?? [
                'months' => 0, 'skipped' => 0, 'kwh' => 0.0, 'expected' => 0.0, 'saving' => 0.0, 'percent' => null,
            ];
            if ($line['state'] === self::STATE_COUNTED) {
                $total['months']++;
                $total['kwh'] += (float) $line['kwh'];
                $total['expected'] += (float) $line['expected'];
                $total['saving'] += (float) $line['saving'];
                $total['percent'] = 100.0 * $total['saving'] / $total['expected'];
            } else {
                $total['skipped']++;
            }
            $years[$year] = $total;
        }
        krsort($years);

        return $years;
    }

    /**
     * Les données d'apprentissage ont-elles changé depuis la validation ?
     *
     * @param Frozen $frozen
     * @param list<Observation> $observations données actuelles des mêmes mois
     */
    public static function dataChanged(array $frozen, array $observations): bool
    {
        $current = array_column($observations, null, 'month');
        foreach ($frozen['data'] as $row) {
            $now = $current[$row['month']] ?? ['kwh' => null, 'values' => []];
            if (self::differs($now['kwh'], $row['kwh'])) {
                return true;
            }
            foreach ($row['values'] as $id => $value) {
                if (self::differs($now['values'][$id] ?? null, $value)) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function differs(?float $now, float $before): bool
    {
        return $now === null || abs($now - $before) >= self::ROUNDING;
    }

    /**
     * Raisons de revoir la référence.
     *
     * @param Frozen $frozen
     * @param list<Line> $lines mois suivants, du plus ancien au plus récent
     * @param array{period_changed: bool, use_changed: bool, data_changed: bool, series: list<string>,
     *     major_change: bool} $facts
     * @return list<string>
     */
    public static function reviewReasons(array $frozen, array $lines, array $facts): array
    {
        $outside = array_filter(
            array_slice($lines, -12),
            static fn (array $line): bool => $line['state'] === self::STATE_OUT_OF_RANGE
        );

        return array_keys(array_filter([
            self::REVIEW_CHANGE => $facts['major_change'],
            self::REVIEW_PERIOD => $facts['period_changed'],
            self::REVIEW_USE    => $facts['use_changed'],
            self::REVIEW_DATA   => $facts['data_changed'],
            self::REVIEW_METERS => array_diff($facts['series'], $frozen['series']) !== [],
            self::REVIEW_RANGE  => count($outside) >= self::RANGE_ALERT_MONTHS,
        ]));
    }
}
