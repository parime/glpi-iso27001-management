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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Standard;

use GlpiPlugin\Grcmanager\Services\Compliance\ComplianceObligationRules;
use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Clause\IsmsClauseCatalog;
use GlpiPlugin\Grcmanager\Services\Cra\CraRules;
use GlpiPlugin\Grcmanager\Services\Standard\Iso37301Catalog;
use GlpiPlugin\Grcmanager\Services\Standard\RequirementAssessmentRules as Rules;
use PHPUnit\Framework\TestCase;

/** Issue #1880 : catalogue ISO 37301, règles de l'évaluation d'une norme, manques d'une obligation. */
final class RequirementAssessmentRulesTest extends TestCase
{
    private const CODES = ['4.1', '4.2', '10.1', '10.2'];

    public function testCatalogueHasTheVerifiedNumbersAndKnownReferences(): void
    {
        $requirements = Iso37301Catalog::requirements();
        $codes = array_map('strval', array_keys($requirements));
        self::assertCount(42, $codes);
        self::assertSame([4, 5, 6, 7, 8, 9, 10], array_keys(Rules::grouped($codes)));
        foreach (['4.5', '4.6', '5.1.3', '7.2.2', '8.3', '8.4', '9.1.5', '10.2'] as $own) {
            self::assertContains($own, $codes);
        }
        foreach ($requirements as $code => $row) {
            foreach ($row['annex_a'] as $control) {
                self::assertArrayHasKey($control, ControlCatalogDefaults::CONTROLS, (string) $code);
            }
            foreach ($row['isms'] as $clause) {
                self::assertTrue(
                    isset(IsmsClauseCatalog::SUBCLAUSES[$clause]),
                    $code . ' : ' . $clause
                );
            }
            foreach ($row['gdpr'] as $article) {
                self::assertContains($article, ['5', '24', '30', '35', '37', '38', '39']);
            }
        }
        self::assertStringStartsWith('https://www.din.de/', Iso37301Catalog::sourceUrl());
    }

    public function testStatusesAreThoseWhoseLabelsAreShared(): void
    {
        self::assertSame(CraRules::STATUSES, Rules::STATUSES);
        self::assertSame(Rules::NOT_ASSESSED, Rules::status('other'));
        self::assertSame(Rules::NOT_ASSESSED, Rules::status(['compliant']));
        self::assertSame(Rules::PARTIAL, Rules::status('partial'));
    }

    public function testCheckRefusesUnknownValuesAndUnjustifiedExclusions(): void
    {
        self::assertNull(Rules::check(self::CODES, '4.1', 'compliant', ''));
        self::assertNull(Rules::check(self::CODES, '4.1', 'not_applicable', 'Hors du champ'));
        self::assertSame(Rules::ERROR_CODE, Rules::check(self::CODES, '9.9', 'compliant', ''));
        self::assertSame(Rules::ERROR_CODE, Rules::check(self::CODES, ['4.1'], 'compliant', ''));
        self::assertSame(Rules::ERROR_STATUS, Rules::check(self::CODES, '4.1', 'done', ''));
        self::assertSame(Rules::ERROR_STATUS, Rules::check(self::CODES, '4.1', null, ''));
        self::assertSame(Rules::ERROR_JUSTIFICATION, Rules::check(self::CODES, '4.1', 'not_applicable', '  '));
    }

    public function testCommentIsTrimmedAndBounded(): void
    {
        self::assertSame('note', Rules::comment("  note\n"));
        self::assertSame('', Rules::comment(['note']));
        self::assertSame(Rules::MAX_COMMENT, mb_strlen(Rules::comment(str_repeat('é', Rules::MAX_COMMENT + 5))));
    }

    public function testSummaryCountsApplicableRequirementsOnly(): void
    {
        $summary = Rules::summary(self::CODES, [
            '4.1'  => ['status' => 'compliant', 'documents_id' => 3],
            '4.2'  => ['status' => 'partial'],
            '10.1' => ['status' => 'not_applicable', 'documents_id' => 4],
            '99'   => ['status' => 'compliant', 'documents_id' => 5],
        ]);
        self::assertSame(4, $summary['total']);
        self::assertSame(3, $summary['applicable']);
        self::assertSame(3, $summary['assessed']);
        self::assertSame(1, $summary['proven']);
        self::assertSame(50, $summary['rate']);
        self::assertSame(1, $summary['counts'][Rules::NOT_ASSESSED]);
        self::assertSame(0, Rules::summary(self::CODES, [])['rate']);
        $excluded = array_fill_keys(self::CODES, ['status' => 'not_applicable']);
        self::assertNull(Rules::summary(self::CODES, $excluded)['rate']);
    }

    public function testObligationGaps(): void
    {
        self::assertSame(['owner', 'not_assessed', 'risk', 'control'], ComplianceObligationRules::gaps([], true));
        self::assertSame(['owner', 'not_assessed', 'control'], ComplianceObligationRules::gaps([], false));
        $complete = [
            'users_id' => 2, 'compliance_status' => 'compliant', 'plugin_grcmanager_risks_id' => 5,
            'plugin_grcmanager_controls_id' => 0, 'compliance_control' => 'Revue mensuelle',
        ];
        self::assertSame([], ComplianceObligationRules::gaps($complete, true));
        self::assertSame(
            ['non_compliant'],
            ComplianceObligationRules::gaps(['compliance_status' => 'non_compliant'] + $complete, true)
        );
        self::assertSame(
            [],
            ComplianceObligationRules::gaps(
                ['compliance_control' => ' ', 'plugin_grcmanager_controls_id' => 7] + $complete,
                true
            )
        );
        self::assertSame(['control'], ComplianceObligationRules::gaps(['compliance_control' => ' '] + $complete, true));
    }
}
