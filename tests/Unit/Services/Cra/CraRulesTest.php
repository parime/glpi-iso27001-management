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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Cra;

use GlpiPlugin\Grcmanager\Services\Cra\CraRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1809 : règles de l'évaluation de l'Annexe I du Cyber Resilience Act (statuts, refus, taux,
 * échéances). Aucun libellé traduit comparé.
 */
final class CraRulesTest extends TestCase
{
    public function testStatusesAreSanitized(): void
    {
        self::assertSame(CraRules::STATUS_PARTIAL, CraRules::sanitizeStatus('partial'));
        self::assertSame(CraRules::STATUS_NOT_ASSESSED, CraRules::sanitizeStatus('done'));
        self::assertSame(CraRules::STATUS_NOT_ASSESSED, CraRules::sanitizeStatus(['compliant']));
    }

    public function testNotApplicableNeedsAJustificationAndAnOptionalRequirement(): void
    {
        self::assertNull(CraRules::check('II.1', 'compliant', ''));
        self::assertNull(CraRules::check('I.2.g', 'not_applicable', 'Aucune donnée personnelle traitée.'));
        self::assertSame(CraRules::ERROR_JUSTIFICATION, CraRules::check('I.2.g', 'not_applicable', '  '));
        self::assertSame(CraRules::ERROR_NOT_APPLICABLE, CraRules::check('II.1', 'not_applicable', 'Raison'));
        self::assertSame(CraRules::ERROR_NOT_APPLICABLE, CraRules::check('I.1', 'not_applicable', 'Raison'));
        self::assertSame(CraRules::ERROR_STATUS, CraRules::check('II.1', 'done', ''));
        self::assertSame(CraRules::ERROR_STATUS, CraRules::check('II.1', ['compliant'], ''));
    }

    public function testSummaryCountsEveryRequirementAndHalvesPartialOnes(): void
    {
        $empty = CraRules::summary([]);
        self::assertSame(22, $empty['total']);
        self::assertSame(0, $empty['assessed']);
        self::assertSame(22, $empty['counts'][CraRules::STATUS_NOT_ASSESSED]);
        self::assertSame(0.0, $empty['rate']);

        $summary = CraRules::summary([
            'I.1'   => ['status' => 'compliant', 'documents_id' => 4],
            'II.1'  => ['status' => 'compliant', 'documents_id' => 0],
            'II.2'  => ['status' => 'partial'],
            'I.2.g' => ['status' => 'not_applicable', 'documents_id' => 9],
            'I.2.m' => ['status' => 'non_compliant'],
            'II.99' => ['status' => 'compliant'],
        ]);
        self::assertSame(5, $summary['assessed']);
        self::assertSame(21, $summary['applicable']);
        self::assertSame(1, $summary['proven'], 'Une exigence non applicable ne compte pas comme prouvée.');
        self::assertSame(2, $summary['counts'][CraRules::STATUS_COMPLIANT]);
        self::assertSame(round(2.5 * 100 / 21, 1), $summary['rate']);
    }

    public function testEverythingNotApplicableGivesNoRate(): void
    {
        // Cas théorique (la partie II reste toujours applicable) : aucune division par zéro.
        $rows = [];
        foreach (\GlpiPlugin\Grcmanager\Services\Cra\CraCatalogDefaults::codes() as $code) {
            $rows[$code] = ['status' => 'not_applicable'];
        }
        self::assertNull(CraRules::summary($rows)['rate']);
    }

    public function testImplementationStatusForTheFrameworkAssessment(): void
    {
        self::assertSame('implemented', CraRules::implementationStatus(CraRules::STATUS_COMPLIANT));
        self::assertSame('in_progress', CraRules::implementationStatus(CraRules::STATUS_PARTIAL));
        self::assertSame('not_started', CraRules::implementationStatus(CraRules::STATUS_NON_COMPLIANT));
        self::assertSame('not_started', CraRules::implementationStatus(CraRules::STATUS_NOT_ASSESSED));
    }

    public function testDeadlinesStateAtAGivenDay(): void
    {
        $byKey = array_column(CraRules::deadlines('2026-12-24'), null, 'key');
        self::assertSame(['notified_bodies', 'reporting', 'application'], array_keys($byKey));
        self::assertSame(CraRules::DEADLINE_PASSED, $byKey['reporting']['state']);
        self::assertSame(0, $byKey['reporting']['days']);
        self::assertSame(CraRules::DEADLINE_UPCOMING, $byKey['application']['state']);
        self::assertSame(352, $byKey['application']['days']);

        $later = array_column(CraRules::deadlines('2027-09-01'), null, 'key');
        self::assertSame(CraRules::DEADLINE_SOON, $later['application']['state']);
        $before = array_column(CraRules::deadlines('2026-09-10'), null, 'key');
        self::assertSame(CraRules::DEADLINE_SOON, $before['reporting']['state']);
        self::assertSame(1, $before['reporting']['days']);
        $onTheDay = array_column(CraRules::deadlines('2026-09-11'), null, 'key');
        self::assertSame(CraRules::DEADLINE_PASSED, $onTheDay['reporting']['state']);
    }

    public function testSupportPeriodDatesAndPolicyAddress(): void
    {
        self::assertNull(CraRules::supportEnded(null, '2026-12-24'));
        self::assertNull(CraRules::supportEnded('31/12/2030', '2026-12-24'));
        self::assertTrue(CraRules::supportEnded('2026-12-23', '2026-12-24'));
        self::assertFalse(CraRules::supportEnded('2026-12-24', '2026-12-24'));
        self::assertSame('2030-12-31', CraRules::sanitizeDate(' 2030-12-31 '));
        self::assertNull(CraRules::sanitizeDate('2030-02-30'));
        self::assertNull(CraRules::sanitizeDate(''));
        self::assertTrue(CraRules::isPolicyUrl(''));
        self::assertTrue(CraRules::isPolicyUrl('https://example.com/security/cvd'));
        self::assertFalse(CraRules::isPolicyUrl('javascript:alert(1)'));
        self::assertFalse(CraRules::isPolicyUrl('https://example.com/"><script>'));
    }
}
