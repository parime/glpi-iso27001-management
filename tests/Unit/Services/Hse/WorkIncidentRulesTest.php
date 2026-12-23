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

use GlpiPlugin\Grcmanager\Services\Hse\WorkIncidentRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1508 (lot 2) : règles des accidents du travail, incidents et presque-accidents (ISO 45001,
 * 10.2) : listes fermées, jours d'arrêt, période, heures travaillées, taux de fréquence et de gravité
 * (formules de l'INRS), date et statut, styles.
 */
final class WorkIncidentRulesTest extends TestCase
{
    private const TODAY = '2026-03-10';

    public function testClosedListsAndLostDays(): void
    {
        $this->assertSame(Rules::TYPE_NEAR_MISS, Rules::type('meteor'));
        $this->assertSame(Rules::TYPE_LOST_TIME, Rules::type('lost_time'));
        $this->assertSame(Rules::STATUS_REPORTED, Rules::status(null));
        $this->assertSame(Rules::STATUS_CLOSED, Rules::status('closed'));
        $this->assertTrue(Rules::isAccident(Rules::TYPE_COMMUTING));
        $this->assertTrue(Rules::isAccident(Rules::TYPE_LOST_TIME));
        $this->assertFalse(Rules::isAccident(Rules::TYPE_NEAR_MISS));
        $this->assertFalse(Rules::isAccident(Rules::TYPE_DANGEROUS_SITUATION));
        $this->assertSame(12, Rules::lostDays(Rules::TYPE_LOST_TIME, '12'));
        $this->assertSame(0, Rules::lostDays(Rules::TYPE_LOST_TIME, '-3'));
        $this->assertSame(0, Rules::lostDays(Rules::TYPE_NO_LOST_TIME, 5), 'No lost days without lost time');
        $this->assertSame('2026-03-01', Rules::date('2026-03-01 08:00'));
        $this->assertNull(Rules::date('2026-13-01'));
    }

    public function testPeriodAndHours(): void
    {
        $this->assertSame(12, Rules::months('x'));
        $this->assertSame(3, Rules::months('3'));
        $this->assertSame('2025-03-11', Rules::periodStart(self::TODAY, 12));
        $this->assertSame('2025-12-11', Rules::periodStart(self::TODAY, 3));
        $this->assertSame(0, Rules::hours(null));
        $this->assertSame(0, Rules::hours('beaucoup'));
        $this->assertSame(0, Rules::hours('-10'));
        $this->assertSame(160000, Rules::hours('160 000'));
        $this->assertSame(160000, Rules::hours("160\u{202F}000"));
        $this->assertSame(1500, Rules::hours(1499.6));
    }

    public function testFrequencyAndSeverityRates(): void
    {
        $this->assertNull(Rules::frequencyRate(3, 0));
        $this->assertNull(Rules::severityRate(30, 0));
        // 3 accidents avec arrêt pour 160 000 heures : 3 x 1 000 000 / 160 000 = 18,75.
        $this->assertSame(18.75, Rules::frequencyRate(3, 160000));
        // 45 jours perdus pour 160 000 heures : 45 x 1 000 / 160 000 = 0,28 (arrondi).
        $this->assertSame(0.28, Rules::severityRate(45, 160000));
        $this->assertSame(0.0, Rules::frequencyRate(0, 160000));
    }

    public function testDateAndStatusRequirements(): void
    {
        $this->assertSame('date_missing', Rules::error([], self::TODAY));
        $this->assertSame('date_future', Rules::error(['event_date' => '2026-03-11'], self::TODAY));
        $this->assertSame('', Rules::error(['event_date' => self::TODAY], self::TODAY));
        $this->assertSame([], Rules::missing(Rules::STATUS_REPORTED, []));
        $this->assertSame([Rules::MISSING_ANALYSIS], Rules::missing(Rules::STATUS_ANALYSED, ['analysis' => ' ']));
        $this->assertSame(
            [Rules::MISSING_ANALYSIS, Rules::MISSING_ACTIONS],
            Rules::missing(Rules::STATUS_CLOSED, [])
        );
        $this->assertSame([], Rules::missing(Rules::STATUS_CLOSED, ['analysis' => 'Sol', 'actions' => 'Tapis']));
    }

    public function testStyles(): void
    {
        foreach (Rules::TYPES as $type) {
            $this->assertNotSame('', Rules::typeStyle($type)['icon']);
        }
        $this->assertSame('red', Rules::typeStyle(Rules::TYPE_LOST_TIME)['color']);
        $this->assertSame('orange', Rules::statusStyle(Rules::STATUS_REPORTED)['color']);
        $this->assertSame('blue', Rules::statusStyle(Rules::STATUS_ANALYSED)['color']);
        $this->assertSame('green', Rules::statusStyle(Rules::STATUS_CLOSED)['color']);
    }
}
