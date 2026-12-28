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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Itsm;

use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAgreementRules as Rules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Issue #1901 : périodes, échéances, entités du client et respect d'un engagement. */
final class ServiceAgreementRulesTest extends TestCase
{
    public function testTargetAndMonthsAreBounded(): void
    {
        self::assertSame(95.5, Rules::target('95,5 %'));
        self::assertSame(100.0, Rules::target(100));
        foreach (['', '0', '-3', '100.01', 'abc', null, ['x']] as $value) {
            self::assertNull(Rules::target($value));
        }
        self::assertSame(3, Rules::months('3'));
        self::assertSame(0, Rules::months('-1'));
        self::assertSame(0, Rules::months('abc'));
        self::assertSame(Rules::MAX_MONTHS, Rules::months(999));
    }

    public function testPeriodMustBeCompleteOrderedAndOverWhenIssued(): void
    {
        self::assertSame(Rules::ERROR_PERIOD_MISSING, Rules::periodError(null, '2026-03-31'));
        self::assertSame(Rules::ERROR_PERIOD_MISSING, Rules::periodError('2026-01-01', null));
        self::assertSame(Rules::ERROR_PERIOD_ORDER, Rules::periodError('2026-04-01', '2026-03-31'));
        self::assertSame('', Rules::periodError('2026-01-01', '2026-03-31'));
        self::assertSame(
            Rules::ERROR_PERIOD_RUNNING,
            Rules::periodError('2026-01-01', '2026-03-31', '2026-03-31')
        );
        self::assertSame('', Rules::periodError('2026-01-01', '2026-03-31', '2026-04-01'));
    }

    public function testNextDateOnlyForAnAgreementInForce(): void
    {
        self::assertSame('2026-04-01', Rules::nextDate(Rules::STATUS_ACTIVE, null, '2026-01-01', 3));
        self::assertSame('2026-06-30', Rules::nextDate(Rules::STATUS_ACTIVE, '2026-03-31', '2026-01-01', 3));
        self::assertNull(Rules::nextDate(Rules::STATUS_DRAFT, null, '2026-01-01', 3));
        self::assertNull(Rules::nextDate(Rules::STATUS_ENDED, null, '2026-01-01', 3));
        self::assertNull(Rules::nextDate(Rules::STATUS_ACTIVE, null, '2026-01-01', 0));
        self::assertNull(Rules::nextDate(Rules::STATUS_ACTIVE, null, null, 3));
    }

    public function testSuggestedPeriodFollowsTheLastReport(): void
    {
        self::assertSame(
            ['start' => '2026-04-01', 'end' => '2026-06-30'],
            Rules::suggestedPeriod('2026-03-31', '2025-01-01', 3, '2026-05-10')
        );
        self::assertSame(
            ['start' => '2026-01-15', 'end' => '2026-02-14'],
            Rules::suggestedPeriod(null, '2026-01-15', 1, '2026-05-10')
        );
        self::assertSame(
            ['start' => '2026-02-01', 'end' => '2026-04-30'],
            Rules::suggestedPeriod(null, null, 3, '2026-05-31')
        );
        self::assertSame(
            ['start' => '2026-04-01', 'end' => '2026-04-30'],
            Rules::suggestedPeriod(null, null, 0, '2026-05-10')
        );
    }

    public function testPerimeterNeverCountsAnotherCustomer(): void
    {
        self::assertSame(['entities' => [5], 'excluded' => 0], Rules::perimeter(5, false, [5, 6], []));
        self::assertSame(['entities' => [5, 6, 7], 'excluded' => 0], Rules::perimeter(5, true, [5, 6, 7], []));
        // 6 est un autre client, 8 est dessous : les deux sortent.
        self::assertSame(
            ['entities' => [5, 7], 'excluded' => 2],
            Rules::perimeter(5, true, [5, 6, 7, 8], [6 => [6, 8]])
        );
        // Un client au-dessus, ou un second accord de la même entité, ne retire rien.
        self::assertSame(
            ['entities' => [5, 6], 'excluded' => 0],
            Rules::perimeter(5, true, [5, 6], [1 => [1, 5, 6], 5 => [5, 6]])
        );
    }

    public function testRateIsNeverRoundedUp(): void
    {
        self::assertNull(Rules::rate(0, 0));
        self::assertSame(94.9, Rules::rate(1899, 101));
        self::assertSame(100.0, Rules::rate(3, 0));
        self::assertSame(0.0, Rules::rate(0, 4));
    }

    /** @return array<string, array{0: int, 1: int, 2: int, 3: float|null, 4: string}> */
    public static function results(): array
    {
        return [
            'sans objectif'                          => [10, 0, 0, null, Rules::RESULT_NO_TARGET],
            'rien de mesuré'                         => [0, 0, 0, 90.0, Rules::RESULT_UNKNOWN],
            'que des inconnus'                       => [0, 0, 5, 90.0, Rules::RESULT_UNKNOWN],
            'objectif tout juste atteint'            => [90, 10, 0, 90.0, Rules::RESULT_MET],
            'objectif manqué'                        => [89, 11, 0, 90.0, Rules::RESULT_MISSED],
            'atteint même si les inconnus sont hors' => [95, 0, 5, 95.0, Rules::RESULT_MET],
            'dépend des inconnus'                    => [90, 5, 5, 95.0, Rules::RESULT_UNKNOWN],
            'manqué même si les inconnus sont bons'  => [80, 15, 5, 95.0, Rules::RESULT_MISSED],
        ];
    }

    #[DataProvider('results')]
    public function testResultNeverHidesMissingData(
        int $met,
        int $missed,
        int $unknown,
        ?float $target,
        string $expected
    ): void {
        self::assertSame($expected, Rules::result($met, $missed, $unknown, $target));
    }

    public function testStylesCoverEveryStatus(): void
    {
        $statuses = [
            ...Rules::STATUSES, Rules::REPORT_DRAFT, Rules::REPORT_ISSUED, Rules::REVIEW_PLANNED, Rules::REVIEW_CLOSED,
        ];
        foreach ($statuses as $status) {
            self::assertStringStartsWith('ti-', Rules::statusStyle($status)['icon']);
        }
        self::assertSame('success', Rules::resultStyle(Rules::RESULT_MET)['color']);
        self::assertSame('danger', Rules::resultStyle(Rules::RESULT_MISSED)['color']);
        self::assertSame('secondary', Rules::resultStyle(Rules::RESULT_UNKNOWN)['color']);
    }
}
