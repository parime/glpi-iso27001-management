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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\AiSystem;

use GlpiPlugin\Grcmanager\Services\AiSystem\AiSystemRules as Rules;
use GlpiPlugin\Grcmanager\Services\Control\AiActCatalogDefaults;
use PHPUnit\Framework\TestCase;

/**
 * Issue #621 : registre des systèmes d'IA, obligations AI Act selon le rôle et la catégorie,
 * cohérence du statut, revue périodique, écarts et indicateurs, sur des systèmes fictifs.
 */
final class AiSystemRulesTest extends TestCase
{
    private const TODAY = '2099-06-30';

    /** @return list<string> */
    private static function articles(string $role, string $category): array
    {
        return Rules::applicableArticles($role, $category, AiActCatalogDefaults::ARTICLES);
    }

    public function testSanitizeKeepsOnlyKnownValues(): void
    {
        $this->assertSame(Rules::ROLE_PROVIDER, Rules::sanitizeRole('provider'));
        $this->assertSame(Rules::ROLE_DEPLOYER, Rules::sanitizeRole('<script>'));
        $this->assertSame(Rules::CATEGORY_HIGH, Rules::sanitizeCategory('high'));
        $this->assertSame(Rules::CATEGORY_NONE, Rules::sanitizeCategory('unknown'));
        $this->assertSame(Rules::STATUS_REFUSED, Rules::sanitizeStatus('refused'));
        $this->assertSame(Rules::STATUS_EVALUATION, Rules::sanitizeStatus(['approved']));
        $this->assertSame('high', Rules::sanitizeLevel('high'));
        $this->assertSame('', Rules::sanitizeLevel('secret'));
    }

    public function testProhibitedPracticeIsNeverApproved(): void
    {
        $this->assertFalse(Rules::isConsistent(Rules::CATEGORY_PROHIBITED, Rules::STATUS_APPROVED));
        $this->assertTrue(Rules::isConsistent(Rules::CATEGORY_PROHIBITED, Rules::STATUS_REFUSED));
        $this->assertTrue(Rules::isConsistent(Rules::CATEGORY_HIGH, Rules::STATUS_APPROVED));
    }

    public function testDeployerOfMinimalRiskSystemOnlyGetsCommonArticles(): void
    {
        $this->assertSame(['4', '5', '6', '50'], self::articles(Rules::ROLE_DEPLOYER, Rules::CATEGORY_MINIMAL));
    }

    public function testHighRiskObligationsFollowTheRole(): void
    {
        $deployer = self::articles(Rules::ROLE_DEPLOYER, Rules::CATEGORY_HIGH);
        $this->assertContains('26', $deployer);
        $this->assertContains('27', $deployer);
        $this->assertNotContains('9', $deployer);

        $provider = self::articles(Rules::ROLE_PROVIDER, Rules::CATEGORY_HIGH);
        $this->assertContains('9', $provider);
        $this->assertContains('73', $provider);
        $this->assertNotContains('26', $provider);

        $importer = self::articles(Rules::ROLE_IMPORTER, Rules::CATEGORY_HIGH);
        $this->assertSame(['4', '5', '6', '50'], $importer);
        $this->assertTrue(Rules::roleNotDetailed(Rules::ROLE_IMPORTER, Rules::CATEGORY_HIGH));
        $this->assertFalse(Rules::roleNotDetailed(Rules::ROLE_IMPORTER, Rules::CATEGORY_MINIMAL));
        $this->assertFalse(Rules::roleNotDetailed(Rules::ROLE_DEPLOYER, Rules::CATEGORY_HIGH));
    }

    public function testNextReviewFromLastReviewOrCreation(): void
    {
        $this->assertSame('2099-01-15', Rules::nextReview([
            'review_months' => 12, 'last_review_date' => '2098-01-15', 'status' => 'approved',
        ], self::TODAY));
        $this->assertSame('2098-07-01', Rules::nextReview([
            'review_months' => 6, 'date_creation' => '2098-01-01 10:00:00', 'status' => 'evaluation',
        ], self::TODAY));
        $this->assertNull(Rules::nextReview(['review_months' => 0, 'status' => 'approved'], self::TODAY));
        $this->assertNull(Rules::nextReview([
            'review_months' => 12, 'last_review_date' => '2098-01-15', 'status' => 'refused',
        ], self::TODAY));
        $this->assertSame('overdue', Rules::reviewState('2099-01-15', self::TODAY));
        $this->assertSame('ok', Rules::reviewState('2100-01-15', self::TODAY));
    }

    public function testGapsOfAnIncompleteHighRiskSystem(): void
    {
        $this->assertSame([
            Rules::GAP_NO_JUSTIFICATION, Rules::GAP_NO_OWNER, Rules::GAP_NO_PURPOSE, Rules::GAP_NO_OVERSIGHT,
            Rules::GAP_NO_DATA_LEVEL,
        ], Rules::gaps(['risk_category' => 'high', 'status' => 'evaluation']));
        $this->assertSame([Rules::GAP_NOT_CLASSIFIED], Rules::gaps([
            'risk_category' => '', 'users_id_owner' => 2, 'purpose' => 'Drafting', 'max_data_level' => 'low',
        ]));
        $this->assertSame([], Rules::gaps([
            'risk_category' => 'minimal', 'category_justification' => 'No decision on people',
            'users_id_owner' => 2, 'purpose' => 'Drafting', 'max_data_level' => 'low', 'status' => 'approved',
        ]));
        // Un système refusé n'a plus rien à compléter.
        $this->assertSame([], Rules::gaps(['risk_category' => '', 'status' => 'refused']));
    }

    public function testIndicatorsCountCategoriesApprovalAndReviews(): void
    {
        $indicators = Rules::indicators([
            [
                'risk_category' => 'minimal', 'status' => 'approved', 'review_months' => 12,
                'last_review_date' => '2099-03-01', 'category_justification' => 'x', 'users_id_owner' => 2,
                'purpose' => 'x', 'max_data_level' => 'low',
            ],
            [
                'risk_category' => 'high', 'status' => 'evaluation', 'review_months' => 12,
                'last_review_date' => '2097-01-01',
            ],
            ['risk_category' => 'prohibited', 'status' => 'refused', 'review_months' => 12],
        ], self::TODAY);
        $this->assertSame(3, $indicators['total']);
        $this->assertSame(1, $indicators['by_category']['minimal']);
        $this->assertSame(1, $indicators['by_category']['high']);
        $this->assertSame(1, $indicators['by_category']['prohibited']);
        $this->assertSame(0, $indicators['by_category']['']);
        $this->assertSame(2, $indicators['not_approved']);
        $this->assertSame(1, $indicators['refused']);
        $this->assertSame(1, $indicators['review_overdue']);
        $this->assertSame(1, $indicators['with_gaps']);
    }
}
