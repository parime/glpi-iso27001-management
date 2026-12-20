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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Setup;

use GlpiPlugin\Grcmanager\Services\Setup\StartChecklistRules;
use PHPUnit\Framework\TestCase;

/** Issue #1046 : avancement de la liste de démarrage de l'administrateur. */
final class StartChecklistRulesTest extends TestCase
{
    public function testNothingDoneGivesZeroPercentAndEveryStepInOrder(): void
    {
        $summary = StartChecklistRules::summarize([]);

        $this->assertSame(0, $summary['percent']);
        $this->assertSame(0, $summary['done']);
        $this->assertSame(8, $summary['total']);
        $this->assertFalse($summary['complete']);
        $this->assertSame(StartChecklistRules::STEPS, array_column($summary['steps'], 'key'));
        $this->assertSame('standards', $summary['steps'][0]['key'], 'Issue #1568: the standards come first.');
    }

    public function testThePercentageIsRoundedDownAndOnlyReaches100WhenEverythingIsDone(): void
    {
        $done = array_fill_keys(StartChecklistRules::STEPS, true);
        $done['soa_scope'] = false;
        $summary = StartChecklistRules::summarize($done);
        $this->assertSame(87, $summary['percent']);
        $this->assertFalse($summary['complete']);

        $done['soa_scope'] = true;
        $summary = StartChecklistRules::summarize($done + ['unknown' => true]);
        $this->assertSame(100, $summary['percent']);
        $this->assertTrue($summary['complete']);
        $this->assertCount(8, $summary['steps'], 'An unknown key adds no step.');
    }

    /** Issue #1531 : sans ISO 27001, l'étape du cadrage de la SoA n'est pas proposée. */
    public function testASkippedStepIsNeitherListedNorCounted(): void
    {
        $done = array_fill_keys(StartChecklistRules::STEPS, true);
        $done['soa_scope'] = false;
        $summary = StartChecklistRules::summarize($done, ['soa_scope']);
        $this->assertSame(100, $summary['percent']);
        $this->assertTrue($summary['complete']);
        $this->assertSame(7, $summary['total']);
        $this->assertNotContains('soa_scope', array_column($summary['steps'], 'key'));
    }

    /** Issue #1568 : les étapes suivent les normes choisies. */
    public function testTheStepsFollowTheChosenStandards(): void
    {
        $with = array_column(
            StartChecklistRules::summarize([], StartChecklistRules::skippedSteps(true))['steps'],
            'key'
        );
        $this->assertSame(
            ['standards', 'frameworks', 'risk_matrix', 'profiles', 'ciso_group', 'connector', 'soa_scope'],
            $with
        );

        $without = array_column(
            StartChecklistRules::summarize([], StartChecklistRules::skippedSteps(false))['steps'],
            'key'
        );
        $this->assertSame(['standards', 'frameworks', 'risk_matrix', 'profiles', 'roles'], $without);
    }

    public function testTheRolesAreAssignedWhenEveryOfferedRoleHasAGroup(): void
    {
        $this->assertFalse(StartChecklistRules::areRolesAssigned([]));
        $this->assertFalse(StartChecklistRules::areRolesAssigned(['dpo' => 3, 'system_manager' => 0]));
        $this->assertTrue(StartChecklistRules::areRolesAssigned(['dpo' => 3, 'system_manager' => 5]));
    }

    public function testTheMatrixIsValidatedOnceSavedOrChangedFromTheDefaultGrid(): void
    {
        $grid = ['rare' => ['low' => 'low']];

        $noLabels = ['probability' => [], 'impact' => []];
        $this->assertFalse(StartChecklistRules::isMatrixValidated('', $grid, $grid, 4, 4, $noLabels));
        $this->assertTrue(StartChecklistRules::isMatrixValidated('2026-01-15 10:00:00', $grid, $grid, 4, 4, []));
        $this->assertTrue(StartChecklistRules::isMatrixValidated('', ['rare' => ['low' => 'high']], $grid, 4, 4, []));
        $this->assertTrue(StartChecklistRules::isMatrixValidated('', $grid, $grid, 5, 4, []));
        $labels = ['probability' => ['rare' => 'Seldom']];
        $this->assertTrue(StartChecklistRules::isMatrixValidated('', $grid, $grid, 4, 4, $labels));
    }

    public function testAConnectorCountsOnlyAfterASuccessfulRead(): void
    {
        $this->assertFalse(StartChecklistRules::hasSuccessfulRead([]));
        $this->assertFalse(StartChecklistRules::hasSuccessfulRead([['date' => '', 'error' => '']]));
        $failed = ['date' => '2026-01-15 10:00:00', 'error' => 'timeout'];
        $this->assertFalse(StartChecklistRules::hasSuccessfulRead([$failed]));
        $this->assertTrue(StartChecklistRules::hasSuccessfulRead([
            ['date' => '2026-01-15 10:00:00', 'error' => 'timeout'],
            ['date' => '2026-01-16 10:00:00', 'error' => ''],
        ]));
    }

    public function testTheSoaIsScopedWhenEveryQuestionHasAnAnswer(): void
    {
        $questions = ['remote_work', 'software_development'];

        $this->assertFalse(StartChecklistRules::isSoaScoped([], $questions));
        $this->assertFalse(StartChecklistRules::isSoaScoped(['remote_work' => 'yes'], $questions));
        $answers = ['remote_work' => 'yes', 'software_development' => 'no'];
        $this->assertTrue(StartChecklistRules::isSoaScoped($answers, $questions));
        $this->assertFalse(StartChecklistRules::isSoaScoped([], []), 'No questionnaire: nothing to tick.');
    }
}
