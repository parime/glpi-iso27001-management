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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Supplier;

use GlpiPlugin\Grcmanager\Services\Supplier\CertificationRules;
use GlpiPlugin\Grcmanager\Services\Supplier\CriticalityRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1867 : calcul du niveau de criticité inhérente d'un fournisseur, grille et échéances.
 */
final class CriticalityRulesTest extends TestCase
{
    public function testTheScoreIsTheWeightedAverageOfTheKnownCriteria(): void
    {
        $weights = Rules::defaults()['weights'];
        $this->assertNull(Rules::score(array_fill_keys(Rules::CRITERIA, null), $weights));
        $this->assertSame(0, Rules::score(array_fill_keys(Rules::CRITERIA, 0), $weights));
        $this->assertSame(100, Rules::score(array_fill_keys(Rules::CRITERIA, 3), $weights));
        // Un critère inconnu est exclu, pas compté à zéro : (3*3 + 0*3) / (3*3 + 3*3).
        $this->assertSame(50, Rules::score(['personal_data' => 3, 'system_access' => 0], $weights));
        // Poids nul : critère ignoré.
        $this->assertSame(0, Rules::score(
            ['personal_data' => 3, 'system_access' => 0],
            ['personal_data' => 0, 'system_access' => 1]
        ));
    }

    public function testTheTierFollowsTheThresholds(): void
    {
        $thresholds = Rules::defaults()['thresholds'];
        $this->assertSame('', Rules::tier(null, $thresholds));
        $this->assertSame(Rules::TIER_CRITICAL, Rules::tier(65, $thresholds));
        $this->assertSame(Rules::TIER_HIGH, Rules::tier(64, $thresholds));
        $this->assertSame(Rules::TIER_HIGH, Rules::tier(45, $thresholds));
        $this->assertSame(Rules::TIER_MEDIUM, Rules::tier(44, $thresholds));
        $this->assertSame(Rules::TIER_LOW, Rules::tier(19, $thresholds));
    }

    public function testAManualTierWinsOverTheCalculatedOne(): void
    {
        $this->assertSame(Rules::TIER_HIGH, Rules::effectiveTier(Rules::TIER_LOW, Rules::TIER_HIGH));
        $this->assertSame(Rules::TIER_LOW, Rules::effectiveTier(Rules::TIER_LOW, ''));
        $this->assertSame(Rules::TIER_LOW, Rules::effectiveTier(Rules::TIER_LOW, 'forged'));
        $this->assertSame('', Rules::effectiveTier('', ''));
    }

    public function testOnlyAnswersFromZeroToThreeAreKept(): void
    {
        foreach ([null, '', '4', -1, 4, '1.5', 'x', [], true, '01'] as $value) {
            $this->assertNull(Rules::level($value));
        }
        $this->assertSame(0, Rules::level('0'));
        $this->assertSame(3, Rules::level(3));

        $answers = Rules::answers(['personal_data' => '2', 'unknown' => '3']);
        $this->assertSame(Rules::CRITERIA, array_keys($answers));
        $this->assertSame(['system_access', 'substitutability'], Rules::missingAnswers($answers));
    }

    public function testRegistersOnlyFillTheAutomaticCriteriaWithoutAnAnswer(): void
    {
        $levels = Rules::resolve(
            Rules::answers(['location' => '0', 'personal_data' => '1']),
            ['business_criticality' => 3, 'location' => 3, 'sub_processing' => null, 'system_access' => 3]
        );
        $this->assertSame(3, $levels['business_criticality']);
        $this->assertSame(0, $levels['location'], 'la réponse saisie prime');
        $this->assertNull($levels['sub_processing']);
        $this->assertNull($levels['system_access'], 'aucun registre ne donne ce critère');
    }

    public function testTheBiaAndTheSubProcessorsGiveALevel(): void
    {
        $this->assertNull(Rules::levelFromBia(0), 'BIA non évaluée');
        $this->assertSame(0, Rules::levelFromBia(1));
        $this->assertSame(3, Rules::levelFromBia(4));

        $this->assertSame(['location' => null, 'sub_processing' => null], Rules::levelsFromSubProcessors([]));
        $this->assertSame(
            ['location' => null, 'sub_processing' => 1],
            Rules::levelsFromSubProcessors([['unknown', 'unknown']])
        );
        $this->assertSame(
            ['location' => 3, 'sub_processing' => 2],
            Rules::levelsFromSubProcessors([['eea', 'third'], ['adequate', 'unknown']])
        );
        $this->assertSame(
            ['location' => 0, 'sub_processing' => 3],
            Rules::levelsFromSubProcessors(array_fill(0, 5, ['eea', 'eea']))
        );
    }

    public function testTheRubricIsBoundedAndCompleted(): void
    {
        $this->assertSame(Rules::defaults(), Rules::normalizeRubric([]));
        $rubric = Rules::normalizeRubric([
            'weights'    => ['personal_data' => '99', 'location' => '-2', 'forged' => 5],
            'thresholds' => ['critical' => '80', 'high' => '60', 'medium' => '30'],
            'tiers'      => [
                'high'   => ['months' => '999', 'template' => '-4', 'documents' => ['forged', 'insurance']],
                'medium' => ['months' => '18'],
                'forged' => ['months' => '1'],
            ],
        ]);
        $this->assertSame(Rules::MAX_WEIGHT, $rubric['weights']['personal_data']);
        $this->assertSame(0, $rubric['weights']['location']);
        $this->assertArrayNotHasKey('forged', $rubric['weights']);
        $this->assertSame(['critical' => 80, 'high' => 60, 'medium' => 30], $rubric['thresholds']);
        $this->assertSame(
            ['months' => Rules::MAX_MONTHS, 'template' => 0, 'documents' => [CertificationRules::DOCUMENT_INSURANCE]],
            $rubric['tiers']['high']
        );
        $this->assertSame(['months' => 18, 'template' => 0, 'documents' => []], $rubric['tiers']['medium']);
        $this->assertSame(Rules::defaults()['tiers']['low'], $rubric['tiers']['low']);
        // Une grille enregistrée se relit à l'identique.
        $this->assertSame($rubric, Rules::normalizeRubric($rubric));
    }

    public function testUnusableWeightsAndThresholdsFallBackToTheDefaults(): void
    {
        $rubric = Rules::normalizeRubric([
            'weights'    => array_fill_keys(Rules::CRITERIA, 0),
            'thresholds' => ['critical' => 40, 'high' => 40, 'medium' => 10],
        ]);
        $this->assertSame(Rules::defaults()['weights'], $rubric['weights']);
        $this->assertSame(Rules::defaults()['thresholds'], $rubric['thresholds']);
        $this->assertFalse(Rules::thresholdsValid(['critical' => 40, 'high' => 40, 'medium' => 10]));
        $this->assertFalse(Rules::thresholdsValid(['critical' => 60, 'high' => 20, 'medium' => 30]));
    }

    public function testTheProposedDateFollowsTheLastEvaluationAndIsNeverInThePast(): void
    {
        $this->assertSame('2027-03-10', Rules::proposedReview(null, 12, '2026-03-10'));
        $this->assertSame('2026-09-01', Rules::proposedReview('2026-03-01 10:00:00', 6, '2026-03-10'));
        $this->assertSame('2026-03-10', Rules::proposedReview('2024-01-01', 6, '2026-03-10'));
        $this->assertSame('2027-02-28', Rules::addMonths('2026-08-31', 6), 'sans débordement de mois');
        $this->assertSame('2028-02-29', Rules::addMonths('2027-08-31', 6));
    }

    public function testTheRecordedReviewDateWinsOverTheFrequency(): void
    {
        $today = '2026-06-15';
        $this->assertSame(
            ['status' => Rules::REVIEW_OK, 'due' => '2027-01-01'],
            Rules::review('2027-01-01', '2020-01-01', 12, $today)
        );
        $this->assertSame(
            ['status' => Rules::REVIEW_OVERDUE, 'due' => '2026-06-14'],
            Rules::review('2026-06-14', '2026-06-01', 12, $today)
        );
        $this->assertSame(
            ['status' => Rules::REVIEW_DUE_SOON, 'due' => '2026-07-15'],
            Rules::review('2026-07-15', '2026-06-01', 12, $today)
        );
        // Sans date enregistrée : dernière évaluation plus la fréquence.
        $this->assertSame(
            ['status' => Rules::REVIEW_OVERDUE, 'due' => '2026-01-01'],
            Rules::review(null, '2025-01-01', 12, $today)
        );
        $this->assertSame(['status' => Rules::REVIEW_NEVER, 'due' => null], Rules::review(null, null, 12, $today));
        $this->assertSame(
            ['status' => Rules::REVIEW_NEVER, 'due' => '2027-01-01'],
            Rules::review('2027-01-01', null, 12, $today)
        );
    }
}
