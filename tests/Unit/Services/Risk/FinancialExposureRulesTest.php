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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Risk;

use GlpiPlugin\Grcmanager\Services\Risk\FinancialExposureRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #541 : estimation financière prospective d'un risque (moyenne PERT x fréquence, avant et
 * après traitement) et retour sur investissement des actions chiffrées : règles de calcul, bornes et
 * valeurs absentes.
 */
final class FinancialExposureRulesTest extends TestCase
{
    public function testPertWeightsTheMostLikelyValue(): void
    {
        $this->assertSame(2000.0, Rules::pert(1000, 1500, 5000));
        $this->assertSame(100.0, Rules::pert(100, 100, 100));
    }

    public function testParsesNumbersAndRefusesWrongValues(): void
    {
        $this->assertSame([null, null], Rules::parseNumber('', Rules::AMOUNT_MAX));
        $this->assertSame([null, null], Rules::parseNumber('  ', Rules::AMOUNT_MAX));
        $this->assertSame([null, null], Rules::parseNumber(null, Rules::AMOUNT_MAX));
        $this->assertSame([25000.5, null], Rules::parseNumber('25 000,50', Rules::AMOUNT_MAX));
        $this->assertSame([0.5, null], Rules::parseNumber('0.5', Rules::FREQUENCY_MAX));
        $this->assertSame([0.0, null], Rules::parseNumber(0, Rules::AMOUNT_MAX));
        $this->assertSame([null, Rules::ERROR_NEGATIVE], Rules::parseNumber('-1', Rules::AMOUNT_MAX));
        $this->assertSame([null, Rules::ERROR_INVALID], Rules::parseNumber('abc', Rules::AMOUNT_MAX));
        $this->assertSame([null, Rules::ERROR_INVALID], Rules::parseNumber(['1'], Rules::AMOUNT_MAX));
        $this->assertSame([null, Rules::ERROR_TOO_LARGE], Rules::parseNumber('10001', Rules::FREQUENCY_MAX));
        $this->assertSame([null, Rules::ERROR_TOO_LARGE], Rules::parseNumber('1e13', Rules::AMOUNT_MAX));
    }

    public function testNoEstimateIsValidAndComputesNothing(): void
    {
        $normalized = Rules::normalize([]);
        $this->assertSame([], $normalized['errors']);
        $result = Rules::compute($normalized['values']);
        $this->assertNull($result['ale_before']);
        $this->assertNull($result['ale_after']);
        $this->assertNull($result['avoided']);
    }

    public function testAnnualLossBeforeAndAfterTreatment(): void
    {
        $values = [
            'financial_frequency'            => '0.5',
            'financial_loss_min'             => '1000',
            'financial_loss_likely'          => '1500',
            'financial_loss_max'             => '5000',
            'financial_residual_frequency'   => '0.1',
        ];
        $normalized = Rules::normalize($values);
        $this->assertSame([], $normalized['errors']);
        $result = Rules::compute($normalized['values']);
        $this->assertSame(2000.0, $result['per_event_before']);
        $this->assertSame(1000.0, $result['ale_before']);
        // Après traitement : la fourchette de perte vide reprend celle d'avant traitement.
        $this->assertSame(2000.0, $result['per_event_after']);
        $this->assertSame(200.0, $result['ale_after']);
        $this->assertSame(800.0, $result['avoided']);
    }

    public function testMissingMinimumAndMaximumTakeTheMostLikelyLoss(): void
    {
        $result = Rules::compute(['financial_frequency' => 2, 'financial_loss_likely' => 300]);
        $this->assertSame(['frequency' => 2.0, 'min' => 300.0, 'likely' => 300.0, 'max' => 300.0], $result['before']);
        $this->assertSame(600.0, $result['ale_before']);
        $this->assertNull($result['after'], 'sans valeur après traitement, rien n\'est estimé');
    }

    public function testResidualLossLowerThanTheInitialRangeKeepsAnOrderedRange(): void
    {
        $result = Rules::compute([
            'financial_frequency' => 1, 'financial_loss_min' => 1000, 'financial_loss_likely' => 2000,
            'financial_loss_max' => 3000, 'financial_residual_loss_likely' => 500,
        ]);
        $this->assertSame(['frequency' => 1.0, 'min' => 500.0, 'likely' => 500.0, 'max' => 3000.0], $result['after']);
    }

    public function testRefusesAnIncompleteOrUnorderedEstimate(): void
    {
        $this->assertSame(
            [Rules::ERROR_INCOMPLETE],
            Rules::normalize(['financial_loss_likely' => '100'])['errors']
        );
        $this->assertSame(
            [Rules::ERROR_ORDER],
            Rules::normalize([
                'financial_frequency' => 1, 'financial_loss_min' => 500, 'financial_loss_likely' => 100,
            ])['errors']
        );
        $this->assertSame(
            [Rules::ERROR_RESIDUAL_ORDER],
            Rules::normalize([
                'financial_frequency' => 1, 'financial_loss_likely' => 100,
                'financial_residual_loss_min' => 50, 'financial_residual_loss_max' => 20,
            ])['errors']
        );
        $this->assertSame(
            [Rules::ERROR_RESIDUAL_WITHOUT_ESTIMATE],
            Rules::normalize(['financial_residual_frequency' => '0.1'])['errors']
        );
        $this->assertSame(
            [Rules::ERROR_NEGATIVE],
            Rules::normalize(['financial_frequency' => '-2', 'financial_loss_likely' => 1])['errors']
        );
    }

    public function testActionReturnOnInvestment(): void
    {
        // Perte évitée de 800 par an, dont 50 % par une action qui coûte 200.
        $return = Rules::actionReturn(200.0, 800.0, 50.0);
        $this->assertSame(400.0, $return['avoided']);
        $this->assertSame(200.0, $return['net']);
        $this->assertSame(1.0, $return['rosi']);
        $this->assertSame(6.0, $return['payback_months']);

        // Action plus chère que ce qu'elle évite : retour négatif.
        $loss = Rules::actionReturn(1000.0, 800.0, 50.0);
        $this->assertSame(-0.6, $loss['rosi']);
        $this->assertSame(30.0, $loss['payback_months']);
    }

    public function testActionReturnWithMissingValues(): void
    {
        $this->assertSame(
            ['avoided' => null, 'net' => null, 'rosi' => null, 'payback_months' => null],
            Rules::actionReturn(200.0, 800.0, null)
        );
        $this->assertSame(
            ['avoided' => null, 'net' => null, 'rosi' => null, 'payback_months' => null],
            Rules::actionReturn(200.0, null, 50.0)
        );
        $noCost = Rules::actionReturn(null, 800.0, 50.0);
        $this->assertSame(400.0, $noCost['avoided']);
        $this->assertNull($noCost['rosi']);
        // Coût nul : pas de ratio (division par zéro), mais rentabilisée tout de suite.
        $free = Rules::actionReturn(0.0, 800.0, 50.0);
        $this->assertNull($free['rosi']);
        $this->assertSame(0.0, $free['payback_months']);
        // Aucune perte évitée : jamais rentabilisée.
        $this->assertNull(Rules::actionReturn(100.0, 0.0, 50.0)['payback_months']);
    }

    public function testSharesOfTheReduction(): void
    {
        $this->assertSame([25.5, null], Rules::parseShare('25,5'));
        $this->assertSame([null, Rules::ERROR_SHARE_RANGE], Rules::parseShare('101'));
        $this->assertSame([null, Rules::ERROR_NEGATIVE], Rules::parseShare('-5'));
        $this->assertTrue(Rules::sharesWithinTotal([60.0, 40.0, null]));
        $this->assertFalse(Rules::sharesWithinTotal([60.0, 40.5]));
        $this->assertTrue(Rules::sharesWithinTotal([]));
    }
}
