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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Quality;

use GlpiPlugin\Grcmanager\Services\Quality\CustomerFeedbackRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1507 (lot 6) : règles des retours clients (ISO 9001, 9.1.2) : listes fermées, note sur 5,
 * période des indicateurs, statut et ce qu'il exige, dates et nombres, indicateurs, styles.
 */
final class CustomerFeedbackRulesTest extends TestCase
{
    private const TODAY = '2026-03-10';

    public function testClosedListsAreNormalised(): void
    {
        $this->assertSame(Rules::TYPE_COMPLAINT, Rules::type(null));
        $this->assertSame(Rules::TYPE_COMPLAINT, Rules::type('rumour'));
        $this->assertSame(Rules::TYPE_SURVEY, Rules::type('survey'));
        $this->assertSame(Rules::STATUS_NEW, Rules::status('bogus'));
        $this->assertSame(Rules::STATUS_CLOSED, Rules::status('closed'));
        $this->assertSame(Rules::ORIGIN_MANUAL, Rules::origin('import'));
        $this->assertSame(Rules::ORIGIN_TICKETS, Rules::origin('tickets'));
        $this->assertSame('2026-03-01', Rules::date('2026-03-01 08:00:00'));
        $this->assertNull(Rules::date('2026-02-30'));
        $this->assertSame(0, Rules::count('-4'));
        $this->assertSame(12, Rules::count('12'));
        $this->assertSame(0, Rules::count('douze'));
    }

    public function testScoreIsOutOfFive(): void
    {
        $this->assertNull(Rules::score('', $valid));
        $this->assertTrue($valid);
        $this->assertNull(Rules::score(null, $valid));
        $this->assertTrue($valid);
        $this->assertSame(4.25, Rules::score('4,25', $valid));
        $this->assertTrue($valid);
        $this->assertSame(3.33, Rules::score(3.333, $valid));
        $this->assertSame(0.0, Rules::score('0', $valid));
        $this->assertTrue($valid);
        $this->assertNull(Rules::score('5.5', $valid));
        $this->assertFalse($valid);
        $this->assertNull(Rules::score('-1', $valid));
        $this->assertFalse($valid);
        $this->assertNull(Rules::score('good', $valid));
        $this->assertFalse($valid);
    }

    public function testPeriods(): void
    {
        $this->assertSame(12, Rules::months(null));
        $this->assertSame(12, Rules::months('7'));
        $this->assertSame(3, Rules::months('3'));
        $this->assertSame(24, Rules::months(24));
        $this->assertSame('2025-03-11', Rules::periodStart(self::TODAY, 12));
        $this->assertSame('2025-12-11', Rules::periodStart(self::TODAY, 3));
        $this->assertSame('2025-03-11', Rules::periodStart(self::TODAY, 5), 'Période inconnue : 12 mois.');
    }

    public function testStatusRequirements(): void
    {
        $this->assertTrue(Rules::canTransition(Rules::STATUS_NEW, Rules::STATUS_CLOSED));
        $this->assertTrue(Rules::canTransition(Rules::STATUS_ANALYSED, Rules::STATUS_NEW));
        $this->assertTrue(Rules::canTransition(Rules::STATUS_CLOSED, Rules::STATUS_ANALYSED));
        $this->assertFalse(Rules::canTransition(Rules::STATUS_CLOSED, Rules::STATUS_NEW));

        $this->assertSame([], Rules::missing(Rules::STATUS_NEW, []));
        $this->assertSame([Rules::MISSING_ANALYSIS], Rules::missing(Rules::STATUS_ANALYSED, ['analysis' => '  ']));
        $this->assertSame([], Rules::missing(Rules::STATUS_ANALYSED, ['analysis' => 'Cause trouvee']));
        $this->assertSame(
            [Rules::MISSING_ANALYSIS, Rules::MISSING_RESPONSE_DATE],
            Rules::missing(Rules::STATUS_CLOSED, ['feedback_type' => Rules::TYPE_COMPLAINT])
        );
        $this->assertSame([], Rules::missing(Rules::STATUS_CLOSED, [
            'feedback_type' => Rules::TYPE_COMPLAINT, 'analysis' => 'Livraison revue', 'response_date' => '2026-03-01',
        ]));
        $this->assertSame([], Rules::missing(Rules::STATUS_CLOSED, [
            'feedback_type' => Rules::TYPE_SURVEY, 'analysis' => 'Resultats stables',
        ]), 'Une enquête close ne demande pas de réponse au client.');
    }

    public function testDatesAndCounts(): void
    {
        $this->assertSame('', Rules::error([], self::TODAY));
        $this->assertSame('feedback_future', Rules::error(['feedback_date' => '2026-03-11'], self::TODAY));
        $this->assertSame('response_future', Rules::error(['response_date' => '2026-04-01'], self::TODAY));
        $this->assertSame('period_after_feedback', Rules::error([
            'feedback_date' => '2026-01-31', 'period_start' => '2026-02-01',
        ], self::TODAY));
        $this->assertSame('response_before_feedback', Rules::error([
            'feedback_date' => '2026-02-10', 'response_date' => '2026-02-09',
        ], self::TODAY));
        $this->assertSame('respondents_above_sent', Rules::error([
            'surveys_sent' => 10, 'respondents' => 11,
        ], self::TODAY));
        $this->assertSame('', Rules::error(['surveys_sent' => 0, 'respondents' => 11], self::TODAY));
        $this->assertSame('', Rules::error([
            'feedback_date' => '2026-02-10', 'period_start' => '2026-01-01', 'response_date' => '2026-02-10',
            'surveys_sent' => 10, 'respondents' => 10,
        ], self::TODAY));
    }

    public function testIndicators(): void
    {
        $this->assertNull(Rules::rate(3, 0));
        $this->assertSame(25, Rules::rate(1, 4));
        $this->assertSame(100, Rules::rate(9, 4));
        $this->assertNull(Rules::weightedAverage([]));
        $this->assertNull(Rules::weightedAverage([['score' => null, 'respondents' => 50]]));
        $this->assertSame(4.5, Rules::weightedAverage([['score' => 4.5, 'respondents' => 0]]));
        // 30 répondants à 4, 10 à 2 : 3,5 et non 3 (moyenne simple).
        $this->assertSame(3.5, Rules::weightedAverage([
            ['score' => 4.0, 'respondents' => 30],
            ['score' => 2.0, 'respondents' => 10],
            ['score' => null, 'respondents' => 99],
        ]));
    }

    public function testStyles(): void
    {
        $this->assertSame('secondary', Rules::scoreStyle(null)['color']);
        $this->assertSame('green', Rules::scoreStyle(4.0)['color']);
        $this->assertSame('orange', Rules::scoreStyle(3.2)['color']);
        $this->assertSame('red', Rules::scoreStyle(2.99)['color']);
        foreach (Rules::TYPES as $type) {
            $this->assertStringStartsWith('ti-', Rules::typeStyle($type)['icon']);
        }
        foreach (Rules::STATUSES as $status) {
            $this->assertStringStartsWith('ti-', Rules::statusStyle($status)['icon']);
        }
        $this->assertSame('red', Rules::typeStyle(Rules::TYPE_COMPLAINT)['color']);
        $this->assertSame('orange', Rules::statusStyle(Rules::STATUS_NEW)['color']);
    }
}
