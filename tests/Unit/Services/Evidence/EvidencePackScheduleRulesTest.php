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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Evidence;

use GlpiPlugin\Grcmanager\Services\Evidence\EvidencePackScheduleRules as Rules;
use PHPUnit\Framework\TestCase;

/** Issue #2013 : périodes, reprises et conservation des dossiers de preuves planifiés. */
final class EvidencePackScheduleRulesTest extends TestCase
{
    public function testPeriods(): void
    {
        $expected = [
            Rules::FREQUENCY_WEEKLY    => ['2026-12-28', '2027-01-04'],
            Rules::FREQUENCY_MONTHLY   => ['2026-12-01', '2027-01-01'],
            Rules::FREQUENCY_QUARTERLY => ['2026-10-01', '2027-01-01'],
            Rules::FREQUENCY_YEARLY    => ['2026-01-01', '2027-01-01'],
        ];
        foreach ($expected as $frequency => [$start, $next]) {
            self::assertSame($start, Rules::periodStart($frequency, '2026-12-31 23:59:59'), $frequency);
            self::assertSame($next, Rules::nextPeriodStart($frequency, '2026-12-31 23:59:59'), $frequency);
            self::assertSame($next, Rules::periodStart($frequency, $next . ' 00:00:00'), $frequency);
        }
        self::assertSame('2026-12-28', Rules::periodStart(Rules::FREQUENCY_WEEKLY, '2027-01-03'), 'dimanche');
    }

    public function testInputsAreBounded(): void
    {
        self::assertSame(Rules::FREQUENCY_MONTHLY, Rules::normalizeFrequency('hourly'));
        self::assertSame(Rules::FREQUENCY_MONTHLY, Rules::normalizeFrequency(['weekly']));
        self::assertSame(Rules::DEFAULT_KEEP, Rules::normalizeKeep(null));
        self::assertSame(Rules::MIN_KEEP, Rules::normalizeKeep('0'));
        self::assertSame(Rules::MAX_KEEP, Rules::normalizeKeep(5000));
    }

    public function testRetry(): void
    {
        $now = '2026-12-31 12:00:00';
        self::assertFalse(Rules::canRetry(Rules::STATUS_DONE, '2026-12-01 00:00:00', $now));
        self::assertFalse(Rules::canRetry(Rules::STATUS_RUNNING, '2026-12-31 11:00:00', $now), 'en cours');
        self::assertTrue(Rules::canRetry(Rules::STATUS_RUNNING, '2026-12-31 05:00:00', $now), 'interrompu');
        self::assertTrue(Rules::canRetry(Rules::STATUS_RUNNING, null, $now));
        self::assertTrue(Rules::canRetry(Rules::STATUS_FAILED, $now, $now));
    }

    public function testRetentionKeepsRecentAndAttachedPacks(): void
    {
        self::assertSame([3, 1], Rules::toRemove([5, 4, 3, 2, 1], [2, 5], 2));
        self::assertSame([], Rules::toRemove([5, 4], [], 6));
    }

    public function testLate(): void
    {
        $now = '2026-12-31 12:00:00';
        self::assertFalse(Rules::isLate(null, null, $now));
        self::assertFalse(Rules::isLate(null, '2026-12-31 10:00:00', $now), 'vient d\'être activée');
        self::assertTrue(Rules::isLate('2026-12-20 00:00:00', '2026-12-01 00:00:00', $now));
    }
}
