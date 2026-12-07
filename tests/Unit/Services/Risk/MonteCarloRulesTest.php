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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Risk;

use GlpiPlugin\Grcmanager\Services\Risk\MonteCarloRules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\SeededRandom;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1183, dernier lot : simulation de Monte-Carlo (Poisson x PERT ou lognormale). Graines fixes :
 * chaque test redonne exactement les mêmes tirages ; les tolérances couvrent l'écart d'échantillon.
 */
final class MonteCarloRulesTest extends TestCase
{
    private const TODAY = '2026-06-30';

    public function testSameSeedGivesTheSameDrawsAndAnotherSeedOthers(): void
    {
        $model = Rules::estimateModel(['frequency' => 2.0, 'min' => 100.0, 'likely' => 500.0, 'max' => 3000.0]);
        $first = Rules::simulateRisk($model, 500, 42);
        $this->assertSame($first, Rules::simulateRisk($model, 500, 42));
        $this->assertNotSame($first, Rules::simulateRisk($model, 500, 43));
        $this->assertSame(SeededRandom::seedFor(7, 3), SeededRandom::seedFor(7, 3));
        $this->assertNotSame(SeededRandom::seedFor(7, 3), SeededRandom::seedFor(7, 4));
    }

    public function testUniformDrawsStayStrictlyBetweenZeroAndOne(): void
    {
        $random = new SeededRandom(1);
        for ($i = 0; $i < 2000; $i++) {
            $value = $random->uniform();
            $this->assertGreaterThan(0.0, $value);
            $this->assertLessThan(1.0, $value);
        }
    }

    public function testPoissonMeanFollowsTheFrequency(): void
    {
        foreach ([0.5, 3.0, 120.0] as $lambda) {
            $random = new SeededRandom(2026);
            $sum = 0;
            for ($i = 0; $i < 20000; $i++) {
                $sum += $random->poisson($lambda);
            }
            $this->assertEqualsWithDelta($lambda, $sum / 20000, max(0.05, $lambda * 0.02), "lambda $lambda");
        }
        $this->assertSame(0, (new SeededRandom(1))->poisson(0.0));
    }

    public function testPertDrawsStayInTheRangeAndKeepThePertMean(): void
    {
        $model = Rules::estimateModel(['frequency' => 1.0, 'min' => 1000.0, 'likely' => 2000.0, 'max' => 10000.0]);
        $this->assertEqualsWithDelta(19000 / 6, Rules::severityMean($model['severity']), 0.001);
        $random = new SeededRandom(5);
        $method = new \ReflectionMethod(Rules::class, 'drawSeverity');
        $sum = 0.0;
        for ($i = 0; $i < 20000; $i++) {
            $value = $method->invoke(null, $model['severity'], $random);
            $this->assertGreaterThanOrEqual(1000.0, $value);
            $this->assertLessThanOrEqual(10000.0, $value);
            $sum += $value;
        }
        $this->assertEqualsWithDelta(19000 / 6, $sum / 20000, 50.0);
        // Fourchette réduite à un montant : toujours ce montant, sans variance.
        $flat = Rules::estimateModel(['frequency' => 1.0, 'min' => 700.0, 'likely' => 700.0, 'max' => 700.0]);
        $this->assertSame(0.0, Rules::severityVariance($flat['severity']));
        $this->assertSame(700.0, $method->invoke(null, $flat['severity'], $random));
    }

    public function testHistoryModelUsesOnlyRealLossesOfTheLastThreeYears(): void
    {
        $events = [
            ['type' => 'loss', 'date' => '2026-01-10', 'amount' => '1000'],
            ['type' => 'loss', 'date' => '2025-03-01', 'amount' => '4000'],
            ['type' => 'loss', 'date' => '2024-09-15', 'amount' => '0'],
            ['type' => 'near_miss', 'date' => '2026-02-01', 'amount' => '0'],
            ['type' => 'gain', 'date' => '2026-02-02', 'amount' => '9000'],
            ['type' => 'loss', 'date' => '2020-01-01', 'amount' => '50000'],
        ];
        $model = Rules::historyModel($events, self::TODAY);
        $this->assertNotNull($model);
        $this->assertSame(2, $model['losses']);
        $this->assertEqualsWithDelta(2 / 3, $model['frequency'], 1e-9);
        $this->assertSame('lognormal', $model['severity']['type']);
        // La moyenne du modèle retrouve la perte moyenne observée, donc la perte annuelle attendue.
        $this->assertEqualsWithDelta(2500.0, Rules::severityMean($model['severity']), 0.01);
        $this->assertEqualsWithDelta(5000 / 3, Rules::expectedLoss($model), 0.01);

        $single = Rules::historyModel([['type' => 'loss', 'date' => '2026-01-10', 'amount' => '800']], self::TODAY);
        $this->assertNotNull($single);
        $this->assertSame(0.0, $single['severity']['sigma']);
        $this->assertEqualsWithDelta(800.0, Rules::severityMean($single['severity']), 0.01);

        $nearMiss = [['type' => 'near_miss', 'date' => '2026-01-10', 'amount' => '0']];
        $this->assertNull(Rules::historyModel($nearMiss, self::TODAY));
        $this->assertNull(Rules::historyModel([], self::TODAY));
    }

    public function testPercentilesAndExceedanceOnAKnownSample(): void
    {
        $sorted = [0.0, 0.0, 10.0, 20.0, 30.0, 40.0, 50.0, 60.0, 70.0, 100.0];
        $this->assertSame(30.0, Rules::percentile($sorted, 50));
        $this->assertSame(70.0, Rules::percentile($sorted, 90));
        $this->assertSame(100.0, Rules::percentile($sorted, 99));
        $this->assertSame(80.0, Rules::exceedance($sorted, 0.0));
        $this->assertSame(10.0, Rules::exceedance($sorted, 70.0));
        $this->assertSame(0.0, Rules::exceedance($sorted, 100.0));
        $this->assertSame(0.0, Rules::percentile([], 50));
    }

    public function testSummaryCurveDecreasesAsTheAmountGrows(): void
    {
        $model = Rules::estimateModel(['frequency' => 0.8, 'min' => 500.0, 'likely' => 2000.0, 'max' => 20000.0]);
        $summary = Rules::summarize(Rules::simulateRisk($model, 5000, 11));
        $this->assertLessThanOrEqual($summary['p90'], $summary['p50']);
        $this->assertLessThanOrEqual($summary['p95'], $summary['p90']);
        $this->assertLessThanOrEqual($summary['p99'], $summary['p95']);
        // Probabilité d'au moins un événement : 1 - e^-0,8, soit environ 55 %.
        $this->assertEqualsWithDelta(55.07, $summary['loss_probability'], 2.0);
        $this->assertSame([0.0, $summary['loss_probability']], $summary['curve'][0]);
        $previous = $summary['curve'][0];
        foreach (array_slice($summary['curve'], 1) as $point) {
            $this->assertGreaterThan($previous[0], $point[0]);
            $this->assertLessThanOrEqual($previous[1], $point[1]);
            $previous = $point;
        }
        $this->assertEqualsWithDelta(0.8 * 4750, $summary['mean'], 150.0);
    }

    public function testPortfolioAddsTheRisksAndComparesBeforeAndAfterTreatment(): void
    {
        $treated = Rules::estimateModel(['frequency' => 2.0, 'min' => 1000.0, 'likely' => 3000.0, 'max' => 8000.0]);
        $residual = Rules::estimateModel(['frequency' => 0.5, 'min' => 1000.0, 'likely' => 3000.0, 'max' => 8000.0]);
        $history = Rules::historyModel([
            ['type' => 'loss', 'date' => '2026-01-10', 'amount' => 1200],
            ['type' => 'loss', 'date' => '2025-05-10', 'amount' => 6000],
            ['type' => 'loss', 'date' => '2024-11-10', 'amount' => 2500],
        ], self::TODAY);
        $this->assertNotNull($history);
        unset($history['losses']);
        $result = Rules::simulate([
            ['id' => 1, 'source' => Rules::SOURCE_ESTIMATE, 'before' => $treated, 'after' => $residual],
            ['id' => 2, 'source' => Rules::SOURCE_HISTORY, 'before' => $history, 'after' => null],
        ], 10000, Rules::SEED_DEFAULT);

        $this->assertSame(10000, $result['iterations']);
        $this->assertSame(1, $result['portfolio']['treated']);
        $this->assertCount(2, $result['risks']);
        $expectedBefore = Rules::expectedLoss($treated) + Rules::expectedLoss($history);
        $expectedAfter = Rules::expectedLoss($residual) + Rules::expectedLoss($history);
        $this->assertEqualsWithDelta($expectedBefore, $result['portfolio']['before']['mean'], $expectedBefore * 0.05);
        $this->assertEqualsWithDelta($expectedAfter, $result['portfolio']['after']['mean'], $expectedAfter * 0.05);
        $this->assertLessThan($result['portfolio']['before']['p95'], $result['portfolio']['after']['p95']);
        // Risque sans estimation après traitement : mêmes pertes avant et après.
        $this->assertFalse($result['risks'][1]['treated']);
        $this->assertSame($result['risks'][1]['before'], $result['risks'][1]['after']);
        // Même graine, même résultat.
        $this->assertSame($result, Rules::simulate([
            ['id' => 1, 'source' => Rules::SOURCE_ESTIMATE, 'before' => $treated, 'after' => $residual],
            ['id' => 2, 'source' => Rules::SOURCE_HISTORY, 'before' => $history, 'after' => null],
        ], 10000, Rules::SEED_DEFAULT));
    }

    public function testFrequentEventsUseTheNormalApproximationOfTheSum(): void
    {
        $model = Rules::estimateModel(['frequency' => 400.0, 'min' => 10.0, 'likely' => 20.0, 'max' => 60.0]);
        $summary = Rules::summarize(Rules::simulateRisk($model, 3000, 9));
        $this->assertEqualsWithDelta(400 * Rules::expectedLoss(['frequency' => 1.0] + $model), $summary['mean'], 300.0);
        $this->assertSame(100.0, $summary['loss_probability']);
    }

    public function testIterationsAndSeedAreBounded(): void
    {
        $this->assertSame(Rules::ITERATIONS_MIN, Rules::iterations(10, 5));
        $this->assertSame(Rules::ITERATIONS_MAX, Rules::iterations(10000000, 5));
        $this->assertSame(10000, Rules::iterations(10000, 400));
        // Charge de 1 000 par itération : le budget de calcul ramène à 4 000 itérations.
        $this->assertSame(4000, Rules::iterations(10000, 1000));
        $this->assertSame(Rules::ITERATIONS_MIN, Rules::iterations(10000, 100000));
        $model = Rules::estimateModel(['frequency' => 0.5, 'min' => 1.0, 'likely' => 2.0, 'max' => 3.0]);
        $frequent = Rules::estimateModel(['frequency' => 900.0, 'min' => 1.0, 'likely' => 2.0, 'max' => 3.0]);
        // 1,5 + 1,5 pour le premier risque, 1 + 50 (somme approchée au-delà) pour le second.
        $this->assertSame(54, Rules::workPerIteration([
            ['before' => $model, 'after' => $model],
            ['before' => $frequent, 'after' => null],
        ]));
        $this->assertSame(1234, Rules::seed(' 1234 '));
        $this->assertSame(Rules::SEED_DEFAULT, Rules::seed('abc'));
        $this->assertSame(Rules::SEED_DEFAULT, Rules::seed(-1));
        $this->assertSame(0, Rules::seed('0'));
    }
}
