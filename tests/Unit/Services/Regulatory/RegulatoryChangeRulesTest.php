<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Regulatory;

use GlpiPlugin\Grcmanager\Services\Regulatory\RegulatoryChangeRules as Rules;
use PHPUnit\Framework\TestCase;

/** Issue #1869 : décisions, clôture, délai et synthèse de la veille réglementaire. */
final class RegulatoryChangeRulesTest extends TestCase
{
    private const OPEN = [['status' => Rules::TASK_OPEN]];
    private const DONE = [['status' => Rules::TASK_DONE], ['status' => Rules::TASK_JUSTIFIED]];

    public function testUnknownValuesFallBackToTheSafeOne(): void
    {
        self::assertSame(Rules::STATUS_TO_QUALIFY, Rules::status('x'));
        self::assertSame(Rules::NATURE_OTHER, Rules::nature(null));
        self::assertSame(Rules::AREA_OTHER, Rules::area(['x']));
        self::assertSame(Rules::TASK_OPEN, Rules::taskStatus('x'));
        self::assertNull(Rules::date('2026-02-30'));
        self::assertSame('2026-02-28', Rules::date('2026-02-28 10:00:00'));
        foreach (Rules::STATUSES as $status) {
            self::assertStringStartsWith('ti-', Rules::statusStyle($status)['icon']);
        }
        foreach (Rules::TASK_STATUSES as $status) {
            self::assertStringStartsWith('ti-', Rules::taskStatusStyle($status)['icon']);
        }
    }

    public function testQualificationNeedsAnImpactOrAReason(): void
    {
        $new = Rules::STATUS_TO_QUALIFY;
        self::assertSame(Rules::ERROR_IMPACT, Rules::qualifyError($new, true, ' ', 'x', []));
        self::assertSame('', Rules::qualifyError($new, true, 'impact', '', []));
        self::assertSame(Rules::ERROR_REASON, Rules::qualifyError($new, false, 'x', ' ', []));
        self::assertSame('', Rules::qualifyError($new, false, '', 'motif', []));
        $applicable = Rules::STATUS_APPLICABLE;
        self::assertSame(Rules::ERROR_TASKS_OPEN, Rules::qualifyError($applicable, false, '', 'motif', self::OPEN));
        self::assertSame('', Rules::qualifyError($applicable, false, '', 'motif', self::DONE));
        self::assertSame(Rules::ERROR_CLOSED, Rules::qualifyError(Rules::STATUS_CLOSED, true, 'x', 'x', []));
    }

    public function testTheTextOfADecisionCannotBeErased(): void
    {
        self::assertSame('', Rules::textError(Rules::STATUS_TO_QUALIFY, '', ''));
        self::assertSame(Rules::ERROR_IMPACT, Rules::textError(Rules::STATUS_CLOSED, '', 'x'));
        self::assertSame(Rules::ERROR_REASON, Rules::textError(Rules::STATUS_NOT_APPLICABLE, 'x', ''));
    }

    public function testClosureNeedsClosedActionsOrAComment(): void
    {
        $applicable = Rules::STATUS_APPLICABLE;
        self::assertSame(
            Rules::ERROR_NOT_APPLICABLE_YET,
            Rules::closeError(Rules::STATUS_TO_QUALIFY, self::DONE, 'x')
        );
        self::assertSame(Rules::ERROR_TASKS_OPEN, Rules::closeError($applicable, self::OPEN, 'x'));
        self::assertSame(Rules::ERROR_CLOSING_COMMENT, Rules::closeError($applicable, [], ' '));
        self::assertSame('', Rules::closeError($applicable, [], 'rien a faire'));
        self::assertSame('', Rules::closeError($applicable, self::DONE, ''));
        self::assertSame(Rules::ERROR_JUSTIFICATION, Rules::taskError(Rules::TASK_JUSTIFIED, ' '));
        self::assertSame('', Rules::taskError(Rules::TASK_DONE, ''));
    }

    public function testQualificationDelay(): void
    {
        self::assertSame('2026-02-09', Rules::qualifyBy('2026-01-10', 30));
        self::assertNull(Rules::qualifyBy('2026-01-10', 0));
        self::assertTrue(Rules::isOverdue('2026-01-10', Rules::STATUS_TO_QUALIFY, '2026-01-11'));
        self::assertFalse(Rules::isOverdue('2026-01-10', Rules::STATUS_TO_QUALIFY, '2026-01-10'));
        self::assertFalse(Rules::isOverdue('2026-01-10', Rules::STATUS_APPLICABLE, '2026-01-11'));
        self::assertFalse(Rules::isOverdue(null, Rules::STATUS_TO_QUALIFY, '2026-01-11'));
    }

    public function testSummary(): void
    {
        $row = static fn (int $id, string $status, ?string $limit, ?string $qualified, string $created): array => [
            'id' => $id, 'status' => $status, 'date_qualify_by' => $limit, 'date_qualification' => $qualified,
            'date_creation' => $created . ' 08:00:00',
        ];
        $summary = Rules::summarize([
            $row(1, Rules::STATUS_APPLICABLE, '2026-03-01', '2026-03-01 23:00:00', '2026-02-01'),
            $row(2, Rules::STATUS_NOT_APPLICABLE, '2026-03-01', '2026-03-02 00:10:00', '2026-02-01'),
            $row(3, Rules::STATUS_TO_QUALIFY, '2026-05-01', null, '2026-04-01'),
            // En attente depuis longtemps : comptée en retard, mais hors des évolutions de la période.
            $row(4, Rules::STATUS_TO_QUALIFY, '2024-05-01', null, '2024-04-01'),
            // Délai non dépassé : pas encore mesurée.
            $row(5, Rules::STATUS_TO_QUALIFY, '2026-07-01', null, '2026-06-01'),
            $row(6, Rules::STATUS_CLOSED, null, '2026-02-02 00:00:00', '2026-02-01'),
        ], [
            1 => [
                ['status' => Rules::TASK_OPEN, 'date_due' => '2026-04-01'],
                ['status' => Rules::TASK_OPEN, 'date_due' => null], ['status' => Rules::TASK_DONE],
            ],
            6 => self::OPEN,
        ], '2026-01-01', '2026-06-10');
        self::assertSame([
            'total' => 5, 'qualified' => 3, 'applicable' => 2, 'not_applicable' => 1, 'on_time_rate' => 33,
            'to_qualify' => 3, 'overdue' => 2, 'in_progress' => 1, 'open_tasks' => 2, 'late_tasks' => 1,
        ], $summary);
        self::assertNull(Rules::summarize([], [], '2026-01-01', '2026-06-10')['on_time_rate']);
    }

    public function testListsReceivedFromAFormAreFiltered(): void
    {
        self::assertSame(['nis2'], Rules::frameworks(['nis2', 'x', ['y'], 'nis2'], ['nis2', 'dora']));
        self::assertSame(['dora'], Rules::frameworks('["dora"]', ['nis2', 'dora']));
        self::assertSame([], Rules::frameworks('pas du json', ['nis2']));
        self::assertSame([3, 5], Rules::ids(['3', 'x', '-1', '3', 5, '']));
        self::assertSame([], Rules::ids(''));
    }
}
