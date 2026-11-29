<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Risk;

use GlpiPlugin\Grcmanager\Services\Risk\RiskCommitteeRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1184 : trimestres et comparaison du rapport au comité de direction.
 */
final class RiskCommitteeRulesTest extends TestCase
{
    public function testQuarterOfADate(): void
    {
        self::assertSame('2026-Q1', RiskCommitteeRules::quarterOf('2026-01-01'));
        self::assertSame('2026-Q1', RiskCommitteeRules::quarterOf('2026-03-31'));
        self::assertSame('2026-Q2', RiskCommitteeRules::quarterOf('2026-04-01'));
        self::assertSame('2026-Q4', RiskCommitteeRules::quarterOf('2026-12-31'));
    }

    public function testPreviousQuarterCrossesTheYear(): void
    {
        self::assertSame('2025-Q4', RiskCommitteeRules::previousQuarter('2026-Q1'));
        self::assertSame('2026-Q2', RiskCommitteeRules::previousQuarter('2026-Q3'));
        self::assertSame('', RiskCommitteeRules::previousQuarter('2026-Q5'));
        self::assertSame('', RiskCommitteeRules::previousQuarter("2026-Q1' OR 1=1"));
    }

    public function testBounds(): void
    {
        self::assertSame(['start' => '2026-01-01', 'end' => '2026-03-31'], RiskCommitteeRules::bounds('2026-Q1'));
        self::assertSame(['start' => '2024-04-01', 'end' => '2024-06-30'], RiskCommitteeRules::bounds('2024-Q2'));
        self::assertSame(['start' => '2026-10-01', 'end' => '2026-12-31'], RiskCommitteeRules::bounds('2026-Q4'));
        self::assertNull(RiskCommitteeRules::bounds('2026'));
    }

    public function testCompareAndWorse(): void
    {
        self::assertSame(['delta' => 2.0, 'trend' => 'up'], RiskCommitteeRules::compare(5.0, 3.0));
        self::assertSame(['delta' => -1.5, 'trend' => 'down'], RiskCommitteeRules::compare(1.5, 3.0));
        self::assertSame(['delta' => 0.0, 'trend' => 'same'], RiskCommitteeRules::compare(3.0, 3.0));
        self::assertSame(['delta' => null, 'trend' => 'none'], RiskCommitteeRules::compare(3.0, null));
        self::assertTrue(RiskCommitteeRules::isWorse('up', true));
        self::assertFalse(RiskCommitteeRules::isWorse('down', true));
        self::assertTrue(RiskCommitteeRules::isWorse('down', false));
        self::assertFalse(RiskCommitteeRules::isWorse('none', true));
    }

    public function testSnapshotEntitiesIncludeTheAncestors(): void
    {
        self::assertSame([0, 3, 7], RiskCommitteeRules::snapshotEntities([7], [7 => [0, 3]]));
        self::assertSame([0, 2, 5], RiskCommitteeRules::snapshotEntities([5, 2, 5], [5 => [0], 2 => [0]]));
    }
}
