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

namespace GlpiPlugin\Grcmanager\Tests\Services\Risk;

use GlpiPlugin\Grcmanager\Services\Risk\TreatmentItemRules;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1200 : état d'un projet GLPI, d'une politique ou d'une procédure recopié dans le statut
 * de l'action du plan de traitement qui s'appuie dessus.
 */
final class TreatmentItemRulesTest extends TestCase
{
    private const TODAY = '2026-06-15';

    public function testKindsAndItemtypes(): void
    {
        self::assertSame('Project', TreatmentItemRules::itemtypeForKind(TreatmentItemRules::KIND_PROJECT));
        $policy = 'GlpiPlugin\\Grcmanager\\Policy';
        self::assertSame($policy, TreatmentItemRules::itemtypeForKind(TreatmentItemRules::KIND_POLICY));
        self::assertSame($policy, TreatmentItemRules::itemtypeForKind(TreatmentItemRules::KIND_PROCEDURE));
        self::assertTrue(TreatmentItemRules::isKind('project'));
        self::assertFalse(TreatmentItemRules::isKind('ticket'));
        self::assertFalse(TreatmentItemRules::isKind(null));
        self::assertTrue(TreatmentItemRules::isItemtype('Project'));
        self::assertFalse(TreatmentItemRules::isItemtype('Computer'));
    }

    public function testKindOfATextDependsOnItsCategory(): void
    {
        self::assertSame('project', TreatmentItemRules::kindFor('Project', 'operating_procedure'));
        self::assertSame('policy', TreatmentItemRules::kindFor('GlpiPlugin\\Grcmanager\\Policy', ''));
        self::assertSame('policy', TreatmentItemRules::kindFor('GlpiPlugin\\Grcmanager\\Policy', 'policy'));
        self::assertSame(
            'operating_procedure',
            TreatmentItemRules::kindFor('GlpiPlugin\\Grcmanager\\Policy', 'operating_procedure')
        );
        self::assertTrue(TreatmentItemRules::kindMatchesCategory('policy', ''));
        self::assertTrue(TreatmentItemRules::kindMatchesCategory('operating_procedure', 'operating_procedure'));
        self::assertFalse(TreatmentItemRules::kindMatchesCategory('policy', 'operating_procedure'));
        self::assertFalse(TreatmentItemRules::kindMatchesCategory('operating_procedure', 'policy'));
    }

    public function testProjectStatus(): void
    {
        self::assertSame(TreatmentPlanRules::STATUS_PLANNED, TreatmentItemRules::statusFromProject(0, false));
        self::assertSame(TreatmentPlanRules::STATUS_IN_PROGRESS, TreatmentItemRules::statusFromProject(1, false));
        self::assertSame(TreatmentPlanRules::STATUS_IN_PROGRESS, TreatmentItemRules::statusFromProject(99, false));
        self::assertSame(TreatmentPlanRules::STATUS_DONE, TreatmentItemRules::statusFromProject(100, false));
        self::assertSame(TreatmentPlanRules::STATUS_DONE, TreatmentItemRules::statusFromProject(40, true));
    }

    public function testPolicyStatus(): void
    {
        self::assertSame(TreatmentPlanRules::STATUS_DONE, TreatmentItemRules::statusFromPolicy('approved'));
        self::assertSame(TreatmentPlanRules::STATUS_IN_PROGRESS, TreatmentItemRules::statusFromPolicy('draft'));
        self::assertSame(TreatmentPlanRules::STATUS_PLANNED, TreatmentItemRules::statusFromPolicy('archived'));
        self::assertSame(TreatmentPlanRules::STATUS_PLANNED, TreatmentItemRules::statusFromPolicy(''));
    }

    public function testReviewDueOnlyForAnApprovedTextWithAPastReviewDate(): void
    {
        self::assertTrue(TreatmentItemRules::isReviewDue('approved', '2026-06-14', self::TODAY));
        self::assertFalse(TreatmentItemRules::isReviewDue('approved', '2026-06-15', self::TODAY));
        self::assertFalse(TreatmentItemRules::isReviewDue('approved', null, self::TODAY));
        self::assertFalse(TreatmentItemRules::isReviewDue('approved', '', self::TODAY));
        self::assertFalse(TreatmentItemRules::isReviewDue('draft', '2026-01-01', self::TODAY));
        self::assertFalse(TreatmentItemRules::isReviewDue('archived', '2026-01-01', self::TODAY));
    }

    public function testProjectMirrorTakesTheRealEndDateThenToday(): void
    {
        self::assertSame(
            ['status' => 'done', 'completion_date' => '2026-05-02'],
            TreatmentItemRules::mirrorProject(100, false, '2026-05-02 17:30:00', self::TODAY)
        );
        self::assertSame(
            ['status' => 'done', 'completion_date' => self::TODAY],
            TreatmentItemRules::mirrorProject(50, true, null, self::TODAY)
        );
        self::assertSame(
            ['status' => 'in_progress', 'completion_date' => null],
            TreatmentItemRules::mirrorProject(50, false, '2026-05-02', self::TODAY)
        );
        self::assertSame(
            ['status' => 'planned', 'completion_date' => null],
            TreatmentItemRules::mirrorProject(0, false, null, self::TODAY)
        );
    }

    public function testPolicyMirrorTakesTheApprovalDateThenToday(): void
    {
        self::assertSame(
            ['status' => 'done', 'completion_date' => '2026-02-01'],
            TreatmentItemRules::mirrorPolicy('approved', '2026-02-01', self::TODAY)
        );
        self::assertSame(
            ['status' => 'done', 'completion_date' => self::TODAY],
            TreatmentItemRules::mirrorPolicy('approved', '0000-00-00', self::TODAY)
        );
        self::assertSame(
            ['status' => 'in_progress', 'completion_date' => null],
            TreatmentItemRules::mirrorPolicy('draft', '2026-02-01', self::TODAY)
        );
        self::assertSame(
            ['status' => 'planned', 'completion_date' => null],
            TreatmentItemRules::mirrorPolicy('archived', '2026-02-01', self::TODAY)
        );
    }

    public function testMissingItemKeepsTheLastKnownStatus(): void
    {
        self::assertSame(
            ['status' => 'in_progress', 'completion_date' => null],
            TreatmentItemRules::mirrorMissing(['status' => 'in_progress', 'completion_date' => null])
        );
        self::assertSame(
            ['status' => 'done', 'completion_date' => '2026-01-10'],
            TreatmentItemRules::mirrorMissing(['status' => 'done', 'completion_date' => '2026-01-10'])
        );
        self::assertSame(
            ['status' => 'planned', 'completion_date' => null],
            TreatmentItemRules::mirrorMissing(['status' => 'bogus'])
        );
    }

    public function testDateOrNull(): void
    {
        self::assertNull(TreatmentItemRules::dateOrNull(null));
        self::assertNull(TreatmentItemRules::dateOrNull(''));
        self::assertNull(TreatmentItemRules::dateOrNull('0000-00-00 00:00:00'));
        self::assertSame('2026-03-04', TreatmentItemRules::dateOrNull('2026-03-04 08:00:00'));
    }
}
