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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Energy;

use GlpiPlugin\Grcmanager\Services\Energy\EnergyActionRules as ActionRules;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyIndicatorRules as IndicatorRules;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyUseRules as UseRules;
use GlpiPlugin\Grcmanager\Services\Energy\Iso50001ClauseCatalog as Catalog;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1812 : règles de la rubrique « Énergie (ISO 50001) » : usages (listes fermées, revue,
 * état, erreurs), indicateurs (période de référence, écart à la référence), plans d'action (statut,
 * état, gains), catalogue des exigences (numéros, regroupement, conversion en TJ, directive).
 */
final class EnergyRulesTest extends TestCase
{
    private const TODAY = '2026-03-10';

    public function testEnergyUseNormalisation(): void
    {
        $this->assertSame(UseRules::ENERGY_GAS, UseRules::energy('natural_gas'));
        $this->assertSame(UseRules::ENERGY_OTHER, UseRules::energy('coal'));
        $this->assertSame(UseRules::USE_IT, UseRules::useCategory('it'));
        $this->assertSame(UseRules::USE_OTHER, UseRules::useCategory(null));
        $this->assertSame(UseRules::REASON_BOTH, UseRules::reason('both'));
        $this->assertSame(UseRules::REASON_NONE, UseRules::reason('odd'));
        $this->assertSame(UseRules::DEFAULT_REVIEW_MONTHS, UseRules::reviewMonths(''));
        $this->assertSame(UseRules::MAX_REVIEW_MONTHS, UseRules::reviewMonths('99'));
        $this->assertSame(6, UseRules::reviewMonths('6'));
        $this->assertNull(UseRules::nextReview(null, 12));
        $this->assertSame('2027-01-31', UseRules::nextReview('2026-01-31', 12));
    }

    public function testEnergyUseStateAndErrors(): void
    {
        $this->assertSame(UseRules::STATE_NOT_SIGNIFICANT, UseRules::state(['is_significant' => 0], self::TODAY));
        $this->assertSame(UseRules::STATE_NEVER_REVIEWED, UseRules::state(['is_significant' => 1], self::TODAY));
        $this->assertSame(UseRules::STATE_REVIEW_OVERDUE, UseRules::state([
            'is_significant' => 1, 'last_review_date' => '2025-01-01', 'review_months' => 12,
        ], self::TODAY));
        $this->assertSame(UseRules::STATE_REVIEWED, UseRules::state([
            'is_significant' => 1, 'last_review_date' => '2025-06-01', 'review_months' => 12,
        ], self::TODAY));

        $this->assertSame('', UseRules::error(['annual_consumption' => '1 250,5'], self::TODAY));
        $this->assertSame(UseRules::ERROR_NEGATIVE, UseRules::error(['annual_consumption' => '-1'], self::TODAY));
        $this->assertSame(UseRules::ERROR_OUT_OF_RANGE, UseRules::error(['annual_consumption' => '1e13'], self::TODAY));
        $this->assertSame(
            UseRules::ERROR_REVIEW_FUTURE,
            UseRules::error(['last_review_date' => '2026-03-11'], self::TODAY)
        );
        $this->assertSame(
            UseRules::ERROR_SIGNIFICANT_WITHOUT_REASON,
            UseRules::error(['is_significant' => 1], self::TODAY)
        );
        $this->assertSame(
            '',
            UseRules::error(['is_significant' => 1, 'significance_reason' => 'potential'], self::TODAY)
        );
        foreach ([UseRules::STATE_REVIEW_OVERDUE, UseRules::STATE_REVIEWED, 'odd'] as $state) {
            $this->assertArrayHasKey('color', UseRules::stateStyle($state));
        }
    }

    public function testIndicatorBaselinePeriodAndChange(): void
    {
        $this->assertSame('', IndicatorRules::error([
            'baseline_start' => '2025-01-01', 'baseline_end' => '2025-12-31', 'baseline_value' => '1200',
        ], self::TODAY));
        $this->assertSame(IndicatorRules::ERROR_BASELINE_PERIOD, IndicatorRules::error([
            'baseline_start' => '2025-12-31', 'baseline_end' => '2025-01-01',
        ], self::TODAY));
        $this->assertSame(IndicatorRules::ERROR_BASELINE_FUTURE, IndicatorRules::error([
            'baseline_start' => '2026-01-01', 'baseline_end' => '2026-12-31',
        ], self::TODAY));
        $this->assertSame(
            IndicatorRules::ERROR_BASELINE_FUTURE,
            IndicatorRules::error(['baseline_start' => '2026-04-01'], self::TODAY)
        );
        // Les erreurs des indicateurs environnementaux passent d'abord.
        $this->assertNotSame('', IndicatorRules::error(['last_value' => '10'], self::TODAY));

        $this->assertSame(-10, IndicatorRules::changeFromBaseline(['baseline_value' => '1000', 'last_value' => '900']));
        $this->assertSame(25, IndicatorRules::changeFromBaseline(['baseline_value' => '80', 'last_value' => '100']));
        $this->assertNull(IndicatorRules::changeFromBaseline(['baseline_value' => '0', 'last_value' => '100']));
        $this->assertNull(IndicatorRules::changeFromBaseline(['last_value' => '100']));
    }

    public function testActionStatusStateAndErrors(): void
    {
        $this->assertSame(TreatmentPlanRules::STATUS_DONE, ActionRules::status('done'));
        $this->assertSame(TreatmentPlanRules::STATUS_PLANNED, ActionRules::status('closed'));
        $this->assertSame(ActionRules::STATE_PLANNED, ActionRules::state(['due_date' => '2026-03-10'], self::TODAY));
        $this->assertSame(ActionRules::STATE_OVERDUE, ActionRules::state([
            'status' => 'in_progress', 'due_date' => '2026-03-09',
        ], self::TODAY));
        $this->assertSame(ActionRules::STATE_DONE_TO_VERIFY, ActionRules::state([
            'status' => 'done', 'due_date' => '2026-01-01',
        ], self::TODAY));
        $this->assertSame(ActionRules::STATE_VERIFIED, ActionRules::state([
            'status' => 'done', 'verified_savings' => '0',
        ], self::TODAY));
        $this->assertSame('', ActionRules::error(['expected_savings' => '12 000', 'verified_savings' => '']));
        $this->assertSame(ActionRules::ERROR_NEGATIVE, ActionRules::error(['verified_savings' => '-5']));
        $this->assertSame(ActionRules::ERROR_OUT_OF_RANGE, ActionRules::error(['expected_savings' => '1e13']));
        $this->assertSame('red', ActionRules::stateStyle(ActionRules::STATE_OVERDUE)['color']);
    }

    public function testClauseCatalog(): void
    {
        $this->assertCount(29, Catalog::SUBCLAUSES);
        $grouped = Catalog::grouped();
        $this->assertSame(Catalog::CLAUSES, array_map('strval', array_keys($grouped)));
        $this->assertSame(['6.1', '6.2', '6.3', '6.4', '6.5', '6.6'], $grouped['6']);
        $this->assertSame(['10.1', '10.2'], $grouped['10']);
        foreach (Catalog::SUBCLAUSES as $code => $row) {
            $this->assertStringStartsWith($row['clause'] . '.', (string) $code);
        }
        // 85 TJ = 23 611 111 kWh environ.
        $this->assertEqualsWithDelta(85.0, Catalog::kwhToTj(23611111.0), 0.05);
        $this->assertSame(85, Catalog::EU_EMS_THRESHOLD_TJ);
        $this->assertSame('2027-10-11', Catalog::EU_EMS_DEADLINE);
        $this->assertStringStartsWith('https://eur-lex.europa.eu/', Catalog::EU_DIRECTIVE_URL);
    }
}
