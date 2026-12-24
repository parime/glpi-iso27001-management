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
use PHPUnit\Framework\TestCase;

/**
 * Issue #1832, lot 2 : durées des zones du chronomètre, note d'état d'esprit, moyenne et tendance,
 * nombres bornés de la clôture de réunion.
 */
final class QrqcMeetingRulesTest extends TestCase
{
    public function testZoneMinutesFallBackToTheDefaultsZoneByZone(): void
    {
        $this->assertSame(Rules::DEFAULT_MINUTES, Rules::zoneMinutes(null));
        $this->assertSame(Rules::DEFAULT_MINUTES, Rules::zoneMinutes('nonsense'));
        $this->assertSame([5, 3, 3, 3, 1], Rules::zoneMinutes('5,3,3,3,1'));
        $this->assertSame([5, 3, 10, 3, 2], Rules::zoneMinutes(['5', '0', ' 10 ', '99']));
        $this->assertSame([30, 3, 3, 3, 2], Rules::zoneMinutes([30, -1, 'x', 31]));
        $this->assertCount(count(Rules::ZONES), Rules::zoneMinutes(''));
    }

    public function testMoodScoreAverageAndTrend(): void
    {
        $this->assertSame(0, Rules::mood(null));
        $this->assertSame(0, Rules::mood('6'));
        $this->assertSame(0, Rules::mood(0));
        $this->assertSame(1, Rules::mood('1'));
        $this->assertSame(5, Rules::mood(5));

        $this->assertNull(Rules::moodAverage([]));
        $this->assertSame(3.7, Rules::moodAverage([3, 4, 4]));
        $this->assertSame(5.0, Rules::moodAverage([5]));

        $this->assertSame('', Rules::moodTrend(null, 3.0));
        $this->assertSame('', Rules::moodTrend(3.0, null));
        $this->assertSame(Rules::TREND_UP, Rules::moodTrend(3.5, 3.0));
        $this->assertSame(Rules::TREND_DOWN, Rules::moodTrend(2.0, 3.0));
        $this->assertSame(Rules::TREND_SAME, Rules::moodTrend(3.0, 3.0));
    }

    public function testMoodStylesAreDistinctFaces(): void
    {
        $icons = [];
        for ($score = Rules::MOOD_MIN; $score <= Rules::MOOD_MAX; $score++) {
            $style = Rules::moodStyle($score);
            $this->assertNotSame('', $style['color']);
            $icons[] = $style['icon'];
        }
        $this->assertCount(5, array_unique($icons));
    }

    public function testBoundedNumbers(): void
    {
        $this->assertSame(0, Rules::bounded(null, 10));
        $this->assertSame(0, Rules::bounded('abc', 10));
        $this->assertSame(0, Rules::bounded(-4, 10));
        $this->assertSame(7, Rules::bounded('6.6', 10));
        $this->assertSame(10, Rules::bounded(999, 10));
    }
}
