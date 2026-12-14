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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\Config\Block\PolicyApprovalBlock;
use GlpiPlugin\Grcmanager\Config\Block\RiskRatingApprovalBlock;
use GlpiPlugin\Grcmanager\Config\Block\SecurityIncidentsBlock;

/**
 * Issue #1498 : identifiants HTML des listes déroulantes des blocs de configuration, tirés par
 * random_int() au lieu de mt_rand(). L'identifiant annoncé au gabarit (étiquette « for ») doit être
 * celui de la liste rendue par GLPI, et chaque liste d'un même bloc a le sien.
 */
final class ConfigBlockDropdownIdsTest extends GrcmanagerIntegrationTestCase
{
    public function testRiskRatingApprovalStepsGetDistinctIdsMatchingTheirDropdown(): void
    {
        $steps = RiskRatingApprovalBlock::data()['risk_rating_approval']['groups'];
        $this->assertNotEmpty($steps);
        foreach ($steps as $step) {
            $this->assertStringContainsString($step['id'], $step['group_dropdown']);
        }
        $ids = array_column($steps, 'id');
        $this->assertSame($ids, array_unique($ids));
    }

    public function testSecurityIncidentsGroupDropdownUsesTheAnnouncedSuffix(): void
    {
        $data = SecurityIncidentsBlock::data();
        $this->assertIsInt($data['security_group_rand']);
        $this->assertGreaterThan(0, $data['security_group_rand']);
        $this->assertStringContainsString(
            'dropdown_security_groups_id' . $data['security_group_rand'],
            $data['security_group_dropdown']
        );
    }

    public function testPolicyApprovalDropdownsAreRenderedWithTheirOwnIds(): void
    {
        $data = PolicyApprovalBlock::data();
        $this->assertMatchesRegularExpression(
            '/dropdown_policy_approval_users__\d+/',
            $data['policy_approval_user_dropdown']
        );
        $this->assertMatchesRegularExpression(
            '/dropdown_policy_approval_groups__\d+/',
            $data['policy_approval_group_dropdown']
        );
    }
}
