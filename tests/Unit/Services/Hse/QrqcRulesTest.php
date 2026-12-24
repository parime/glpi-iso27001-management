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

use GlpiPlugin\Grcmanager\Services\Hse\QrqcRules as Rules;
use GlpiPlugin\Grcmanager\Services\Hse\WorkIncidentRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1832 : règles du tableau QRQC d'équipe : semaines ISO, croix de sécurité, état des jours,
 * jours sans accident, objectifs de la semaine, performance et histogramme, étapes et retard des actions.
 */
final class QrqcRulesTest extends TestCase
{
    private const TODAY = '2026-12-24';

    public function testWeeksAreIsoWeeksAndFallBackToTheCurrentOne(): void
    {
        $this->assertSame('2026-W52', Rules::week(null, self::TODAY));
        $this->assertSame('2026-W52', Rules::week('nonsense', self::TODAY));
        $this->assertSame('2026-W52', Rules::week('2026-W60', self::TODAY), 'A week that does not exist');
        $this->assertSame('2026-W10', Rules::week('2026-W10', self::TODAY));
        $this->assertSame('2020-W53', Rules::week('2020-W53', self::TODAY));
        $this->assertSame('2026-W53', Rules::week('2027-01-01', '2027-01-01'), 'Friday 1 January 2027 is in 2026-W53');
        $this->assertSame('2026-12-21', Rules::monday('2026-W52'));
        $this->assertSame(
            ['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24', '2026-12-25'],
            Rules::days('2026-W52', Rules::WORKING_DAYS)
        );
        $this->assertCount(7, Rules::days('2026-W52'));
        $this->assertSame('2026-W51', Rules::shift('2026-W52', -1));
        $this->assertSame('2026-W53', Rules::shift('2026-W52', 1));
        $this->assertSame('2027-W01', Rules::shift('2026-W53', 1));
        $this->assertSame('2026-12', Rules::month('2026-W52'));
        $this->assertSame('2026-12', Rules::month('2026-W53'), 'Its Thursday is 31 December');
    }

    public function testMonthOfThursday(): void
    {
        // Semaine du lundi 28 décembre 2026 : jeudi 31 décembre.
        $this->assertSame('2026-12', Rules::month(Rules::week('2026-12-28', '2026-12-28')));
        // Semaine du lundi 30 novembre 2026 : jeudi 3 décembre.
        $this->assertSame('2026-12', Rules::month('2026-W49'));
        $this->assertCount(31, Rules::monthDays('2026-12'));
        $this->assertCount(28, Rules::monthDays('2026-02'));
        $this->assertSame('2026-02-01', Rules::monthDays('2026-02')[0]);
    }

    public function testCrossHasOneCellPerDayWithoutOverlap(): void
    {
        $cells = [];
        for ($day = 1; $day <= 31; $day++) {
            $cell = Rules::crossCell($day);
            $this->assertGreaterThanOrEqual(1, $cell['row']);
            $this->assertLessThanOrEqual(7, $cell['row']);
            $this->assertGreaterThanOrEqual(1, $cell['col']);
            $this->assertLessThanOrEqual(7, $cell['col']);
            $cells[] = $cell['row'] . '-' . $cell['col'];
        }
        $this->assertCount(31, array_unique($cells));
        $this->assertSame(['row' => 1, 'col' => 3], Rules::crossCell(1));
        $this->assertSame(['row' => 3, 'col' => 1], Rules::crossCell(7));
        $this->assertSame(['row' => 7, 'col' => 4], Rules::crossCell(31));
    }

    public function testDayStates(): void
    {
        $nearMiss = WorkIncidentRules::TYPE_NEAR_MISS;
        $this->assertSame(
            Rules::STATE_ACCIDENT,
            Rules::dayState('2026-12-02', self::TODAY, [$nearMiss, WorkIncidentRules::TYPE_LOST_TIME], true)
        );
        $this->assertSame(Rules::STATE_ALERT, Rules::dayState('2026-12-02', self::TODAY, [$nearMiss], true));
        $this->assertSame(Rules::STATE_SAFE, Rules::dayState('2026-12-02', self::TODAY, [], true));
        $this->assertSame(Rules::STATE_TO_VALIDATE, Rules::dayState('2026-12-02', self::TODAY, [], false));
        $this->assertSame(Rules::STATE_TO_VALIDATE, Rules::dayState(self::TODAY, self::TODAY, [], false));
        $this->assertSame(Rules::STATE_FUTURE, Rules::dayState('2026-12-28', self::TODAY, [], true));
        foreach ([Rules::STATE_ACCIDENT, Rules::STATE_ALERT, Rules::STATE_SAFE, Rules::STATE_TO_VALIDATE] as $state) {
            $this->assertNotSame('', Rules::stateStyle($state)['icon']);
        }
    }

    public function testDaysWithoutAccident(): void
    {
        $this->assertNull(Rules::daysWithoutAccident(null, self::TODAY));
        $this->assertSame(0, Rules::daysWithoutAccident(self::TODAY, self::TODAY));
        $this->assertSame(24, Rules::daysWithoutAccident('2026-11-30', self::TODAY));
        $this->assertSame(0, Rules::daysWithoutAccident('2027-01-10', self::TODAY), 'Never negative');
        $this->assertNull(Rules::daysWithoutAccident('bad', self::TODAY));
    }

    public function testGoalsAndDirection(): void
    {
        $this->assertSame(Rules::GOAL_TODO, Rules::goalStatus('x'));
        $this->assertSame(Rules::GOAL_DONE, Rules::goalStatus('done'));
        $this->assertSame('green', Rules::goalStyle(Rules::GOAL_DONE)['color']);
        $this->assertSame(Rules::DIRECTION_ABOVE, Rules::direction('sideways'));
        $this->assertSame(Rules::DIRECTION_BELOW, Rules::direction('below'));
        $this->assertSame(3, Rules::MAX_GOALS);
    }

    public function testPerformanceAgainstTarget(): void
    {
        $this->assertNull(Rules::number(''));
        $this->assertSame(12.5, Rules::number('12,5'));
        $this->assertNull(Rules::number('1e40'), 'Out of the bounds of the column');
        $this->assertTrue(Rules::onTarget(95.0, 90.0, Rules::DIRECTION_ABOVE));
        $this->assertFalse(Rules::onTarget(85.0, 90.0, Rules::DIRECTION_ABOVE));
        $this->assertTrue(Rules::onTarget(2.0, 3.0, Rules::DIRECTION_BELOW));
        $this->assertFalse(Rules::onTarget(4.0, 3.0, Rules::DIRECTION_BELOW));
        $this->assertNull(Rules::onTarget(null, 3.0, Rules::DIRECTION_BELOW));
        $this->assertNull(Rules::onTarget(4.0, null, Rules::DIRECTION_BELOW));

        $values = ['2026-12-21' => 50.0, '2026-12-22' => 100.0, '2026-12-23' => null];
        $chart = Rules::chart($values, 80.0, Rules::DIRECTION_ABOVE);
        $this->assertSame(80, $chart['target']);
        $this->assertSame(['value' => 50.0, 'height' => 50, 'color' => 'red'], $chart['bars']['2026-12-21']);
        $this->assertSame(['value' => 100.0, 'height' => 100, 'color' => 'green'], $chart['bars']['2026-12-22']);
        $this->assertSame(0, $chart['bars']['2026-12-23']['height']);
        $empty = Rules::chart(['2026-12-21' => null], null, Rules::DIRECTION_ABOVE);
        $this->assertNull($empty['target']);
        $this->assertSame('secondary', $empty['bars']['2026-12-21']['color']);
    }

    public function testActionStepsAndDelay(): void
    {
        $this->assertSame(1, Rules::actionStep('open'));
        $this->assertSame(2, Rules::actionStep('in_progress'));
        $this->assertSame(3, Rules::actionStep('closed'));
        $this->assertSame(4, Rules::actionStep('verified'));
        $this->assertSame(1, Rules::actionStep('unknown'));
        $this->assertTrue(Rules::isOverdue('open', '2026-12-01', self::TODAY));
        $this->assertTrue(Rules::isOverdue('in_progress', '2026-12-23', self::TODAY));
        $this->assertFalse(Rules::isOverdue('in_progress', self::TODAY, self::TODAY));
        $this->assertFalse(Rules::isOverdue('closed', '2026-12-01', self::TODAY), 'A closed action is not late');
        $this->assertFalse(Rules::isOverdue('open', null, self::TODAY));
        $this->assertSame('green', Rules::actionStyle(4)['color']);
    }
}
