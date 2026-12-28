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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Governance;

use GlpiPlugin\Grcmanager\Services\Governance\IsmsResourceRules as Rules;
use PHPUnit\Framework\TestCase;

/** Issue #1865 : règles des ressources du SMSI (exercice, engagé, restant, charge, coût par point). */
final class IsmsResourceRulesTest extends TestCase
{
    public function testFiscalYearFollowsTheStartMonth(): void
    {
        self::assertSame(2030, Rules::yearOf('2030-01-01', 1));
        self::assertSame(2029, Rules::yearOf('2030-03-31', 4));
        self::assertSame(2030, Rules::yearOf('2030-04-01 10:00:00', 4));
        self::assertNull(Rules::yearOf(null, 1));
        self::assertNull(Rules::yearOf('bientot', 1));
        self::assertSame('2030', Rules::yearLabel(2030, 1));
        self::assertSame('2030-2031', Rules::yearLabel(2030, 4));
    }

    public function testSettingsAreBounded(): void
    {
        self::assertSame(1, Rules::normalizeStartMonth('13'));
        self::assertSame(4, Rules::normalizeStartMonth('4'));
        self::assertSame(220, Rules::normalizeWorkingDays(''));
        self::assertSame(366, Rules::normalizeWorkingDays(900));
        self::assertSame(1, Rules::normalizeWorkingDays(0));
        self::assertNull(Rules::normalizeYear('1999'));
        self::assertNull(Rules::normalizeYear(''));
        self::assertSame(2030, Rules::normalizeYear('2030'));
    }

    public function testASharedProjectIsNeverCountedTwice(): void
    {
        self::assertSame([33.34, 33.33, 33.33], Rules::split(100.0, 3));
        self::assertSame(-100.0, round(array_sum(Rules::split(-100.0, 3)), 2));
        self::assertSame([], Rules::split(100.0, 0));
    }

    public function testCommittedRequestedAndClosedLines(): void
    {
        $line = ['planned' => 1000.0, 'actual' => 400.0, 'funded' => true, 'closed' => false];
        self::assertSame(600.0, Rules::amounts($line)['committed']);
        self::assertSame(0.0, Rules::amounts($line)['requested']);
        self::assertSame(600.0, Rules::amounts(['funded' => false] + $line)['requested']);
        // Dépassement : rien n'est négatif.
        self::assertSame(0.0, Rules::amounts(['actual' => 1500.0] + $line)['committed']);
        // Action terminée : seul le réel compte.
        $closed = Rules::amounts(['closed' => true] + $line);
        self::assertSame([400.0, 0.0, 0.0], [$closed['spent'], $closed['committed'], $closed['requested']]);
        self::assertTrue(Rules::amounts(['closed' => true, 'actual' => null] + $line)['actual_missing']);
        self::assertTrue(Rules::amounts(['planned' => null, 'actual' => null] + $line)['uncosted']);
        self::assertFalse(Rules::amounts(['planned' => 0.0, 'actual' => null] + $line)['uncosted']);
    }

    public function testTotalAndPosition(): void
    {
        $total = Rules::total([
            ['planned' => 1000.0, 'actual' => 400.0, 'funded' => true, 'effort' => 5.5],
            ['planned' => 300.0, 'actual' => null, 'funded' => false, 'effort' => 2.0],
            ['planned' => null, 'actual' => null],
        ]);
        self::assertSame(3, $total['count']);
        self::assertSame(1300.0, $total['planned']);
        self::assertSame([400.0, 600.0, 300.0], [$total['spent'], $total['committed'], $total['requested']]);
        self::assertSame(7.5, $total['effort']);
        self::assertSame([1, 1], [$total['uncosted'], $total['unfunded']]);

        $position = Rules::position(1200.0, 400.0, 600.0, 300.0);
        self::assertSame(200.0, $position['remaining']);
        self::assertSame(83, $position['percent']);
        self::assertFalse($position['overrun']);
        self::assertFalse($position['requests_fit']);
        self::assertTrue(Rules::position(900.0, 400.0, 600.0, 0.0)['overrun']);
        self::assertNull(Rules::position(null, 400.0, 600.0, 0.0)['remaining']);
        self::assertNull(Rules::position(0.0, 0.0, 0.0, 0.0)['percent']);
    }

    public function testCapacityAndCostPerPoint(): void
    {
        self::assertSame(['days' => 330.0, 'percent' => 10, 'overload' => false], Rules::capacity(1.0, 0.5, 33.0, 220));
        self::assertTrue(Rules::capacity(0.1, null, 33.0, 220)['overload']);
        self::assertNull(Rules::capacity(null, null, 33.0, 220)['days']);
        self::assertSame(250.0, Rules::costPerPoint(1000.0, 400.0, 12.0, 8.0));
        self::assertNull(Rules::costPerPoint(1000.0, 0.0, 12.0, 12.0));
        self::assertNull(Rules::costPerPoint(1000.0, 0.0, 12.0, null));
        self::assertNull(Rules::costPerPoint(0.0, 0.0, 12.0, 4.0));
    }
}
