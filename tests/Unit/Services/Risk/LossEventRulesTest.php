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

use GlpiPlugin\Grcmanager\Services\Risk\LossEventRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1183 : cotation suggérée par l'historique des pertes (fréquence sur trois ans, plus grande
 * perte comparée aux critères d'impact économique) et risques sous-estimés.
 */
final class LossEventRulesTest extends TestCase
{
    private const PROBABILITIES = ['rare', 'possible', 'probable', 'certain'];
    private const IMPACTS = ['low', 'medium', 'high', 'critical'];
    private const TODAY = '2099-06-30';

    /** @return array<string, float|null> */
    private static function amountBounds(): array
    {
        return ['low' => 1000.0, 'medium' => 10000.0, 'high' => 100000.0];
    }

    /** @return array<string, float|null> */
    private static function frequencyBounds(): array
    {
        return Rules::defaultFrequencyBounds(self::PROBABILITIES);
    }

    public function testNormalizesTypeAmountAndDate(): void
    {
        self::assertSame('near_miss', Rules::normalizeType('near_miss'));
        self::assertSame('loss', Rules::normalizeType('theft'));
        self::assertSame('loss', Rules::normalizeType(null));
        self::assertSame(1234.57, Rules::normalizeAmount('1 234,567'));
        self::assertSame(0.0, Rules::normalizeAmount('-50'));
        self::assertSame(0.0, Rules::normalizeAmount('abc'));
        self::assertSame(Rules::AMOUNT_MAX, Rules::normalizeAmount('1e20'));
        self::assertSame('2099-02-28', Rules::normalizeDate('2099-02-28 10:00:00'));
        self::assertSame('', Rules::normalizeDate('2099-02-30'));
        self::assertSame('', Rules::normalizeDate(['2099-01-01']));
    }

    public function testWindowCoversTheLastThreeYears(): void
    {
        self::assertSame('2096-06-30', Rules::windowStart(self::TODAY));
        self::assertTrue(Rules::inWindow('2096-06-30', self::TODAY));
        self::assertFalse(Rules::inWindow('2096-06-29', self::TODAY));
        self::assertFalse(Rules::inWindow('2099-07-01', self::TODAY));
    }

    public function testLevelNeedsCompleteIncreasingBounds(): void
    {
        self::assertSame('low', Rules::levelFor(1000.0, self::IMPACTS, self::amountBounds()));
        self::assertSame('medium', Rules::levelFor(1000.01, self::IMPACTS, self::amountBounds()));
        self::assertSame('critical', Rules::levelFor(250000.0, self::IMPACTS, self::amountBounds()));
        self::assertNull(Rules::levelFor(5.0, self::IMPACTS, ['low' => 1000.0, 'medium' => null, 'high' => 5.0]));
        self::assertNull(Rules::levelFor(5.0, self::IMPACTS, ['low' => 1000.0, 'medium' => 500.0, 'high' => 5000.0]));
        self::assertSame(
            ['low' => 1.5, 'medium' => null, 'high' => null],
            Rules::sanitizeBounds(self::IMPACTS, ['low' => '1,5', 'medium' => '-3', 'critical' => 9])
        );
    }

    public function testDefaultFrequencyBoundsFollowTheScale(): void
    {
        self::assertSame(['rare' => 0.34, 'possible' => 1.0, 'probable' => 4.0], self::frequencyBounds());
        self::assertCount(4, Rules::defaultFrequencyBounds(['very_rare', 'rare', 'possible', 'probable', 'certain']));
        self::assertCount(2, Rules::defaultFrequencyBounds(['rare', 'possible', 'probable']));
    }

    public function testSuggestsFromThreeYearsOfHistory(): void
    {
        $events = [
            ['type' => 'loss', 'date' => '2099-01-10', 'amount' => '25000'],
            ['type' => 'loss', 'date' => '2098-03-01', 'amount' => '800'],
            ['type' => 'near_miss', 'date' => '2097-09-15', 'amount' => '999999'],
            ['type' => 'gain', 'date' => '2098-05-05', 'amount' => '3000'],
            // Hors de la fenêtre : ignoré.
            ['type' => 'loss', 'date' => '2090-01-01', 'amount' => '900000'],
        ];
        $summary = Rules::suggest(
            $events,
            self::TODAY,
            self::PROBABILITIES,
            self::IMPACTS,
            self::frequencyBounds(),
            self::amountBounds()
        );

        self::assertSame(2, $summary['losses']);
        self::assertSame(1, $summary['near_misses']);
        self::assertSame(1, $summary['gains']);
        self::assertSame(3, $summary['occurrences']);
        self::assertSame(1.0, $summary['frequency']);
        self::assertSame(25000.0, $summary['max_loss']);
        self::assertSame(25800.0, $summary['total_loss']);
        self::assertSame(3000.0, $summary['total_gain']);
        self::assertSame('possible', $summary['probability']);
        self::assertSame('high', $summary['impact']);
    }

    public function testNoSuggestionWithoutHistoryOrCriteria(): void
    {
        $empty = Rules::suggest([], self::TODAY, self::PROBABILITIES, self::IMPACTS, self::frequencyBounds(), []);
        self::assertNull($empty['probability']);
        self::assertNull($empty['impact']);

        $nearMissOnly = Rules::suggest(
            [['type' => 'near_miss', 'date' => '2099-01-01', 'amount' => 0]],
            self::TODAY,
            self::PROBABILITIES,
            self::IMPACTS,
            self::frequencyBounds(),
            self::amountBounds()
        );
        self::assertSame('rare', $nearMissOnly['probability']);
        self::assertNull($nearMissOnly['impact']);

        $noCriteria = Rules::suggest(
            [['type' => 'loss', 'date' => '2099-01-01', 'amount' => 500]],
            self::TODAY,
            self::PROBABILITIES,
            self::IMPACTS,
            self::frequencyBounds(),
            Rules::sanitizeBounds(self::IMPACTS, [])
        );
        self::assertNull($noCriteria['impact']);
    }

    public function testAnnualLossExpectancyIsFrequencyTimesAverageLoss(): void
    {
        $summary = Rules::history([
            ['type' => 'loss', 'date' => '2099-01-10', 'amount' => '25000'],
            ['type' => 'loss', 'date' => '2098-03-01', 'amount' => '800'],
            ['type' => 'loss', 'date' => '2097-03-01', 'amount' => '200'],
            // Ni les quasi-accidents, ni les gains, ni les pertes hors fenêtre ne comptent.
            ['type' => 'near_miss', 'date' => '2097-09-15', 'amount' => '999999'],
            ['type' => 'gain', 'date' => '2098-05-05', 'amount' => '3000'],
            ['type' => 'loss', 'date' => '2090-01-01', 'amount' => '900000'],
        ], self::TODAY);

        self::assertSame(1.0, $summary['loss_frequency']);
        self::assertSame(8666.67, $summary['average_loss']);
        self::assertSame(8666.67, $summary['ale']);

        $two = Rules::history([
            ['type' => 'loss', 'date' => '2099-01-10', 'amount' => '1000'],
            ['type' => 'loss', 'date' => '2099-02-10', 'amount' => '500'],
        ], self::TODAY);
        self::assertSame(0.67, $two['loss_frequency']);
        self::assertSame(750.0, $two['average_loss']);
        self::assertSame(500.0, $two['ale']);

        // Même calcul que la cotation suggérée (aucun recalcul parallèle).
        $suggested = Rules::suggest(
            [['type' => 'loss', 'date' => '2099-01-10', 'amount' => '1000']],
            self::TODAY,
            self::PROBABILITIES,
            self::IMPACTS,
            self::frequencyBounds(),
            self::amountBounds()
        );
        self::assertSame(333.33, $suggested['ale']);
    }

    public function testNoAnnualLossExpectancyWithoutActualLoss(): void
    {
        self::assertNull(Rules::history([], self::TODAY)['ale']);
        $nearMiss = Rules::history([
            ['type' => 'near_miss', 'date' => '2099-01-01', 'amount' => 0],
            ['type' => 'gain', 'date' => '2099-01-01', 'amount' => 5000],
            ['type' => 'loss', 'date' => '2001-01-01', 'amount' => 5000],
        ], self::TODAY);
        self::assertNull($nearMiss['ale']);
        self::assertSame(0.0, $nearMiss['average_loss']);
    }

    public function testFlagsUnderestimatedAxesOnly(): void
    {
        self::assertSame(
            ['probability', 'impact'],
            Rules::underestimatedAxes('probable', 'high', 'rare', 'low', self::PROBABILITIES, self::IMPACTS)
        );
        self::assertSame(
            ['impact'],
            Rules::underestimatedAxes('rare', 'critical', 'possible', 'high', self::PROBABILITIES, self::IMPACTS)
        );
        // Égal ou surestimé : rien ; axe non évalué ou sans suggestion : pas comparé.
        self::assertSame(
            [],
            Rules::underestimatedAxes('possible', null, 'possible', 'low', self::PROBABILITIES, self::IMPACTS)
        );
        self::assertSame(
            [],
            Rules::underestimatedAxes('certain', 'critical', '', '', self::PROBABILITIES, self::IMPACTS)
        );
        self::assertSame('medium', Rules::currentValue('medium', 'high'));
        self::assertSame('high', Rules::currentValue('', 'high'));
    }
}
