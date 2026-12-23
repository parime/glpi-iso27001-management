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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Hse;

use GlpiPlugin\Grcmanager\Services\Hse\OccupationalRiskRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1508 (lot 1) : règles du registre des risques professionnels (ISO 45001, 6.1.2) : listes
 * fermées, cotations et niveaux, cotation résiduelle, statut et ce qu'il exige, mise à jour annuelle,
 * actions en retard, types de mesures, styles.
 */
final class OccupationalRiskRulesTest extends TestCase
{
    private const TODAY = '2026-03-10';

    public function testClosedListsAreNormalised(): void
    {
        $this->assertSame(Rules::CATEGORY_OTHER, Rules::category('meteor'));
        $this->assertSame(Rules::CATEGORY_FALLS, Rules::category('falls'));
        $this->assertSame('', Rules::measure('magic'));
        $this->assertSame(Rules::MEASURE_COLLECTIVE, Rules::measure('collective'));
        $this->assertSame(Rules::STATUS_IDENTIFIED, Rules::status(null));
        $this->assertSame(Rules::STATUS_CONTROLLED, Rules::status('controlled'));
        $this->assertSame(Rules::LEVEL_LOW, Rules::level('extreme'));
        $this->assertSame(Rules::LEVEL_HIGH, Rules::level('high'));
        $this->assertSame('2026-03-01', Rules::date('2026-03-01 10:00:00'));
        $this->assertNull(Rules::date('2026-02-31'));
        $this->assertSame(0, Rules::count('-2'));
        $this->assertSame(7, Rules::count('7'));
    }

    public function testRatingsScoresAndLevels(): void
    {
        $this->assertSame(1, Rules::rating(null));
        $this->assertSame(1, Rules::rating('0'));
        $this->assertSame(4, Rules::rating('9'));
        $this->assertSame(3, Rules::rating('3'));
        $this->assertSame(0, Rules::rating('', true));
        $this->assertSame(0, Rules::rating(-1, true));
        $this->assertSame(2, Rules::rating(2, true));

        $this->assertSame(0, Rules::score(0, 3));
        $this->assertSame(12, Rules::score(3, 4));
        $this->assertSame(Rules::LEVEL_LOW, Rules::levelOf(3));
        $this->assertSame(Rules::LEVEL_MEDIUM, Rules::levelOf(4));
        $this->assertSame(Rules::LEVEL_MEDIUM, Rules::levelOf(8));
        $this->assertSame(Rules::LEVEL_HIGH, Rules::levelOf(9));
        $this->assertSame(Rules::LEVEL_HIGH, Rules::levelOf(16));

        // Sans cotation résiduelle, le niveau suit la cotation initiale ; avec, la résiduelle.
        $this->assertSame(
            ['initial_score' => 12, 'residual_score' => 0, 'current_level' => Rules::LEVEL_HIGH],
            Rules::computed(['severity' => 4, 'probability' => 3])
        );
        $this->assertSame(
            ['initial_score' => 12, 'residual_score' => 2, 'current_level' => Rules::LEVEL_LOW],
            Rules::computed([
                'severity' => 4, 'probability' => 3, 'residual_severity' => 2, 'residual_probability' => 1,
            ])
        );
    }

    public function testErrorsOnResidualRatingAndReviewDate(): void
    {
        $base = ['severity' => 3, 'probability' => 3];
        $this->assertSame('', Rules::error($base, self::TODAY));
        $this->assertSame('residual_incomplete', Rules::error($base + ['residual_severity' => 2], self::TODAY));
        $this->assertSame(
            'residual_above_initial',
            Rules::error(
                ['severity' => 1, 'probability' => 2, 'residual_severity' => 2, 'residual_probability' => 2],
                self::TODAY
            )
        );
        $same = $base + ['residual_severity' => 3, 'residual_probability' => 3];
        $this->assertSame('', Rules::error($same, self::TODAY));
        $this->assertSame('review_future', Rules::error($base + ['last_review_date' => '2026-03-11'], self::TODAY));
        $this->assertSame('', Rules::error($base + ['last_review_date' => self::TODAY], self::TODAY));
    }

    public function testStatusRequirements(): void
    {
        $this->assertSame([], Rules::missing(Rules::STATUS_IDENTIFIED, []));
        $this->assertSame(
            [Rules::MISSING_ACTIONS, Rules::MISSING_DUE_DATE],
            Rules::missing(Rules::STATUS_ACTIONS, ['planned_actions' => '  '])
        );
        $this->assertSame([], Rules::missing(Rules::STATUS_ACTIONS, [
            'planned_actions' => 'Garde-corps', 'action_due_date' => '2026-06-30',
        ]));
        $this->assertSame(
            [Rules::MISSING_MEASURES, Rules::MISSING_RESIDUAL],
            Rules::missing(Rules::STATUS_CONTROLLED, ['severity' => 2, 'probability' => 2])
        );
        $this->assertSame([], Rules::missing(Rules::STATUS_CONTROLLED, [
            'severity' => 2, 'probability' => 2, 'existing_measures' => 'Chariot',
            'residual_severity' => 1, 'residual_probability' => 1,
        ]));
    }

    public function testAnnualReviewAndOverdueActions(): void
    {
        $this->assertNull(Rules::nextReview(null));
        $this->assertSame('2027-03-01', Rules::nextReview('2026-03-01'));
        $this->assertSame(Rules::REVIEW_NEVER, Rules::reviewState(null, self::TODAY));
        $this->assertSame(Rules::REVIEW_NEVER, Rules::reviewState('bogus', self::TODAY));
        $this->assertSame(Rules::REVIEW_OK, Rules::reviewState('2025-03-10', self::TODAY));
        $this->assertSame(Rules::REVIEW_OVERDUE, Rules::reviewState('2025-03-09', self::TODAY));
        $this->assertSame('2025-03-10', Rules::reviewLimit(self::TODAY));

        $this->assertTrue(Rules::actionOverdue(Rules::STATUS_ACTIONS, '2026-03-09', self::TODAY));
        $this->assertFalse(Rules::actionOverdue(Rules::STATUS_ACTIONS, self::TODAY, self::TODAY));
        $this->assertFalse(Rules::actionOverdue(Rules::STATUS_CONTROLLED, '2026-01-01', self::TODAY));
        $this->assertFalse(Rules::actionOverdue(Rules::STATUS_IDENTIFIED, null, self::TODAY));
    }

    public function testMeasuresFollowThePrinciplesOfPrevention(): void
    {
        $this->assertSame(0, Rules::measureRank(Rules::MEASURE_AVOID));
        $this->assertSame(5, Rules::measureRank(Rules::MEASURE_INDIVIDUAL));
        $this->assertNull(Rules::measureRank(''));
        $this->assertLessThan(
            Rules::measureRank(Rules::MEASURE_INDIVIDUAL),
            Rules::measureRank(Rules::MEASURE_COLLECTIVE)
        );
        $this->assertTrue(Rules::individualOnlyOnHighRisk(Rules::MEASURE_INDIVIDUAL, Rules::LEVEL_HIGH));
        $this->assertFalse(Rules::individualOnlyOnHighRisk(Rules::MEASURE_INDIVIDUAL, Rules::LEVEL_MEDIUM));
        $this->assertFalse(Rules::individualOnlyOnHighRisk(Rules::MEASURE_COLLECTIVE, Rules::LEVEL_HIGH));
    }

    public function testStyles(): void
    {
        $this->assertSame('red', Rules::levelStyle(Rules::LEVEL_HIGH)['color']);
        $this->assertSame('orange', Rules::levelStyle(Rules::LEVEL_MEDIUM)['color']);
        $this->assertSame('green', Rules::levelStyle('bogus')['color']);
        $this->assertSame('orange', Rules::statusStyle(Rules::STATUS_IDENTIFIED)['color']);
        $this->assertSame('blue', Rules::statusStyle(Rules::STATUS_ACTIONS)['color']);
        $this->assertSame('green', Rules::statusStyle(Rules::STATUS_CONTROLLED)['color']);
    }
}
