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
 * Issue #1832 : règles du tableau QRQC : semaines, croix de sécurité, jours sans accident, actions.
 */
final class QrqcRulesTest extends TestCase
{
    private const TODAY = '2026-12-24';

    public function testWeeks(): void
    {
        $this->assertSame('2026-12-21', Rules::monday(null, self::TODAY));
        $this->assertSame('2026-12-21', Rules::monday('2026-12-27', self::TODAY));
        $this->assertSame('2026-12-21', Rules::monday('2026-02-30', self::TODAY), 'Date impossible.');
        $this->assertSame('2026-12-21', Rules::monday(['x'], self::TODAY));
        $this->assertSame('2026-12-28', Rules::shiftWeek('2026-12-21', 1));
        $this->assertSame('2026-12-14', Rules::shiftWeek('2026-12-21', -1));
        $this->assertSame('2026-12-27', Rules::shiftDay('2026-12-21', 6));
        $this->assertSame(52, Rules::weekNumber('2026-12-21'));
        $this->assertSame(53, Rules::weekNumber('2026-12-28'), 'Semaine ISO 53 de 2026.');
        $this->assertSame(1, Rules::weekNumber('2027-01-04'));
        $this->assertSame(['year' => 2026, 'month' => 12, 'days' => 31], Rules::crossMonth('2026-12-28'), 'Jeudi 31.');
        $this->assertSame(['year' => 2027, 'month' => 1, 'days' => 31], Rules::crossMonth('2027-01-04'));
        $this->assertSame(['year' => 2026, 'month' => 12, 'days' => 31], Rules::crossMonth('2026-11-30'));
        $this->assertNull(Rules::date('2026-13-01'));
        $this->assertNull(Rules::date(20261201));
        $this->assertSame('2026-12-01', Rules::date('2026-12-01'));
    }

    public function testCrossLayoutHas31DaysOnSevenColumns(): void
    {
        $layout = Rules::crossLayout();
        $this->assertCount(7, $layout);
        $counts = array_map(
            static fn (array $row): int => count(array_filter($row, static fn ($d) => $d !== null)),
            $layout
        );
        $this->assertSame(Rules::CROSS_ROWS, $counts);
        foreach ($layout as $row) {
            $this->assertCount(Rules::CROSS_COLUMNS, $row);
        }
        $this->assertSame([null, null, 1, 2, 3, null, null], $layout[0]);
        $this->assertSame([null, null, null, 31, null, null, null], $layout[6]);
    }

    public function testDayStatesAndCounters(): void
    {
        $accidents = ['2026-12-15' => true];
        $alerts = ['2026-12-10' => true, '2026-12-15' => true];
        $safe = ['2026-12-01' => true, '2026-12-10' => true, '2026-12-30' => true];
        $this->assertSame(Rules::DAY_ACCIDENT, Rules::dayState('2026-12-15', self::TODAY, $accidents, $alerts, $safe));
        $this->assertSame(Rules::DAY_ALERT, Rules::dayState('2026-12-10', self::TODAY, $accidents, $alerts, $safe));
        $this->assertSame(Rules::DAY_SAFE, Rules::dayState('2026-12-01', self::TODAY, $accidents, $alerts, $safe));
        $this->assertSame(Rules::DAY_OPEN, Rules::dayState('2026-12-24', self::TODAY, $accidents, $alerts, $safe));
        $this->assertSame(Rules::DAY_FUTURE, Rules::dayState('2026-12-30', self::TODAY, $accidents, $alerts, $safe));

        $cross = Rules::cross(2026, 12, self::TODAY, $accidents, $alerts, $safe);
        $this->assertSame([Rules::DAY_SAFE => 1, Rules::DAY_ALERT => 1, Rules::DAY_ACCIDENT => 1], $cross['counts']);
        $this->assertSame('2026-12-01', $cross['rows'][0][2]['date']);
        $this->assertTrue($cross['rows'][4][3]['today'], 'Le 24 est le jour courant.');

        $february = Rules::cross(2026, 2, self::TODAY, [], [], []);
        $this->assertNull($february['rows'][6][3], 'Pas de 31 février.');
        $this->assertNull($february['rows'][5][3], 'Pas de 29 février 2026.');
        $this->assertSame(28, $february['rows'][5][2]['day']);
    }

    public function testDaysWithoutAccident(): void
    {
        $this->assertSame(
            ['days' => 9, 'since' => '2026-12-15', 'accident' => true],
            Rules::daysWithoutAccident(self::TODAY, '2026-12-15', '2026-01-01')
        );
        $this->assertSame(
            ['days' => 23, 'since' => '2026-12-01', 'accident' => false],
            Rules::daysWithoutAccident(self::TODAY, null, '2026-12-01')
        );
        $this->assertNull(Rules::daysWithoutAccident(self::TODAY, null, null));
        $this->assertNull(Rules::daysWithoutAccident(self::TODAY, null, '2027-01-01'));
    }

    public function testEventButtons(): void
    {
        $this->assertSame(Rules::EVENT_ACCIDENT, Rules::eventButton('accident'));
        $this->assertSame('', Rules::eventButton('lost_time'));
        $this->assertSame('', Rules::eventButton(['accident']));
        $this->assertTrue(WorkIncidentRules::isAccident(Rules::EVENT_TYPES[Rules::EVENT_ACCIDENT]));
        $this->assertTrue(Rules::isAccident(WorkIncidentRules::TYPE_COMMUTING));
        $this->assertFalse(Rules::isAccident(Rules::EVENT_TYPES[Rules::EVENT_NEAR_MISS]));
        $this->assertFalse(Rules::isAccident(Rules::EVENT_TYPES[Rules::EVENT_DANGEROUS]));
    }

    public function testActions(): void
    {
        $this->assertSame('', Rules::actionStatus('bogus'));
        $this->assertSame(Rules::ACTION_DOING, Rules::nextActionStatus(Rules::ACTION_TODO));
        $this->assertSame(Rules::ACTION_VERIFIED, Rules::nextActionStatus(Rules::ACTION_DONE));
        $this->assertSame('', Rules::nextActionStatus(Rules::ACTION_VERIFIED));
        $this->assertSame(Rules::ACTION_DOING, Rules::nextActionStatus('bogus'));
        $this->assertSame([1, 2, 3, 4, 1], array_map(
            [Rules::class, 'actionQuarters'],
            [...Rules::ACTION_STATUSES, 'bogus']
        ));
        $this->assertTrue(Rules::isOverdue(Rules::ACTION_DOING, '2026-12-20', self::TODAY));
        $this->assertFalse(Rules::isOverdue(Rules::ACTION_DOING, '2026-12-24', self::TODAY));
        $this->assertFalse(Rules::isOverdue(Rules::ACTION_DONE, '2026-12-20', self::TODAY));
        $this->assertFalse(Rules::isOverdue(Rules::ACTION_TODO, null, self::TODAY));

        // Créée après la semaine : absente. Ouverte : suit de semaine en semaine.
        $this->assertFalse(Rules::showInWeek(Rules::ACTION_TODO, '2026-12-28 08:00:00', null, '2026-12-21'));
        $this->assertTrue(Rules::showInWeek(Rules::ACTION_TODO, '2026-11-02 08:00:00', null, '2026-12-21'));
        // Terminée avant la semaine : absente ; pendant ou après : présente ; sans date : présente.
        $this->assertFalse(Rules::showInWeek(Rules::ACTION_DONE, '2026-11-02', '2026-12-18 10:00:00', '2026-12-21'));
        $this->assertTrue(Rules::showInWeek(Rules::ACTION_DONE, '2026-11-02', '2026-12-22 10:00:00', '2026-12-21'));
        $this->assertTrue(Rules::showInWeek(Rules::ACTION_VERIFIED, null, null, '2026-12-21'));
        $this->assertSame('abc', Rules::text('  abc  '));
        $this->assertSame('ab', Rules::text('abc', 2));
        $this->assertSame('', Rules::text(['x']));
    }
}
