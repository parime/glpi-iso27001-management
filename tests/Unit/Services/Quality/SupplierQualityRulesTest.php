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

use GlpiPlugin\Grcmanager\Services\Quality\SupplierQualityRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1507 (lot 7) : règles de l'évaluation qualité des fournisseurs (ISO 9001, 8.4).
 */
final class SupplierQualityRulesTest extends TestCase
{
    private const TODAY = '2026-03-10';

    public function testCriteriaAreBetweenOneAndFourOrNotAssessed(): void
    {
        $this->assertSame(0, Rules::criterion(null));
        $this->assertSame(0, Rules::criterion('abc'));
        $this->assertSame(0, Rules::criterion(5));
        $this->assertSame(0, Rules::criterion(-1));
        $this->assertSame(3, Rules::criterion('3'));
        $scores = Rules::criteria(['conformity' => '4', 'delivery' => 9, 'unknown' => 2]);
        $this->assertSame(array_keys(Rules::CRITERIA), array_keys($scores));
        $this->assertSame(4, $scores['conformity']);
        $this->assertSame(0, $scores['delivery']);
    }

    public function testTheScoreIsTheAverageOfTheRatedCriteria(): void
    {
        $this->assertNull(Rules::score(['conformity' => 0, 'delivery' => 0]));
        $this->assertSame(100, Rules::score(['conformity' => 4, 'delivery' => 4, 'complaints' => 0]));
        $this->assertSame(0, Rules::score(['conformity' => 1]));
        // Moyenne 2,5 : à mi-chemin entre 1 et 4.
        $this->assertSame(50, Rules::score(['conformity' => 2, 'delivery' => 3]));
        $this->assertSame(67, Rules::score(['conformity' => 3]));
    }

    public function testTheSuggestedDecisionFollowsTheThresholds(): void
    {
        $this->assertSame('', Rules::suggestedDecision(null));
        $this->assertSame(Rules::DECISION_APPROVED, Rules::suggestedDecision(75));
        $this->assertSame(Rules::DECISION_CONDITIONAL, Rules::suggestedDecision(74));
        $this->assertSame(Rules::DECISION_CONDITIONAL, Rules::suggestedDecision(50));
        $this->assertSame(Rules::DECISION_REJECTED, Rules::suggestedDecision(49));
    }

    public function testKindAndDecisionAreFromTheirLists(): void
    {
        $this->assertSame(Rules::KIND_PERIODIC, Rules::kind('other'));
        $this->assertSame(Rules::KIND_SELECTION, Rules::kind('selection'));
        $this->assertSame('', Rules::decision('maybe'));
        $this->assertSame(Rules::DECISION_REJECTED, Rules::decision('rejected'));
    }

    public function testTheDefaultReviewIsOneYearLater(): void
    {
        $this->assertSame('2027-03-10', Rules::defaultReview(self::TODAY));
        $this->assertSame('2025-02-28', Rules::defaultReview('2024-02-29'));
        $this->assertNull(Rules::defaultReview('not a date'));
    }

    public function testTheInputIsChecked(): void
    {
        $rated = ['conformity' => 3];
        $this->assertSame([], Rules::errors(self::TODAY, self::TODAY, $rated, 'approved', '', '2027-03-10'));
        $this->assertSame([], Rules::errors('2026-01-01', self::TODAY, $rated, 'approved', '', null));
        $this->assertSame(['date'], Rules::errors(null, self::TODAY, $rated, 'approved', '', null));
        $this->assertSame(['date'], Rules::errors('2026-03-11', self::TODAY, $rated, 'approved', '', null));
        $none = ['conformity' => 0];
        $this->assertSame(['criteria'], Rules::errors(self::TODAY, self::TODAY, $none, 'approved', '', null));
        $this->assertSame(['decision'], Rules::errors(self::TODAY, self::TODAY, $rated, '', '', null));
        $this->assertSame(['justification'], Rules::errors(self::TODAY, self::TODAY, $rated, 'conditional', ' ', null));
        $this->assertSame(['justification'], Rules::errors(self::TODAY, self::TODAY, $rated, 'rejected', '', null));
        $this->assertSame([], Rules::errors(self::TODAY, self::TODAY, $rated, 'rejected', 'Late deliveries', null));
        $this->assertSame(['review'], Rules::errors(self::TODAY, self::TODAY, $rated, 'approved', '', self::TODAY));
    }

    public function testTheStatusFollowsTheLastDecisionAndTheReviewDate(): void
    {
        $this->assertSame(Rules::STATUS_NONE, Rules::status(null, null, self::TODAY));
        $this->assertSame(Rules::STATUS_REJECTED, Rules::status('rejected', '2030-01-01', self::TODAY));
        $this->assertSame(Rules::STATUS_OK, Rules::status('approved', null, self::TODAY));
        $this->assertSame(Rules::STATUS_OK, Rules::status('approved', '2026-06-01', self::TODAY));
        $this->assertSame(Rules::STATUS_DUE_SOON, Rules::status('conditional', '2026-03-20', self::TODAY));
        $this->assertSame(Rules::STATUS_OVERDUE, Rules::status('approved', '2026-03-09', self::TODAY));
    }

    public function testEveryDecisionAndStatusHasAStyle(): void
    {
        foreach (Rules::DECISIONS as $decision) {
            $this->assertNotSame('secondary', Rules::decisionStyle($decision)['color']);
        }
        foreach (Rules::STATUSES as $status) {
            $this->assertStringStartsWith('ti-', Rules::statusStyle($status)['icon']);
        }
    }
}
