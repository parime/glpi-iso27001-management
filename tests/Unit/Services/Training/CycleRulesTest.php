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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Training;

use GlpiPlugin\Grcmanager\Services\Training\CycleRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #883 : cycles des programmes de formation et relances.
 */
final class CycleRulesTest extends TestCase
{
    public function testNextStart(): void
    {
        $this->assertSame('2027-03-10', CycleRules::nextStart(null, 12, '2027-03-10'), 'Premier cycle : aujourd hui.');
        $this->assertSame('2028-03-10', CycleRules::nextStart('2027-03-10', 12, '2027-04-01'));
        $this->assertNull(CycleRules::nextStart('2027-03-10', 0, '2027-04-01'), 'Programme unique deja lance.');
        $this->assertSame('2027-02-28', CycleRules::addMonths('2027-01-31', 1));
        $this->assertSame('2028-02-29', CycleRules::addMonths('2028-01-31', 1), 'Annee bissextile.');
    }

    public function testNextCycleDue(): void
    {
        $this->assertFalse(CycleRules::isNextCycleDue(null, 12, '2027-03-10'), 'Le premier cycle s ouvre a la main.');
        $this->assertFalse(CycleRules::isNextCycleDue('2027-03-10', 0, '2030-01-01'));
        $this->assertFalse(CycleRules::isNextCycleDue('2027-03-10', 12, '2028-03-09'));
        $this->assertTrue(CycleRules::isNextCycleDue('2027-03-10', 12, '2028-03-10'));
    }

    public function testReminders(): void
    {
        $this->assertFalse(CycleRules::isReminderDue('2027-03-01', 7, 3, 0, '2027-03-07'));
        $this->assertTrue(CycleRules::isReminderDue('2027-03-01', 7, 3, 0, '2027-03-08'));
        $this->assertFalse(CycleRules::isReminderDue('2027-03-01', 7, 3, 1, '2027-03-14'));
        $this->assertTrue(CycleRules::isReminderDue('2027-03-01', 7, 3, 1, '2027-03-15'));
        $this->assertFalse(CycleRules::isReminderDue('2027-03-01', 7, 3, 3, '2027-12-31'), 'Nombre atteint.');
        $this->assertFalse(CycleRules::isReminderDue('2027-03-01', 7, 0, 0, '2027-12-31'), 'Aucune relance.');
    }

    public function testBoundsAndDefaults(): void
    {
        $this->assertSame(0, CycleRules::cycleMonths('x'));
        $this->assertSame(CycleRules::MAX_CYCLE_MONTHS, CycleRules::cycleMonths(999));
        $this->assertSame(CycleRules::DEFAULT_DUE_DAYS, CycleRules::dueDays(0));
        $this->assertSame('2027-03-31', CycleRules::dueDate('2027-03-01', 30));
        $this->assertSame(CycleRules::DEFAULT_REMINDER_DELAY, CycleRules::reminderDelay(''));
        $this->assertSame(CycleRules::MAX_REMINDER_DELAY, CycleRules::reminderDelay(1000));
        $this->assertSame(0, CycleRules::reminderCount('0'));
        $this->assertSame(CycleRules::DEFAULT_REMINDER_COUNT, CycleRules::reminderCount(-5));

        $normalize = static fn (mixed $v): int => CycleRules::reminderCount($v);
        $this->assertSame(CycleRules::USE_DEFAULT, CycleRules::overrideValue('', $normalize));
        $this->assertSame(CycleRules::USE_DEFAULT, CycleRules::overrideValue('-1', $normalize));
        $this->assertSame(2, CycleRules::overrideValue('2', $normalize));
        $this->assertSame(5, CycleRules::effective(CycleRules::USE_DEFAULT, 5));
        $this->assertSame(0, CycleRules::effective(0, 5));
    }
}
