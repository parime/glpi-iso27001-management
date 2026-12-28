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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Governance;

use GlpiPlugin\Grcmanager\Services\Governance\IsmsChangeConfig;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsChangeRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1864 : règles de la planification des modifications du SMSI (exigence 6.3) : statuts et
 * passages, approbation, tâches de mise à jour, revue après la mise en œuvre, synthèse de la preuve.
 */
final class IsmsChangeRulesTest extends TestCase
{
    private const TODAY = '2026-06-15';

    public function testValuesAreNormalised(): void
    {
        $this->assertSame(Rules::STATUS_PROPOSED, Rules::status(null));
        $this->assertSame(Rules::STATUS_PROPOSED, Rules::status('approuvee'));
        $this->assertSame(Rules::STATUS_DONE, Rules::status('done'));
        $this->assertSame(Rules::REASON_OTHER, Rules::reason('<b>'));
        $this->assertSame(Rules::REASON_SITE, Rules::reason('site'));
        $this->assertSame(Rules::AREA_OTHER, Rules::area(42));
        $this->assertSame(Rules::AREA_SOA, Rules::area('soa'));
        $this->assertSame(Rules::TASK_OPEN, Rules::taskStatus(''));
        $this->assertSame(Rules::TASK_JUSTIFIED, Rules::taskStatus('justified'));
        $this->assertSame('2026-02-28', Rules::date('2026-02-28'));
        $this->assertNull(Rules::date('2026-02-30'));
        $this->assertNull(Rules::date('15/06/2026'));
        $this->assertNull(Rules::date(null));
    }

    public function testEveryStatusAndTaskStatusHasAStyle(): void
    {
        foreach (Rules::STATUSES as $status) {
            $this->assertStringStartsWith('ti-', Rules::statusStyle($status)['icon']);
        }
        foreach (Rules::TASK_STATUSES as $status) {
            $this->assertStringStartsWith('ti-', Rules::taskStatusStyle($status)['icon']);
        }
    }

    public function testApprovalNeverComesFromTheStatusList(): void
    {
        $this->assertSame(
            Rules::ERROR_APPROVE_BY_LIST,
            Rules::transitionError(Rules::STATUS_PROPOSED, Rules::STATUS_APPROVED, [])
        );
        $this->assertSame('', Rules::transitionError(Rules::STATUS_APPROVED, Rules::STATUS_APPROVED, []));
    }

    public function testTransitions(): void
    {
        // Une modification proposée doit d'abord être approuvée : ni en cours, ni réalisée directement.
        $this->assertSame(
            Rules::ERROR_TRANSITION,
            Rules::transitionError(Rules::STATUS_PROPOSED, Rules::STATUS_IN_PROGRESS, [])
        );
        $this->assertSame(
            Rules::ERROR_TRANSITION,
            Rules::transitionError(Rules::STATUS_PROPOSED, Rules::STATUS_DONE, [])
        );
        $this->assertSame('', Rules::transitionError(Rules::STATUS_PROPOSED, Rules::STATUS_ABANDONED, []));
        $this->assertSame('', Rules::transitionError(Rules::STATUS_APPROVED, Rules::STATUS_IN_PROGRESS, []));
        $this->assertSame('', Rules::transitionError(Rules::STATUS_IN_PROGRESS, Rules::STATUS_DONE, []));
        $this->assertSame('', Rules::transitionError(Rules::STATUS_DONE, Rules::STATUS_IN_PROGRESS, []));
        // Une modification abandonnée peut être proposée de nouveau (nouvelle approbation).
        $this->assertSame('', Rules::transitionError(Rules::STATUS_ABANDONED, Rules::STATUS_PROPOSED, []));
        $this->assertSame(
            Rules::ERROR_TRANSITION,
            Rules::transitionError(Rules::STATUS_ABANDONED, Rules::STATUS_DONE, [])
        );
    }

    public function testDoneRequiresEveryTaskClosedOrJustified(): void
    {
        $open = ['status' => Rules::TASK_OPEN, 'justification' => ''];
        $done = ['status' => Rules::TASK_DONE, 'justification' => ''];
        $justified = ['status' => Rules::TASK_JUSTIFIED, 'justification' => 'Aucun risque touché'];
        $unjustified = ['status' => Rules::TASK_JUSTIFIED, 'justification' => '  '];

        $this->assertSame(
            Rules::ERROR_TASKS_OPEN,
            Rules::transitionError(Rules::STATUS_IN_PROGRESS, Rules::STATUS_DONE, [$done, $open])
        );
        $this->assertSame(
            Rules::ERROR_TASKS_OPEN,
            Rules::transitionError(Rules::STATUS_IN_PROGRESS, Rules::STATUS_DONE, [$unjustified])
        );
        $this->assertSame(
            '',
            Rules::transitionError(Rules::STATUS_IN_PROGRESS, Rules::STATUS_DONE, [$done, $justified])
        );
        $this->assertTrue(Rules::tasksClosed([]));
        $this->assertFalse(Rules::taskClosed($unjustified));
    }

    public function testASetAsideTaskMustBeJustified(): void
    {
        $this->assertSame(Rules::ERROR_JUSTIFICATION, Rules::taskError(Rules::TASK_JUSTIFIED, ''));
        $this->assertSame(Rules::ERROR_JUSTIFICATION, Rules::taskError(Rules::TASK_JUSTIFIED, null));
        $this->assertSame('', Rules::taskError(Rules::TASK_JUSTIFIED, 'Périmètre inchangé'));
        $this->assertSame('', Rules::taskError(Rules::TASK_OPEN, ''));
    }

    public function testApproval(): void
    {
        $this->assertSame('', Rules::approvalError(Rules::STATUS_PROPOSED, 7, 3, []));
        // Le demandeur n'approuve jamais sa propre modification.
        $this->assertSame(Rules::ERROR_SELF_APPROVAL, Rules::approvalError(Rules::STATUS_PROPOSED, 3, 3, []));
        $this->assertSame(Rules::ERROR_SELF_APPROVAL, Rules::approvalError(Rules::STATUS_PROPOSED, 0, 3, []));
        // Approbateurs réglés : eux seuls.
        $this->assertSame(Rules::ERROR_NOT_APPROVER, Rules::approvalError(Rules::STATUS_PROPOSED, 7, 3, [8, 9]));
        $this->assertSame('', Rules::approvalError(Rules::STATUS_PROPOSED, 9, 3, [8, 9]));
        $this->assertSame(Rules::ERROR_SELF_APPROVAL, Rules::approvalError(Rules::STATUS_PROPOSED, 9, 9, [9]));
        // Seule une modification proposée s'approuve.
        $this->assertSame(Rules::ERROR_NOT_PROPOSED, Rules::approvalError(Rules::STATUS_APPROVED, 9, 3, []));
        $this->assertSame(Rules::ERROR_REJECTION_REASON, Rules::rejectionError(' '));
        $this->assertSame('', Rules::rejectionError('Budget non disponible cette année'));
    }

    public function testReviewAfterImplementationOnlyOnceDone(): void
    {
        $this->assertSame(
            Rules::ERROR_REVIEW_TOO_EARLY,
            Rules::reviewError(Rules::STATUS_IN_PROGRESS, '2026-06-01', '')
        );
        $this->assertSame(Rules::ERROR_REVIEW_TOO_EARLY, Rules::reviewError(Rules::STATUS_APPROVED, null, 'Bilan'));
        $this->assertSame('', Rules::reviewError(Rules::STATUS_IN_PROGRESS, null, ' '));
        $this->assertSame('', Rules::reviewError(Rules::STATUS_DONE, '2026-06-01', 'Objectif atteint'));
    }

    public function testOverdueOnlyWhileOpen(): void
    {
        $this->assertTrue(Rules::isOverdue('2026-06-14', Rules::STATUS_APPROVED, self::TODAY));
        $this->assertFalse(Rules::isOverdue('2026-06-15', Rules::STATUS_APPROVED, self::TODAY));
        $this->assertFalse(Rules::isOverdue('2026-06-14', Rules::STATUS_DONE, self::TODAY));
        $this->assertFalse(Rules::isOverdue(null, Rules::STATUS_PROPOSED, self::TODAY));
    }

    public function testImpactAreas(): void
    {
        $this->assertSame(Rules::AREAS, Rules::areasWithoutTask([]));
        $left = Rules::areasWithoutTask([Rules::AREA_RISKS, Rules::AREA_OTHER]);
        $this->assertNotContains(Rules::AREA_RISKS, $left);
        // « Autre » reste toujours proposé : plusieurs tâches libres sont possibles.
        $this->assertContains(Rules::AREA_OTHER, $left);
        $this->assertSame(
            [Rules::AREA_SOA, Rules::AREA_OTHER],
            Rules::areasToCreate(['soa', 'risks', 'soa', 'inconnu', 7, 'other'], [Rules::AREA_RISKS])
        );
    }

    public function testSummaryForTheEvidence(): void
    {
        $start = Rules::evidenceStart(self::TODAY);
        $this->assertSame('2025-06-15', $start);
        $changes = [
            // Réalisée dans la fenêtre, analyse complète, revue.
            [
                'id' => 1, 'status' => 'done', 'date_creation' => '2026-01-10 09:00:00',
                'date_done' => '2026-03-01', 'date_review' => '2026-05-01',
            ],
            // Réalisée sans analyse d'impact.
            [
                'id' => 2, 'status' => 'done', 'date_creation' => '2026-02-01 09:00:00',
                'date_done' => '2026-02-20', 'date_review' => null,
            ],
            // En cours, en retard, une tâche ouverte.
            [
                'id' => 3, 'status' => 'in_progress',
                'date_creation' => '2026-04-01 09:00:00', 'date_planned' => '2026-05-01',
            ],
            // Ancienne et close : hors de la fenêtre.
            ['id' => 4, 'status' => 'done', 'date_creation' => '2024-01-01 09:00:00', 'date_done' => '2024-03-01'],
            // Abandonnée dans la fenêtre.
            ['id' => 5, 'status' => 'abandoned', 'date_creation' => '2026-05-20 09:00:00'],
            // Ouverte mais ancienne : comptée.
            [
                'id' => 6, 'status' => 'proposed',
                'date_creation' => '2024-05-01 09:00:00', 'date_planned' => '2099-01-01',
            ],
        ];
        $tasks = [
            1 => [['status' => 'done'], ['status' => 'justified', 'justification' => 'SoA inchangée']],
            3 => [['status' => 'open'], ['status' => 'done']],
        ];
        $summary = Rules::summarize($changes, $tasks, $start, self::TODAY);
        $this->assertSame(5, $summary['total']);
        $this->assertSame(2, $summary['open']);
        $this->assertSame(1, $summary['overdue']);
        $this->assertSame(2, $summary['done']);
        $this->assertSame(1, $summary['done_complete']);
        $this->assertSame(50, $summary['complete_rate']);
        $this->assertSame(1, $summary['reviewed']);
        $this->assertSame(1, $summary['abandoned']);
        $this->assertSame(1, $summary['open_tasks']);
        $this->assertNull(Rules::summarize([], [], $start, self::TODAY)['complete_rate']);
    }

    public function testApproversAreSanitised(): void
    {
        $this->assertSame([4, 9], IsmsChangeConfig::sanitize(['4', 'x', 9, -2, 4, 0, null]));
        $this->assertCount(IsmsChangeConfig::MAX_APPROVERS, IsmsChangeConfig::sanitize(range(1, 50)));
    }
}
