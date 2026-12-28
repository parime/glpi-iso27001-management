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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Energy;

use GlpiPlugin\Grcmanager\Services\Energy\LinearRegression;
use GlpiPlugin\Grcmanager\Services\Energy\StatisticalDistribution;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1902 : régression linéaire vérifiée avec des jeux de référence publiés, valeurs certifiées du
 * NIST, Statistical Reference Datasets (domaine public) :
 * - Norris, une variable, 36 observations, difficulté basse :
 *   https://www.itl.nist.gov/div898/strd/lls/data/LINKS/DATA/Norris.dat
 * - Longley, six variables très liées entre elles, 16 observations, difficulté haute :
 *   https://www.itl.nist.gov/div898/strd/lls/data/LINKS/DATA/Longley.dat
 */
final class LinearRegressionTest extends TestCase
{
    /** Écart relatif accepté avec les valeurs certifiées (données par le NIST avec 15 chiffres). */
    private const RELATIVE = 1.0e-9;

    private const NORRIS = [
        [0.1, 0.2], [338.8, 337.4], [118.1, 118.2], [888.0, 884.6], [9.2, 10.1], [228.1, 226.5],
        [668.5, 666.3], [998.5, 996.3], [449.1, 448.6], [778.9, 777.0], [559.2, 558.2], [0.3, 0.4],
        [0.1, 0.6], [778.1, 775.5], [668.8, 666.9], [339.3, 338.0], [448.9, 447.5], [10.8, 11.6],
        [557.7, 556.0], [228.3, 228.1], [998.0, 995.8], [888.8, 887.6], [119.6, 120.2], [0.3, 0.3],
        [0.6, 0.3], [557.6, 556.8], [339.3, 339.1], [888.0, 887.2], [998.5, 999.0], [778.9, 779.0],
        [10.2, 11.1], [117.6, 118.3], [228.9, 229.2], [668.4, 669.1], [449.2, 448.9], [0.2, 0.5],
    ];

    private const LONGLEY = [
        [60323, 83.0, 234289, 2356, 1590, 107608, 1947],
        [61122, 88.5, 259426, 2325, 1456, 108632, 1948],
        [60171, 88.2, 258054, 3682, 1616, 109773, 1949],
        [61187, 89.5, 284599, 3351, 1650, 110929, 1950],
        [63221, 96.2, 328975, 2099, 3099, 112075, 1951],
        [63639, 98.1, 346999, 1932, 3594, 113270, 1952],
        [64989, 99.0, 365385, 1870, 3547, 115094, 1953],
        [63761, 100.0, 363112, 3578, 3350, 116219, 1954],
        [66019, 101.2, 397469, 2904, 3048, 117388, 1955],
        [67857, 104.6, 419180, 2822, 2857, 118734, 1956],
        [68169, 108.4, 442769, 2936, 2798, 120445, 1957],
        [66513, 110.8, 444546, 4681, 2637, 121950, 1958],
        [68655, 112.6, 482704, 3813, 2552, 123366, 1959],
        [69564, 114.2, 502601, 3931, 2514, 125368, 1960],
        [69331, 115.7, 518173, 4806, 2572, 127852, 1961],
        [70551, 116.9, 554894, 4007, 2827, 130081, 1962],
    ];

    private static function assertRelative(float $expected, float $actual, string $what): void
    {
        self::assertEqualsWithDelta($expected, $actual, abs($expected) * self::RELATIVE, $what);
    }

    /**
     * @param list<list<float|int>> $rows y puis les variables
     * @return array{0: list<float>, 1: list<list<float>>}
     */
    private static function split(array $rows): array
    {
        $columns = array_map(null, ...$rows);
        $columns = array_map(static fn (array $column): array => array_map('floatval', $column), $columns);

        return [array_shift($columns), array_values($columns)];
    }

    public function testNorrisCertifiedValues(): void
    {
        [$y, $columns] = self::split(self::NORRIS);
        $result = LinearRegression::fit($y, $columns);
        $this->assertSame('', $result['error']);
        $fit = $result['fit'];
        $this->assertNotNull($fit);
        self::assertRelative(-0.262323073774029, $fit['intercept'], 'B0');
        self::assertRelative(0.232818234301152, $fit['intercept_error'], 'erreur type de B0');
        self::assertRelative(1.00211681802045, $fit['coefficients'][0]['value'], 'B1');
        self::assertRelative(0.429796848199937E-03, $fit['coefficients'][0]['error'], 'erreur type de B1');
        self::assertRelative(0.884796396144373, $fit['residual_sd'], 'écart type résiduel');
        self::assertRelative(0.999993745883712, $fit['r2'], 'R2');
        self::assertRelative(5436385.54079785, $fit['f'], 'F');
        $this->assertSame(36, $fit['n']);
        $this->assertSame(34, $fit['freedom']);
    }

    public function testLongleyCertifiedValues(): void
    {
        [$y, $columns] = self::split(self::LONGLEY);
        $fit = LinearRegression::fit($y, $columns)['fit'];
        $this->assertNotNull($fit);
        self::assertRelative(-3482258.63459582, $fit['intercept'], 'B0');
        self::assertRelative(890420.383607373, $fit['intercept_error'], 'erreur type de B0');
        $certified = [
            [15.0618722713733, 84.9149257747669],
            [-0.358191792925910E-01, 0.334910077722432E-01],
            [-2.02022980381683, 0.488399681651699],
            [-1.03322686717359, 0.214274163161675],
            [-0.511041056535807E-01, 0.226073200069370],
            [1829.15146461355, 455.478499142212],
        ];
        foreach ($certified as $j => [$value, $error]) {
            self::assertRelative($value, $fit['coefficients'][$j]['value'], 'B' . ($j + 1));
            self::assertRelative($error, $fit['coefficients'][$j]['error'], 'erreur type de B' . ($j + 1));
        }
        self::assertRelative(304.854073561965, $fit['residual_sd'], 'écart type résiduel');
        self::assertRelative(0.995479004577296, $fit['r2'], 'R2');
        self::assertRelative(330.285339234588, $fit['f'], 'F');
        $this->assertGreaterThan(10.0, $fit['coefficients'][1]['vif']);
    }

    public function testImpossibleCasesHaveNoFigures(): void
    {
        $y = [10.0, 12.0, 15.0, 11.0, 18.0];
        $x = [1.0, 2.0, 3.0, 1.5, 4.0];
        $cases = [
            [LinearRegression::ERROR_TOO_FEW, -1, [1.0, 2.0], [[1.0, 2.0]]],
            [LinearRegression::ERROR_TOO_FEW, -1, $y, []],
            [LinearRegression::ERROR_CONSTANT_VARIABLE, 1, $y, [$x, [0.1, 0.1, 0.1, 0.1, 0.1]]],
            [LinearRegression::ERROR_CONSTANT_RESULT, -1, [7.0, 7.0, 7.0, 7.0, 7.0], [$x]],
            // Même grandeur dans une autre unité, avec un décalage (degrés Celsius et Fahrenheit).
            [LinearRegression::ERROR_LINKED, 1, $y, [
                $x, array_map(static fn (float $value): float => 32.0 + 1.8 * $value, $x),
            ]],
            [LinearRegression::ERROR_INVALID, -1, $y, [[1.0, 2.0, 3.0]]],
            [LinearRegression::ERROR_INVALID, -1, $y, [[1.0, NAN, 3.0, 4.0, 5.0]]],
        ];
        foreach ($cases as $i => [$error, $column, $values, $columns]) {
            $this->assertSame(
                ['error' => $error, 'column' => $column, 'fit' => null],
                LinearRegression::fit($values, $columns),
                'cas ' . $i
            );
        }
    }

    public function testPerfectLineIsNotAnError(): void
    {
        $fit = LinearRegression::fit([3.0, 5.0, 7.0, 9.0], [[1.0, 2.0, 3.0, 4.0]])['fit'];
        $this->assertNotNull($fit);
        $this->assertEqualsWithDelta(2.0, $fit['coefficients'][0]['value'], 1.0e-12);
        $this->assertEqualsWithDelta(1.0, $fit['intercept'], 1.0e-12);
        $this->assertEqualsWithDelta(1.0, $fit['r2'], 1.0e-12);
        $this->assertLessThan(1.0e-6, $fit['f_p']);
    }

    /**
     * Quantiles usuels à 5 % des tables de Student et de Fisher, par exemple NIST/SEMATECH e-Handbook of
     * Statistical Methods, 1.3.6.7.2 et 1.3.6.7.3 (https://www.itl.nist.gov/div898/handbook/).
     */
    public function testDistributionsMatchTheUsualTables(): void
    {
        foreach ([1 => 12.706, 2 => 4.303, 10 => 2.228, 30 => 2.042] as $freedom => $quantile) {
            $this->assertEqualsWithDelta(
                0.05,
                StatisticalDistribution::studentTwoSided($quantile, $freedom),
                0.0001
            );
            $this->assertEqualsWithDelta(
                0.05,
                StatisticalDistribution::studentTwoSided(-$quantile, $freedom),
                0.0001
            );
        }
        $this->assertEqualsWithDelta(0.05, StatisticalDistribution::fisherUpper(4.103, 2, 10), 0.0001);
        $this->assertEqualsWithDelta(0.05, StatisticalDistribution::fisherUpper(3.239, 3, 16), 0.0001);
        $this->assertSame(1.0, StatisticalDistribution::fisherUpper(0.0, 2, 10));
        $this->assertSame(0.0, StatisticalDistribution::fisherUpper(INF, 2, 10));
        $this->assertSame(1.0, StatisticalDistribution::studentTwoSided(0.0, 5));
    }
}
