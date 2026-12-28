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

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\UsFederal;

use GlpiPlugin\Grcmanager\Services\Standard\RequirementAssessmentRules as Rules;
use GlpiPlugin\Grcmanager\Services\UsFederal\CmmcCatalog as Catalog;
use GlpiPlugin\Grcmanager\Services\UsFederal\CmmcRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1885 : exigences du CMMC et méthode de score du 32 CFR 170.24.
 */
final class CmmcRulesTest extends TestCase
{
    /**
     * @param array<string, string> $changes
     * @return array<string, array<string, mixed>>
     */
    private static function rows(array $changes = [], int $level = Catalog::LEVEL_2): array
    {
        $statuses = $changes + array_fill_keys(array_keys(Catalog::requirements($level)), Rules::COMPLIANT);

        return array_map(static fn (string $status): array => ['status' => $status], $statuses);
    }

    public function testCatalogHasTheRequirementsAndPointsOfTheRule(): void
    {
        $level2 = Catalog::requirements(Catalog::LEVEL_2);
        $this->assertCount(110, $level2);
        // § 170.24(c)(2)(i)(B) : 42 exigences à 5 points et 2 à 5 ou 3, 14 à 3, 51 à 1, une sans valeur.
        $points = array_count_values(array_column($level2, 'points'));
        ksort($points);
        $this->assertSame([0 => 1, 1 => 51, 3 => 14, 5 => 44], $points);
        $this->assertSame(0, $level2[Catalog::PLAN]['points']);
        $this->assertCount(14, array_unique(array_column($level2, 'family')));

        $level1 = Catalog::requirements(Catalog::LEVEL_1);
        $this->assertCount(15, $level1);
        $this->assertSame('3.10.3', $level1['PE.L1-b.1.ix']['source']);
        foreach ($level1 + $level2 as $code => $row) {
            $this->assertLessThanOrEqual(16, strlen($code));
            $this->assertNotSame([], $row['annex_a'], $code);
            $this->assertNotSame([], $row['csf'], $code);
        }
        foreach (array_merge(Catalog::NOT_IN_PLAN, Catalog::PARTIAL) as $code) {
            $this->assertArrayHasKey($code, $level2);
        }
    }

    public function testScoreGoesFromTheMaximumToTheMinimumOfTheRule(): void
    {
        $summary = CmmcRules::summary(Catalog::LEVEL_2, self::rows());
        $this->assertSame(110, $summary['score']);
        $this->assertTrue($summary['all_met']);
        $this->assertTrue($summary['reached']);
        $this->assertSame([], $summary['blocking']);

        // Tout non satisfait sauf le plan de sécurité : 110 - 313.
        $rows = [Catalog::PLAN => ['status' => Rules::COMPLIANT]];
        $summary = CmmcRules::summary(Catalog::LEVEL_2, $rows);
        $this->assertSame(-203, $summary['score']);
        $this->assertSame(109, $summary['pending']);
        $this->assertFalse($summary['reached']);
    }

    public function testNoScoreWithoutTheSecurityPlan(): void
    {
        foreach ([Rules::NOT_ASSESSED, Rules::NON_COMPLIANT, Rules::NOT_APPLICABLE] as $status) {
            $summary = CmmcRules::summary(Catalog::LEVEL_2, self::rows([Catalog::PLAN => $status]));
            $this->assertNull($summary['score'], $status);
            $this->assertFalse($summary['reached'], $status);
        }
        $this->assertNull(CmmcRules::summary(Catalog::LEVEL_2, [])['score']);
    }

    public function testPartialCreditOnlyWhereTheRuleGivesIt(): void
    {
        foreach (Catalog::PARTIAL as $code) {
            $this->assertTrue(CmmcRules::allows($code, Rules::PARTIAL));
            $this->assertSame(3, CmmcRules::deduction($code, Rules::PARTIAL));
            $this->assertSame(5, CmmcRules::deduction($code, Rules::NON_COMPLIANT));
        }
        $this->assertFalse(CmmcRules::allows('AC.L2-3.1.1', Rules::PARTIAL));
        $this->assertTrue(CmmcRules::allows('AC.L2-3.1.1', Rules::NON_COMPLIANT));
        // Valeur laissée par une ancienne saisie : comptée non satisfaite.
        $this->assertSame(5, CmmcRules::deduction('AC.L2-3.1.1', Rules::PARTIAL));
        $this->assertSame(0, CmmcRules::deduction('AC.L2-3.1.1', Rules::NOT_APPLICABLE));
    }

    public function testActionPlanConditions(): void
    {
        $this->assertTrue(CmmcRules::canBePlanned('AC.L2-3.1.3', Rules::NON_COMPLIANT));
        $this->assertFalse(CmmcRules::canBePlanned('AC.L2-3.1.1', Rules::NON_COMPLIANT));
        $this->assertTrue(CmmcRules::canBePlanned(Catalog::ENCRYPTION, Rules::PARTIAL));
        $this->assertFalse(CmmcRules::canBePlanned(Catalog::ENCRYPTION, Rules::NON_COMPLIANT));
        $this->assertFalse(CmmcRules::canBePlanned('IA.L2-3.5.3', Rules::PARTIAL));
        foreach (Catalog::NOT_IN_PLAN as $code) {
            $this->assertFalse(CmmcRules::canBePlanned($code, Rules::NON_COMPLIANT), $code);
        }

        // 88 points suffisent, 87 non (0,8 x 110).
        $onePoint = array_keys(array_filter(
            Catalog::REQUIREMENTS,
            static fn (array $row): bool => $row['points'] === 1
        ));
        foreach ([22 => true, 23 => false] as $count => $reached) {
            $changes = array_fill_keys(array_slice($onePoint, 0, $count), Rules::NON_COMPLIANT);
            $summary = CmmcRules::summary(Catalog::LEVEL_2, self::rows($changes));
            $this->assertSame(110 - $count, $summary['score']);
            $this->assertSame($reached, $summary['reached']);
        }
        $this->assertSame(
            ['AC.L2-3.1.20'],
            CmmcRules::summary(Catalog::LEVEL_2, self::rows(['AC.L2-3.1.20' => Rules::NON_COMPLIANT]))['blocking']
        );
    }

    public function testLevelOneHasNoScore(): void
    {
        $summary = CmmcRules::summary(Catalog::LEVEL_1, self::rows([], Catalog::LEVEL_1));
        $this->assertTrue($summary['all_met']);
        $this->assertNull($summary['score']);
        $this->assertSame([], $summary['blocking']);
        $rows = self::rows(['AC.L1-b.1.i' => Rules::NON_COMPLIANT], Catalog::LEVEL_1);
        $summary = CmmcRules::summary(Catalog::LEVEL_1, $rows);
        $this->assertFalse($summary['all_met']);
        $this->assertSame(14, $summary['met']);
    }

    public function testPhasesAndLevel(): void
    {
        $phases = ['2025-11-09' => 0, '2025-11-10' => 1, '2026-11-10' => 2, '2027-11-09' => 2, '2028-11-10' => 4];
        foreach ($phases as $day => $phase) {
            $this->assertSame($phase, Catalog::phase($day), $day);
        }
        $this->assertSame(2, Catalog::normalizeLevel('2'));
        foreach ([null, '', '3', ['2'], 'x'] as $value) {
            $this->assertSame(1, Catalog::normalizeLevel($value));
        }
    }
}
