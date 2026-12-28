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

use GlpiPlugin\Grcmanager\Services\Energy\EnergyBaselineModel as Model;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyBaselineReport as Report;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyMonthlyReadings as Monthly;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyVariableCsv as Csv;
use GlpiPlugin\Grcmanager\Services\Energy\LinearRegression;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1902 : mois retenus d'après les relevés, choix et défauts des modèles, comparaison des mois
 * suivants à la référence figée, raisons de la revoir, lecture du CSV. Données fictives.
 *
 * @phpstan-import-type Observation from Model
 * @phpstan-import-type Frozen from Report
 */
final class EnergyBaselineTest extends TestCase
{
    private const HDD = 11;
    private const PRODUCTION = 12;
    private const NAMES = [
        self::HDD        => ['name' => 'Degres-jours', 'unit' => 'DJU'],
        self::PRODUCTION => ['name' => 'Production', 'unit' => 'pieces'],
    ];
    /** Degrés-jours fictifs de janvier à décembre. */
    private const DEGREES = [400.0, 350.0, 300.0, 180.0, 90.0, 20.0, 0.0, 5.0, 60.0, 170.0, 290.0, 380.0];
    /** Écarts fictifs, pour que la droite ne soit pas parfaite. */
    private const NOISE = [12.0, -9.0, 7.0, -14.0, 5.0, 10.0, -8.0, 3.0, -6.0, 11.0, -13.0, 2.0];
    private const PIECES = [55.0, 95.0, 60.0, 65.0, 80.0, 61.0, 90.0, 70.0, 52.0, 88.0, 50.0, 85.0];

    /** @return list<Observation> douze mois de 2025, consommation = 1000 + 5 x degrés-jours + écart */
    private static function year(): array
    {
        $observations = [];
        foreach (self::DEGREES as $i => $degrees) {
            $observations[] = self::month(
                sprintf('2025-%02d', $i + 1),
                1000.0 + 5.0 * $degrees + self::NOISE[$i],
                $degrees,
                self::PIECES[$i]
            );
        }

        return $observations;
    }

    /** @return Observation */
    private static function month(string $month, ?float $kwh, ?float $degrees, ?float $pieces = 70.0): array
    {
        return [
            'month'  => $month,
            'state'  => $kwh === null ? Monthly::STATE_NONE : Monthly::STATE_OK,
            'kwh'    => $kwh,
            'values' => [self::HDD => $degrees, self::PRODUCTION => $pieces],
        ];
    }

    /** @return Frozen */
    private static function frozen(): array
    {
        $frozen = Report::freeze(
            Model::model(self::year(), [self::HDD], 0.5),
            self::NAMES,
            self::year(),
            ['electricity|0||0'],
            7,
            0.5
        );
        self::assertNotNull($frozen);

        return $frozen;
    }

    /** @return array{series: string, start: string, end: string, kwh: float} */
    private static function reading(string $start, string $end, float $kwh, string $series = 'a'): array
    {
        return ['series' => $series, 'start' => $start, 'end' => $end, 'kwh' => $kwh];
    }

    public function testOnlySureMonthsHaveAConsumption(): void
    {
        $readings = [
            self::reading('2025-01-01', '2025-01-15', 100.0),
            self::reading('2025-01-16', '2025-01-31', 120.0),
            self::reading('2025-02-01', '2025-02-27', 90.0),
            self::reading('2025-03-01', '2025-03-31', 80.0),
            self::reading('2025-03-31', '2025-03-31', 5.0),
            self::reading('2025-04-10', '2025-05-09', 70.0),
            self::reading('2025-07-01', '2025-07-31', 60.0),
            self::reading('2025-07-01', '2025-07-31', 40.0, 'b'),
        ];
        $months = Monthly::wholeMonths('2025-01-01', '2025-07-31', 60);
        $this->assertSame(['2025-01', '2025-02', '2025-03', '2025-04', '2025-05', '2025-06', '2025-07'], $months);
        $this->assertSame(['a', 'b'], Monthly::seriesIn($readings, $months));
        $this->assertSame(['a'], Monthly::seriesIn($readings, ['2025-01', '2025-05']));

        $result = Monthly::months($readings, $months, ['a']);
        $this->assertSame([
            Monthly::STATE_OK, Monthly::STATE_PARTIAL, Monthly::STATE_OVERLAP, Monthly::STATE_SPANNING,
            Monthly::STATE_SPANNING, Monthly::STATE_NONE, Monthly::STATE_OK,
        ], array_column($result, 'state'));
        $this->assertSame([220.0, null, null, null, null, null, 100.0], array_column($result, 'kwh'));
        // Un compteur attendu sans relevé : le total du mois serait trop bas, il n'est pas donné.
        $twoMeters = Monthly::months($readings, ['2025-01'], ['a', 'b']);
        $this->assertSame(Monthly::STATE_PARTIAL, $twoMeters['2025-01']['state']);
    }

    public function testWholeMonths(): void
    {
        $this->assertSame(['2024-02'], Monthly::wholeMonths('2024-01-02', '2024-03-30', 60));
        $this->assertSame([], Monthly::wholeMonths('2025-01-02', '2025-02-27', 60));
        $this->assertSame(['2024-12', '2025-01'], Monthly::wholeMonths('2024-12-01', '2025-12-31', 2));
    }

    public function testBestModelComesFirst(): void
    {
        $models = Model::candidates(self::year(), [self::HDD, self::PRODUCTION], 0.5);
        $this->assertCount(3, $models);
        $this->assertSame([self::HDD], $models[0]['variables']);
        $this->assertSame(Model::STATUS_VALID, $models[0]['status']);
        $this->assertSame([], $models[0]['reasons']);
        $this->assertNotNull($models[0]['fit']);
        $this->assertEqualsWithDelta(5.0, $models[0]['fit']['coefficients'][0]['value'], 0.1);
        $this->assertSame(['min' => 0.0, 'max' => 400.0], $models[0]['ranges'][self::HDD]);
        // La production n'explique rien ici : modèle fragile, avec ses raisons.
        $production = Model::model(self::year(), [self::PRODUCTION], 0.5);
        $this->assertSame(Model::STATUS_FRAGILE, $production['status']);
        $codes = array_column($production['reasons'], 'code');
        $this->assertSame([
            Model::REASON_LOW_R2, Model::REASON_MODEL_P, Model::REASON_NO_STRONG_VARIABLE, Model::REASON_VARIABLE_P,
        ], $codes);
    }

    public function testFewMonthsGapsAndLinkedVariables(): void
    {
        $few = Model::model(array_slice(self::year(), 0, 5), [self::HDD], 0.5);
        $this->assertSame(Model::STATUS_IMPOSSIBLE, $few['status']);
        $this->assertNull($few['fit']);
        $this->assertSame(LinearRegression::ERROR_TOO_FEW, $few['reasons'][0]['code']);

        $eight = Model::model(array_slice(self::year(), 0, 8), [self::HDD], 0.5);
        $this->assertSame(Model::STATUS_FRAGILE, $eight['status']);
        $this->assertSame([Model::REASON_FEW_MONTHS], array_column($eight['reasons'], 'code'));

        // Relevé manquant et valeur manquante : mois écartés, jamais remplacés par zéro.
        $gaps = self::year();
        $gaps[1] = self::month('2025-02', null, 350.0);
        $gaps[2] = self::month('2025-03', 2500.0, null);
        $model = Model::model($gaps, [self::HDD], 0.5);
        $this->assertSame(2, $model['excluded']);
        $this->assertCount(10, $model['months']);
        $this->assertContains(Model::REASON_EXCLUDED, array_column($model['reasons'], 'code'));

        $constant = [];
        $linked = [];
        $close = [];
        foreach (self::year() as $i => $observation) {
            $degrees = (float) $observation['values'][self::HDD];
            $constant[] = self::month($observation['month'], $observation['kwh'], $degrees, 42.0);
            $linked[] = self::month($observation['month'], $observation['kwh'], $degrees, 3.0 * $degrees + 10.0);
            $almost = $degrees + self::PIECES[$i] / 10;
            $close[] = self::month($observation['month'], $observation['kwh'], $degrees, $almost);
        }
        $cases = [
            [$constant, LinearRegression::ERROR_CONSTANT_VARIABLE],
            [$linked, LinearRegression::ERROR_LINKED],
        ];
        foreach ($cases as [$rows, $code]) {
            $model = Model::model($rows, [self::HDD, self::PRODUCTION], 0.5);
            $this->assertSame(Model::STATUS_IMPOSSIBLE, $model['status']);
            $this->assertSame([['code' => $code, 'variable' => self::PRODUCTION]], $model['reasons']);
        }
        $this->assertContains(
            Model::REASON_VIF,
            array_column(Model::model($close, [self::HDD, self::PRODUCTION], 0.5)['reasons'], 'code')
        );
    }

    public function testThreshold(): void
    {
        $this->assertSame(0.75, Model::minR2('0,75'));
        $this->assertSame(0.0, Model::minR2(0));
        foreach ([null, '', 'abc', 1.5, -0.1] as $value) {
            $this->assertSame(Model::DEFAULT_MIN_R2, Model::minR2($value));
        }
        $this->assertSame(6, Model::minimumMonths(1));
        $this->assertSame(7, Model::minimumMonths(3));
        $strict = Model::model(self::year(), [self::HDD], 0.99);
        $this->assertSame(Model::STATUS_VALID, $strict['status']);
    }

    public function testFollowingMonthsAreComparedOnlyInsideTheObservedRange(): void
    {
        $frozen = self::frozen();
        $lines = Report::report($frozen, [
            self::month('2026-01', 2300.0, 300.0),
            self::month('2026-02', 9999.0, 500.0),
            self::month('2026-03', 2000.0, null),
            self::month('2026-04', null, 100.0),
        ]);
        $this->assertSame([
            Report::STATE_COUNTED, Report::STATE_OUT_OF_RANGE, Report::STATE_NO_VARIABLE, Report::STATE_NO_CONSUMPTION,
        ], array_column($lines, 'state'));
        $this->assertEqualsWithDelta(2500.0, (float) $lines[0]['expected'], 15.0);
        $this->assertEqualsWithDelta(200.0, (float) $lines[0]['saving'], 15.0);
        $this->assertNull($lines[1]['expected']);
        $this->assertSame([self::HDD], $lines[1]['variables']);
        $this->assertNull($lines[3]['saving']);

        $years = Report::years($lines);
        $this->assertSame([2026], array_keys($years));
        $this->assertSame(1, $years[2026]['months']);
        $this->assertSame(3, $years[2026]['skipped']);
        $this->assertSame(2300.0, $years[2026]['kwh']);
        $this->assertEqualsWithDelta(8.0, (float) $years[2026]['percent'], 0.6);
        $this->assertSame([], Report::years([]));
    }

    public function testFrozenBaselineSurvivesJsonAndDetectsChanges(): void
    {
        $frozen = self::frozen();
        $copy = json_decode(json_encode($frozen, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), true);
        $this->assertSame($frozen, $copy);
        $this->assertCount(12, $frozen['data']);
        $this->assertFalse(Report::dataChanged($frozen, self::year()));
        $changed = self::year();
        $changed[3]['kwh'] = 1.0;
        $this->assertTrue(Report::dataChanged($frozen, $changed));
        $this->assertTrue(Report::dataChanged($frozen, array_slice(self::year(), 1)));

        $impossible = Model::model([], [self::HDD], 0.5);
        $this->assertNull(Report::freeze($impossible, self::NAMES, [], [], 7, 0.5));
    }

    public function testReasonsToReview(): void
    {
        $frozen = self::frozen();
        $facts = [
            'period_changed' => false, 'use_changed' => false, 'data_changed' => false,
            'series' => ['electricity|0||0'], 'major_change' => false,
        ];
        $this->assertSame([], Report::reviewReasons($frozen, [], $facts));
        $hot = array_map(
            static fn (int $i): array => self::month(sprintf('2026-%02d', $i), 5000.0, 900.0),
            [1, 2, 3]
        );
        $lines = Report::report($frozen, $hot);
        $this->assertSame([], Report::reviewReasons($frozen, array_slice($lines, 0, 2), $facts));
        $this->assertSame([Report::REVIEW_RANGE], Report::reviewReasons($frozen, $lines, $facts));
        $this->assertSame([
            Report::REVIEW_CHANGE, Report::REVIEW_PERIOD, Report::REVIEW_USE, Report::REVIEW_DATA,
            Report::REVIEW_METERS,
        ], Report::reviewReasons($frozen, [], [
            'period_changed' => true, 'use_changed' => true, 'data_changed' => true,
            'series' => ['electricity|0||0', 'natural_gas|0||0'], 'major_change' => true,
        ]));
    }

    public function testCsvOfMonthlyValues(): void
    {
        $names = [self::HDD => 'Degrés-jours', self::PRODUCTION => 'Production'];
        $parsed = Csv::parse(implode("\n", [
            'Mois;degres jours;PRODUCTION;inconnue',
            '2026-01;"320,5";1000;x',
            '02/2026;;900;',
            '15/03/2026;0;;',
            '2026-13;1;1;',
            '2027-01;1;1;',
            '2026-02;abc;1;',
            '2026-02;;;9',
        ]), $names, '2026-03-31');
        $this->assertSame([
            ['line' => 2, 'month' => '2026-01', 'values' => [self::HDD => 320.5, self::PRODUCTION => 1000.0]],
            ['line' => 3, 'month' => '2026-02', 'values' => [self::PRODUCTION => 900.0]],
            ['line' => 4, 'month' => '2026-03', 'values' => [self::HDD => 0.0]],
        ], $parsed['rows']);
        $this->assertSame([
            ['line' => 5, 'message' => Csv::ERROR_MONTH],
            ['line' => 6, 'message' => Csv::ERROR_FUTURE],
            ['line' => 7, 'message' => Csv::ERROR_NUMBER],
            ['line' => 8, 'message' => Csv::ERROR_NO_VALUE],
        ], $parsed['errors']);
        $this->assertSame('missing_columns', Csv::parse("a;b\n1;2", $names, '2026-03-31')['errors'][0]['message']);
        $this->assertSame('', Csv::columnKey('Mois'));
        $this->assertSame('', Csv::columnKey(' - '));
        $this->assertNull(Csv::value('1e30'));
    }
}
