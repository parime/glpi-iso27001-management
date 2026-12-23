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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Environment;

use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalAspectRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1506 (lot 1) : règles du registre des aspects environnementaux (ISO 14001, 6.1.2) : listes
 * fermées, échelle, significativité et ses raisons (critères de l'annexe I, point 5, d'EMAS), statut
 * et ce qu'il exige, actions en retard, styles.
 */
final class EnvironmentalAspectRulesTest extends TestCase
{
    private const TODAY = '2026-03-10';

    public function testClosedListsFallBackToTheirDefault(): void
    {
        $this->assertSame(Rules::CATEGORY_OTHER, Rules::category('volcano'));
        $this->assertSame(Rules::CATEGORY_WATER, Rules::category('water'));
        $this->assertSame(Rules::SITUATION_NORMAL, Rules::situation(null));
        $this->assertSame(Rules::SITUATION_EMERGENCY, Rules::situation('emergency'));
        $this->assertSame(Rules::SCOPE_DIRECT, Rules::scope(3));
        $this->assertSame(Rules::SCOPE_INDIRECT, Rules::scope('indirect'));
        $this->assertSame(Rules::CONTROL_NONE, Rules::control(''));
        $this->assertSame(Rules::CONTROL_PARTIAL, Rules::control('partial'));
        $this->assertSame(Rules::STATUS_IDENTIFIED, Rules::status(['x']));
        $this->assertSame(Rules::STATUS_CONTROLLED, Rules::status('controlled'));
        $this->assertSame('2026-03-01', Rules::date('2026-03-01 08:00:00'));
        $this->assertNull(Rules::date('2026-02-30'));
        $this->assertSame(0, Rules::id('-4'));
        $this->assertSame(0, Rules::id('abc'));
        $this->assertSame(12, Rules::id('12'));
    }

    public function testScaleStaysBetweenOneAndFour(): void
    {
        $this->assertSame(1, Rules::scale(null));
        $this->assertSame(1, Rules::scale('0'));
        $this->assertSame(1, Rules::scale(-3));
        $this->assertSame(3, Rules::scale('3'));
        $this->assertSame(4, Rules::scale(12));
    }

    public function testLowScoreWithoutOtherCriterionIsNotSignificant(): void
    {
        $fields = ['severity' => 2, 'frequency' => 4];

        $this->assertSame([], Rules::reasons($fields));
        $this->assertSame(['score' => 8, 'is_significant' => 0], Rules::computed($fields));
    }

    public function testScoreFromThresholdMakesTheAspectSignificant(): void
    {
        $fields = ['severity' => 3, 'frequency' => 3];

        $this->assertSame([Rules::REASON_SCORE], Rules::reasons($fields));
        $this->assertSame(['score' => 9, 'is_significant' => 1], Rules::computed($fields));
    }

    public function testLegalObligationOrStakeholderConcernForcesSignificance(): void
    {
        $this->assertSame([Rules::REASON_LEGAL], Rules::reasons(['complianceobligations_id' => 5]));
        $this->assertSame([Rules::REASON_STAKEHOLDER], Rules::reasons(['stakeholder_concern' => '1']));
        $this->assertSame([], Rules::reasons(['complianceobligations_id' => 0, 'stakeholder_concern' => 0]));
    }

    public function testSevereEmergencySituationIsSignificant(): void
    {
        $severe = ['situation' => Rules::SITUATION_EMERGENCY, 'severity' => 3, 'frequency' => 1];
        $minor = ['situation' => Rules::SITUATION_EMERGENCY, 'severity' => 2, 'frequency' => 1];
        $abnormal = ['situation' => Rules::SITUATION_ABNORMAL, 'severity' => 4, 'frequency' => 1];

        $this->assertSame([Rules::REASON_EMERGENCY], Rules::reasons($severe));
        $this->assertSame([], Rules::reasons($minor));
        $this->assertSame([], Rules::reasons($abnormal));
    }

    public function testAllReasonsAreListedInOrder(): void
    {
        $fields = [
            'severity' => 4, 'frequency' => 4, 'complianceobligations_id' => 2, 'stakeholder_concern' => 1,
            'situation' => Rules::SITUATION_EMERGENCY,
        ];

        $this->assertSame(Rules::REASONS, Rules::reasons($fields));
        $this->assertSame(16, Rules::computed($fields)['score']);
    }

    public function testStatusRequirements(): void
    {
        $this->assertSame([], Rules::missing(['status' => Rules::STATUS_IDENTIFIED]));
        $this->assertSame(
            [Rules::MISSING_ACTIONS, Rules::MISSING_DUE_DATE],
            Rules::missing(['status' => Rules::STATUS_ACTIONS, 'planned_actions' => '  '])
        );
        $this->assertSame([], Rules::missing([
            'status'          => Rules::STATUS_ACTIONS,
            'planned_actions' => 'Bac de rétention',
            'action_due_date' => '2026-06-30',
        ]));
        $this->assertSame(
            [Rules::MISSING_CONTROLS, Rules::MISSING_EFFECTIVE],
            Rules::missing(['status' => Rules::STATUS_CONTROLLED, 'control_level' => Rules::CONTROL_PARTIAL])
        );
        $this->assertSame([], Rules::missing([
            'status' => Rules::STATUS_CONTROLLED, 'existing_controls' => 'Filtre', 'control_level' => 'effective',
        ]));
    }

    public function testReviewDateCannotBeInTheFuture(): void
    {
        $this->assertTrue(Rules::reviewInFuture('2026-03-11', self::TODAY));
        $this->assertFalse(Rules::reviewInFuture(self::TODAY, self::TODAY));
        $this->assertFalse(Rules::reviewInFuture(null, self::TODAY));
    }

    public function testSignificantAspectWithoutControlNeedsAction(): void
    {
        $significant = ['severity' => 4, 'frequency' => 3];

        $this->assertTrue(Rules::needsAction($significant));
        $this->assertFalse(Rules::needsAction($significant + ['planned_actions' => 'Changer de solvant']));
        $this->assertFalse(Rules::needsAction($significant + ['control_level' => Rules::CONTROL_EFFECTIVE]));
        $this->assertFalse(Rules::needsAction(['severity' => 1, 'frequency' => 1]));
    }

    public function testOverdueActions(): void
    {
        $this->assertTrue(Rules::actionOverdue(Rules::STATUS_ACTIONS, '2026-03-09', self::TODAY));
        $this->assertFalse(Rules::actionOverdue(Rules::STATUS_CONTROLLED, '2026-03-09', self::TODAY));
        $this->assertFalse(Rules::actionOverdue(Rules::STATUS_ACTIONS, self::TODAY, self::TODAY));
        $this->assertFalse(Rules::actionOverdue(Rules::STATUS_ACTIONS, null, self::TODAY));
    }

    public function testStyles(): void
    {
        $this->assertSame('red', Rules::significanceStyle(true)['color']);
        $this->assertSame('ti-leaf', Rules::significanceStyle(false)['icon']);
        $this->assertSame('red', Rules::situationStyle('emergency')['color']);
        $this->assertSame('orange', Rules::situationStyle('abnormal')['color']);
        $this->assertSame('secondary', Rules::situationStyle('unknown')['color']);
        $this->assertSame('blue', Rules::statusStyle('actions')['color']);
        $this->assertSame('green', Rules::statusStyle('controlled')['color']);
        $this->assertSame('orange', Rules::statusStyle('?')['color']);
    }
}
