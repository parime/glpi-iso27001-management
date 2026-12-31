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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Scanner;

use GlpiPlugin\Grcmanager\Services\Scanner\FindingDecisionRules as Rules;
use GlpiPlugin\Grcmanager\Services\Scanner\ScannerReports;
use PHPUnit\Framework\TestCase;

/**
 * Issue #2012 : état d'un constat d'après sa dérogation ou son classement en faux positif.
 */
final class FindingDecisionRulesTest extends TestCase
{
    private const TODAY = '2026-03-10';

    /** @return array<string, mixed> */
    private static function waiver(string $status, ?string $end = '2026-06-30', int $deleted = 0): array
    {
        return ['status' => $status, 'date_end' => $end, 'is_deleted' => $deleted];
    }

    public function testStateFollowsTheWaiver(): void
    {
        self::assertSame(Rules::NONE, Rules::state(false, null, self::TODAY));
        self::assertSame(Rules::REQUESTED, Rules::state(false, self::waiver('requested'), self::TODAY));
        self::assertSame(Rules::REJECTED, Rules::state(false, self::waiver('rejected'), self::TODAY));
        self::assertSame(Rules::ACCEPTED, Rules::state(false, self::waiver('approved'), self::TODAY));
        self::assertSame(Rules::ACCEPTED, Rules::state(false, self::waiver('approved', '2026-03-12'), self::TODAY));
        self::assertSame(Rules::EXPIRED, Rules::state(false, self::waiver('approved', '2026-03-09'), self::TODAY));
        self::assertSame(Rules::NONE, Rules::state(false, self::waiver('closed'), self::TODAY));
        self::assertSame(Rules::NONE, Rules::state(false, self::waiver('approved', '2026-06-30', 1), self::TODAY));
    }

    public function testAFalsePositiveComesFirst(): void
    {
        self::assertSame(Rules::FALSE_POSITIVE, Rules::state(true, self::waiver('approved'), self::TODAY));
    }

    public function testANewDecisionIsPossibleOnlyWhenTheFindingIsToBeHandled(): void
    {
        foreach ([Rules::NONE, Rules::EXPIRED, Rules::REJECTED] as $state) {
            self::assertTrue(Rules::canDecide($state), $state);
        }
        foreach ([Rules::REQUESTED, Rules::ACCEPTED, Rules::FALSE_POSITIVE] as $state) {
            self::assertFalse(Rules::canDecide($state), $state);
        }
    }

    public function testTheReviewDateIsRequiredAndInTheFuture(): void
    {
        self::assertFalse(Rules::isReviewDate(null, self::TODAY));
        self::assertFalse(Rules::isReviewDate(self::TODAY, self::TODAY));
        self::assertTrue(Rules::isReviewDate('2026-03-11', self::TODAY));
    }

    public function testNonconformitySeverity(): void
    {
        self::assertSame('critical', Rules::nonconformitySeverity(ScannerReports::SEVERITY_CRITICAL));
        self::assertSame('major', Rules::nonconformitySeverity(ScannerReports::SEVERITY_HIGH));
        self::assertSame('minor', Rules::nonconformitySeverity('medium'));
    }
}
