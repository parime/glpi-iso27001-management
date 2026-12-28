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
 * Issue #1902 : régression linéaire par les moindres carrés, à une ou plusieurs variables, en PHP
 * pur et sans dépendance.
 *
 * Méthode : chaque variable est centrée puis ramenée à une norme de 1, et le système est résolu par
 * une factorisation QR (réflexions de Householder). Les équations normales, qui élèvent au carré le
 * conditionnement, ne sont jamais formées. Vérifiée dans les tests avec les jeux Norris et Longley du
 * NIST (Statistical Reference Datasets, https://www.itl.nist.gov/div898/strd/lls/lls.shtml).
 *
 * Un calcul impossible n'a pas de résultat : `error` dit pourquoi et `column` nomme la variable.
 *
 * @phpstan-type Coefficient array{value: float, error: float, p: float, vif: float}
 * @phpstan-type Fit array{intercept: float, intercept_error: float, coefficients: list<Coefficient>, n: int,
 *     freedom: int, r2: float, adjusted_r2: float, residual_sd: float, f: float, f_p: float}
 */
final class LinearRegression
{
    public const ERROR_TOO_FEW = 'too_few';
    public const ERROR_CONSTANT_VARIABLE = 'constant_variable';
    public const ERROR_CONSTANT_RESULT = 'constant_result';
    public const ERROR_LINKED = 'linked';
    public const ERROR_INVALID = 'invalid';

    /** Dispersion relative en dessous de laquelle une série est constante. */
    private const CONSTANT_TOLERANCE = 1.0e-10;

    /** Part propre d'une variable (norme 1) en dessous de laquelle les autres la déterminent. */
    private const RANK_TOLERANCE = 1.0e-7;

    /**
     * @param list<float> $y valeurs expliquées
     * @param list<list<float>> $columns une liste de valeurs par variable, dans l'ordre de $y
     * @return array{error: string, column: int, fit: Fit|null} column : rang de la variable en cause, -1 sinon
     */
    public static function fit(array $y, array $columns): array
    {
        $n = count($y);
        $k = count($columns);
        foreach ([$y, ...$columns] as $series) {
            if (count($series) !== $n || array_filter($series, 'is_finite') !== $series) {
                return self::failure(self::ERROR_INVALID);
            }
        }
        // Au moins un degré de liberté : sinon la droite passe par tous les points et ne prouve rien.
        if ($k === 0 || $n < $k + 2) {
            return self::failure(self::ERROR_TOO_FEW);
        }
        $means = [];
        $norms = [];
        $scaled = [];
        foreach ($columns as $j => $column) {
            [$centred, $means[$j], $norms[$j]] = self::centre($column);
            if ($norms[$j] === 0.0) {
                return self::failure(self::ERROR_CONSTANT_VARIABLE, $j);
            }
            $scaled[$j] = array_map(static fn (float $value): float => $value / $norms[$j], $centred);
        }
        [$target, $meanY, $normY] = self::centre($y);
        if ($normY === 0.0) {
            return self::failure(self::ERROR_CONSTANT_RESULT);
        }
        [$r, $qty, $linked] = self::householder($scaled, $target);
        if ($linked >= 0) {
            return self::failure(self::ERROR_LINKED, $linked);
        }

        return [
            'error'  => '',
            'column' => -1,
            'fit'    => self::statistics($r, $qty, $means, $norms, $meanY, $normY, $n),
        ];
    }

    /** @return array{error: string, column: int, fit: null} */
    private static function failure(string $error, int $column = -1): array
    {
        return ['error' => $error, 'column' => $column, 'fit' => null];
    }

    /**
     * Série centrée, moyenne et norme (0 si la série est constante). La moyenne est corrigée par la
     * moyenne des écarts, pour ne pas perdre de chiffres sur de grandes valeurs.
     *
     * @param list<float> $series
     * @return array{0: list<float>, 1: float, 2: float}
     */
    private static function centre(array $series): array
    {
        $n = count($series);
        $mean = array_sum($series) / $n;
        $mean += array_sum(array_map(static fn (float $value): float => $value - $mean, $series)) / $n;
        $centred = array_map(static fn (float $value): float => $value - $mean, $series);
        $norm = sqrt(self::dot($centred, $centred));
        $largest = max(array_map('abs', $series));

        return [$centred, $mean, $norm <= self::CONSTANT_TOLERANCE * $largest * sqrt($n) ? 0.0 : $norm];
    }

    /**
     * Factorisation QR par réflexions de Householder, appliquées aussi à $y.
     *
     * @param array<int, list<float>> $a colonnes de norme 1
     * @param list<float> $y
     * @return array{0: array<int, array<int, float>>, 1: list<float>, 2: int} R (R[ligne][colonne]), Q'y,
     *     rang de la première variable déterminée par les précédentes (-1 si aucune)
     */
    private static function householder(array $a, array $y): array
    {
        $n = count($y);
        $k = count($a);
        $r = [];
        for ($j = 0; $j < $k; $j++) {
            $v = array_fill(0, $n, 0.0);
            for ($i = $j; $i < $n; $i++) {
                $v[$i] = $a[$j][$i];
            }
            $norm = sqrt(self::dot($v, $v));
            if ($norm < self::RANK_TOLERANCE) {
                return [[], [], $j];
            }
            // Signe opposé au premier terme : pas de soustraction de nombres voisins.
            $alpha = $v[$j] > 0 ? -$norm : $norm;
            $v[$j] -= $alpha;
            $length = self::dot($v, $v);
            for ($c = $j; $c < $k; $c++) {
                $a[$c] = self::reflect($a[$c], $v, $length);
                $r[$j][$c] = $a[$c][$j];
            }
            $y = self::reflect($y, $v, $length);
        }

        return [$r, $y, -1];
    }

    /**
     * @param list<float> $x
     * @param list<float> $v
     * @return list<float>
     */
    private static function reflect(array $x, array $v, float $length): array
    {
        $factor = 2.0 * self::dot($v, $x) / $length;

        return array_map(static fn (float $value, float $part): float => $value - $factor * $part, $x, $v);
    }

    /**
     * Coefficients, erreurs types, R², tests de Student et de Fisher.
     *
     * @param array<int, array<int, float>> $r
     * @param list<float> $qty
     * @param array<int, float> $means
     * @param array<int, float> $norms
     * @return Fit
     */
    private static function statistics(
        array $r,
        array $qty,
        array $means,
        array $norms,
        float $meanY,
        float $normY,
        int $n
    ): array {
        $k = count($means);
        $freedom = $n - $k - 1;
        $explained = 0.0;
        $residual = 0.0;
        foreach ($qty as $i => $value) {
            if ($i < $k) {
                $explained += $value * $value;
            } else {
                $residual += $value * $value;
            }
        }
        $total = $normY * $normY;
        $variance = $residual / $freedom;
        $beta = self::backSubstitute($r, $qty);
        $inverse = self::inverse($r);
        $intercept = $meanY;
        // Variance de la constante : 1/n + m' (X'X)^-1 m, avec m les moyennes ramenées à l'échelle.
        $spread = array_fill(0, $k, 0.0);
        $coefficients = [];
        for ($j = 0; $j < $k; $j++) {
            $slope = $beta[$j] / $norms[$j];
            $intercept -= $slope * $means[$j];
            $vif = 0.0;
            for ($c = $j; $c < $k; $c++) {
                $vif += $inverse[$j][$c] ** 2;
                $spread[$c] += $inverse[$j][$c] * $means[$j] / $norms[$j];
            }
            $error = sqrt($variance * $vif) / $norms[$j];
            $coefficients[] = [
                'value' => $slope,
                'error' => $error,
                'p'     => $error > 0.0 ? StatisticalDistribution::studentTwoSided($slope / $error, $freedom) : 0.0,
                'vif'   => $vif,
            ];
        }
        $r2 = min(1.0, max(0.0, 1.0 - $residual / $total));
        $f = $variance > 0.0 ? $explained / $k / $variance : INF;

        return [
            'intercept'       => $intercept,
            'intercept_error' => sqrt($variance * (1.0 / $n + self::dot($spread, $spread))),
            'coefficients'    => $coefficients,
            'n'               => $n,
            'freedom'         => $freedom,
            'r2'              => $r2,
            'adjusted_r2'     => 1.0 - (1.0 - $r2) * ($n - 1) / $freedom,
            'residual_sd'     => sqrt($variance),
            'f'               => $f,
            'f_p'             => StatisticalDistribution::fisherUpper($f, $k, $freedom),
        ];
    }

    /**
     * @param array<int, array<int, float>> $r triangulaire supérieure
     * @param list<float> $b
     * @return array<int, float>
     */
    private static function backSubstitute(array $r, array $b): array
    {
        $x = [];
        for ($i = count($r) - 1; $i >= 0; $i--) {
            $sum = $b[$i];
            foreach ($x as $c => $value) {
                $sum -= $r[$i][$c] * $value;
            }
            $x[$i] = $sum / $r[$i][$i];
        }

        return $x;
    }

    /**
     * Inverse de la matrice triangulaire supérieure R ; (X'X)^-1 = R^-1 (R^-1)'.
     *
     * @param array<int, array<int, float>> $r
     * @return array<int, array<int, float>> [ligne][colonne]
     */
    private static function inverse(array $r): array
    {
        $k = count($r);
        $inverse = [];
        for ($c = 0; $c < $k; $c++) {
            $unit = array_fill(0, $k, 0.0);
            $unit[$c] = 1.0;
            foreach (self::backSubstitute($r, $unit) as $line => $value) {
                $inverse[$line][$c] = $value;
            }
        }

        return $inverse;
    }

    /**
     * @param list<float> $a
     * @param list<float> $b
     */
    private static function dot(array $a, array $b): float
    {
        $sum = 0.0;
        foreach ($a as $i => $value) {
            $sum += $value * $b[$i];
        }

        return $sum;
    }
}
