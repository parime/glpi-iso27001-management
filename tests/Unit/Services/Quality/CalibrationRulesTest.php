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

use GlpiPlugin\Grcmanager\Services\Quality\CalibrationRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1507 (lot 4) : règles d'échéance des équipements de mesure (ISO 9001, 7.1.5).
 */
final class CalibrationRulesTest extends TestCase
{
    private const TODAY = '2026-03-10';

    public function testPeriodicityAndAlertDelayAreBounded(): void
    {
        $this->assertSame(12, Rules::periodicity(null));
        $this->assertSame(12, Rules::periodicity('abc'));
        $this->assertSame(12, Rules::periodicity(0));
        $this->assertSame(6, Rules::periodicity('6'));
        $this->assertSame(120, Rules::periodicity(500));
        $this->assertSame(30, Rules::alertDays(null));
        $this->assertSame(0, Rules::alertDays(-5));
        $this->assertSame(0, Rules::alertDays('0'));
        $this->assertSame(365, Rules::alertDays(1000));
    }

    public function testDatesAreValidatedStrictly(): void
    {
        $this->assertSame('2026-02-28', Rules::date('2026-02-28'));
        $this->assertSame('2026-02-28', Rules::date('2026-02-28 10:00:00'));
        $this->assertNull(Rules::date('2026-02-30'));
        $this->assertNull(Rules::date(''));
        $this->assertNull(Rules::date(null));
        $this->assertNull(Rules::date(20260228));
    }

    public function testUnknownResultsAndKindsFallBackToTheSafeDefault(): void
    {
        $this->assertSame(Rules::RESULT_NONCONFORMING, Rules::result('nonconforming'));
        $this->assertSame(Rules::RESULT_ADJUSTED, Rules::result('adjusted'));
        $this->assertSame(Rules::RESULT_CONFORMING, Rules::result('<script>'));
        $this->assertSame(Rules::KIND_VERIFICATION, Rules::kind('verification'));
        $this->assertSame(Rules::KIND_CALIBRATION, Rules::kind(''));
    }

    public function testNextDueAddsThePeriodicityAndKeepsTheEndOfMonth(): void
    {
        $this->assertSame('2027-03-10', Rules::nextDue('2026-03-10', 12));
        $this->assertSame('2026-09-10', Rules::nextDue('2026-03-10', 6));
        $this->assertSame('2026-02-28', Rules::nextDue('2026-01-31', 1));
        $this->assertSame('2028-02-28', Rules::nextDue('2027-02-28', 12));
        $this->assertSame('2028-02-29', Rules::nextDue('2027-01-31', 13));
        $this->assertNull(Rules::nextDue('', 12));
    }

    public function testAGivenDueDateIsKeptOnlyWhenItFollowsTheCalibration(): void
    {
        $this->assertSame('2026-12-01', Rules::dueFor('2026-03-10', '2026-12-01', 12));
        $this->assertSame('2027-03-10', Rules::dueFor('2026-03-10', '2026-03-01', 12));
        $this->assertSame('2027-03-10', Rules::dueFor('2026-03-10', '', 12));
        $this->assertSame('2027-03-10', Rules::dueFor('2026-03-10', 'n/a', 12));
    }

    public function testStatusFollowsTheDueDateAndTheAlertDelay(): void
    {
        $this->assertSame(Rules::STATUS_NONE, Rules::status(null, self::TODAY, 30));
        $this->assertSame(Rules::STATUS_OVERDUE, Rules::status('2026-03-09', self::TODAY, 30));
        $this->assertSame(Rules::STATUS_DUE_SOON, Rules::status(self::TODAY, self::TODAY, 30));
        $this->assertSame(Rules::STATUS_DUE_SOON, Rules::status('2026-04-09', self::TODAY, 30));
        $this->assertSame(Rules::STATUS_OK, Rules::status('2026-04-10', self::TODAY, 30));
        $this->assertSame(Rules::STATUS_DUE_SOON, Rules::status(self::TODAY, self::TODAY, 0));
        $this->assertSame(Rules::STATUS_OK, Rules::status('2026-03-11', self::TODAY, 0));
        // Dernier résultat non conforme : l'équipement est signalé, quelle que soit l'échéance.
        $this->assertSame(
            Rules::STATUS_NONCONFORMING,
            Rules::status('2027-03-11', self::TODAY, 30, Rules::RESULT_NONCONFORMING)
        );
        $this->assertSame(Rules::STATUS_OK, Rules::status('2027-03-11', self::TODAY, 30, Rules::RESULT_ADJUSTED));
    }

    public function testDaysLeftAreNegativeWhenLate(): void
    {
        $this->assertSame(5, Rules::daysLeft('2026-03-15', self::TODAY));
        $this->assertSame(0, Rules::daysLeft(self::TODAY, self::TODAY));
        $this->assertSame(-10, Rules::daysLeft('2026-02-28', self::TODAY));
        $this->assertNull(Rules::daysLeft(null, self::TODAY));
        $this->assertNull(Rules::daysLeft('2026-03-15', 'x'));
    }

    public function testAlertOnEachChangeOfStatusThenOnceAMonth(): void
    {
        $this->assertFalse(Rules::shouldAlert(Rules::STATUS_OK, '', null, self::TODAY));
        $this->assertFalse(Rules::shouldAlert(Rules::STATUS_NONE, '', null, self::TODAY));
        $this->assertTrue(Rules::shouldAlert(Rules::STATUS_DUE_SOON, '', null, self::TODAY));
        $soon = Rules::STATUS_DUE_SOON;
        $this->assertFalse(Rules::shouldAlert($soon, $soon, '2026-03-01', self::TODAY));
        $this->assertTrue(Rules::shouldAlert(Rules::STATUS_OVERDUE, Rules::STATUS_DUE_SOON, '2026-03-09', self::TODAY));
        $this->assertFalse(Rules::shouldAlert(Rules::STATUS_OVERDUE, Rules::STATUS_OVERDUE, '2026-02-09', self::TODAY));
        $this->assertTrue(Rules::shouldAlert(Rules::STATUS_OVERDUE, Rules::STATUS_OVERDUE, '2026-02-08', self::TODAY));
        $this->assertTrue(Rules::shouldAlert(Rules::STATUS_OVERDUE, Rules::STATUS_OVERDUE, 'bad', self::TODAY));
    }

    public function testOnlyANonconformingResultAsksForANonconformity(): void
    {
        $this->assertTrue(Rules::needsNonconformity(Rules::RESULT_NONCONFORMING));
        $this->assertFalse(Rules::needsNonconformity(Rules::RESULT_ADJUSTED));
        $this->assertFalse(Rules::needsNonconformity(Rules::RESULT_CONFORMING));
    }

    public function testEveryStatusAndResultHasASubtleColourAndAnIcon(): void
    {
        foreach (Rules::STATUSES as $status) {
            $style = Rules::statusStyle($status);
            $this->assertNotSame('', $style['color']);
            $this->assertStringStartsWith('ti-', $style['icon']);
        }
        $this->assertSame('red', Rules::statusStyle(Rules::STATUS_OVERDUE)['color']);
        $this->assertSame('orange', Rules::statusStyle(Rules::STATUS_DUE_SOON)['color']);
        foreach (Rules::RESULTS as $result) {
            $this->assertStringStartsWith('ti-', Rules::resultStyle($result)['icon']);
        }
        $this->assertSame('red', Rules::resultStyle(Rules::RESULT_NONCONFORMING)['color']);
    }
}
