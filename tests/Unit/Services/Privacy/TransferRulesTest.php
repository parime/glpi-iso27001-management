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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Privacy;

use GlpiPlugin\Grcmanager\Services\Privacy\TransferRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #615 : sous-traitants ultérieurs et évaluations des transferts hors EEE.
 */
final class TransferRulesTest extends TestCase
{
    public function testAdequacyListIsDatedSourcedAndValid(): void
    {
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', TransferRules::ADEQUACY_AS_OF);
        $this->assertStringStartsWith('https://commission.europa.eu/', TransferRules::ADEQUACY_SOURCE);
        foreach (array_keys(TransferRules::ADEQUACY) as $code) {
            $this->assertContains($code, TransferRules::COUNTRIES, $code);
            $this->assertNotContains($code, TransferRules::EEA, $code);
        }
        foreach (TransferRules::EEA as $code) {
            $this->assertContains($code, TransferRules::COUNTRIES, $code);
        }
        $this->assertCount(30, TransferRules::EEA);
        $this->assertSame(count(TransferRules::COUNTRIES), count(array_unique(TransferRules::COUNTRIES)));
    }

    public function testZones(): void
    {
        $this->assertSame(TransferRules::ZONE_EEA, TransferRules::zone('fr'));
        $this->assertSame(TransferRules::ZONE_EEA, TransferRules::zone('NO'));
        $this->assertSame(TransferRules::ZONE_ADEQUATE, TransferRules::zone('JP'));
        $this->assertSame(TransferRules::ZONE_ADEQUATE, TransferRules::zone('US'));
        $this->assertSame('dpf', TransferRules::adequacyScope('US'));
        $this->assertSame('commercial', TransferRules::adequacyScope('CA'));
        $this->assertSame('', TransferRules::adequacyScope('JP'));
        $this->assertSame(TransferRules::ZONE_THIRD, TransferRules::zone('IN'));
        $this->assertSame(TransferRules::ZONE_UNKNOWN, TransferRules::zone('XX'));
        $this->assertSame(TransferRules::ZONE_UNKNOWN, TransferRules::zone(''));
        $this->assertFalse(TransferRules::isTransfer('DE'));
        $this->assertTrue(TransferRules::isTransfer('CH'));
        $this->assertTrue(TransferRules::isTransfer('IN'));
    }

    public function testNormalizers(): void
    {
        $this->assertSame('IN', TransferRules::normalizeCountry(' in '));
        $this->assertSame('', TransferRules::normalizeCountry('<b>'));
        $this->assertSame('', TransferRules::normalizeCountry(['FR']));
        $this->assertSame('scc', TransferRules::normalizeTool('scc'));
        $this->assertSame('', TransferRules::normalizeTool('anything'));
        $this->assertSame('', TransferRules::normalizeSccModule('c2x'));
        $this->assertSame('pending', TransferRules::normalizeConclusion('maybe'));
        $this->assertSame('general', TransferRules::normalizeAuthorization(''));
        $this->assertSame('pending', TransferRules::normalizeDecision(null));
        $this->assertSame('2026-02-28', TransferRules::normalizeDate('2026-02-28 10:00:00'));
        $this->assertSame('', TransferRules::normalizeDate('2026-02-30'));
        $this->assertSame('2027-03-15', TransferRules::suggestedReview('2026-03-15'));
        $this->assertSame('', TransferRules::suggestedReview(''));
    }

    public function testAssessmentAlerts(): void
    {
        $today = '2026-06-01';
        // Pays de l'EEE : pas un transfert, aucune alerte.
        $this->assertSame([], TransferRules::assessmentAlerts(['destination_country' => 'DE'], $today));
        // Pays adéquat sans outil : rien à redire.
        $this->assertSame([], TransferRules::assessmentAlerts(['destination_country' => 'JP'], $today));
        // Pays tiers sans outil : pas de base juridique.
        $this->assertSame(
            [TransferRules::ALERT_NO_BASIS],
            TransferRules::assessmentAlerts(['destination_country' => 'IN', 'conclusion' => 'acceptable'], $today)
        );
        // Clauses types sans évaluation conclue : TIA à faire.
        $this->assertSame(
            [TransferRules::ALERT_TIA_MISSING],
            TransferRules::assessmentAlerts(['destination_country' => 'IN', 'transfer_tool' => 'scc'], $today)
        );
        // Adéquation déclarée pour un pays absent de la liste.
        $this->assertContains(
            TransferRules::ALERT_ADEQUACY_NOT_LISTED,
            TransferRules::assessmentAlerts(['destination_country' => 'IN', 'transfer_tool' => 'adequacy'], $today)
        );
        // Conclusion défavorable et revue échue.
        $alerts = TransferRules::assessmentAlerts([
            'destination_country' => 'IN', 'transfer_tool' => 'scc', 'assessment_date' => '2025-01-01',
            'conclusion' => 'not_acceptable', 'next_review_date' => '2026-01-01',
        ], $today);
        $this->assertSame([TransferRules::ALERT_NOT_ACCEPTABLE, TransferRules::ALERT_REVIEW_OVERDUE], $alerts);
        // Évaluation complète et à jour.
        $this->assertSame([], TransferRules::assessmentAlerts([
            'destination_country' => 'IN', 'transfer_tool' => 'scc', 'assessment_date' => '2026-01-01',
            'conclusion' => 'acceptable_with_measures', 'next_review_date' => '2027-01-01',
        ], $today));
        $this->assertTrue(TransferRules::isBlocking(TransferRules::ALERT_NO_BASIS));
        $this->assertFalse(TransferRules::isBlocking(TransferRules::ALERT_REVIEW_OVERDUE));
    }

    public function testSubProcessorAlerts(): void
    {
        $third = ['processing_country' => 'FR', 'storage_country' => 'IN', 'decision' => 'accepted'];
        $this->assertSame(
            [TransferRules::ALERT_SUBPROCESSOR_UNASSESSED],
            TransferRules::subProcessorAlerts($third, false)
        );
        $this->assertSame([], TransferRules::subProcessorAlerts($third, true));
        $this->assertSame(
            [TransferRules::ALERT_DECISION_PENDING],
            TransferRules::subProcessorAlerts(['processing_country' => 'JP', 'decision' => 'pending'], false)
        );
        $ended = ['storage_country' => 'IN', 'decision' => 'ended'];
        $this->assertSame([], TransferRules::subProcessorAlerts($ended, false));
        $this->assertTrue(TransferRules::activityNeedsAssessment(true, 'scc', 0));
        $this->assertFalse(TransferRules::activityNeedsAssessment(true, 'adequacy', 0));
        $this->assertFalse(TransferRules::activityNeedsAssessment(true, '', 1));
        $this->assertFalse(TransferRules::activityNeedsAssessment(false, '', 0));
    }

    public function testChainOrdersTiersAndBreaksLoops(): void
    {
        $rows = [
            ['id' => 3, 'plugin_grcmanager_subprocessors_id' => 1],
            ['id' => 1, 'plugin_grcmanager_subprocessors_id' => 0],
            ['id' => 2, 'plugin_grcmanager_subprocessors_id' => 0],
            ['id' => 4, 'plugin_grcmanager_subprocessors_id' => 3],
            ['id' => 5, 'plugin_grcmanager_subprocessors_id' => 99],
        ];
        $chain = TransferRules::chain($rows);
        $this->assertSame([1, 3, 4, 2, 5], array_column($chain, 'id'));
        $this->assertSame([1, 2, 3, 1, 1], array_column($chain, 'tier'));

        $loop = TransferRules::chain([
            ['id' => 1, 'plugin_grcmanager_subprocessors_id' => 2],
            ['id' => 2, 'plugin_grcmanager_subprocessors_id' => 1],
        ]);
        $this->assertSame([1, 1], array_column($loop, 'tier'));
        $this->assertTrue(TransferRules::loops([
            1 => ['plugin_grcmanager_subprocessors_id' => 2],
            2 => ['plugin_grcmanager_subprocessors_id' => 1],
        ], 1));
    }
}
