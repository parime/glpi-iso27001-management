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

use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\AuditTeam;
use GlpiPlugin\Grcmanager\Config\Block\AuditTeamBlock;
use GlpiPlugin\Grcmanager\IsmsRoles;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Group;
use Group_User;

/**
 * Issue #1671 : avec ISO 9001 seule, le groupe d'accès à tous les audits se choisit dans le bloc
 * Audits internes et donne bien l'accès ; avec ISO 27001, il reste choisi dans les rôles (RSSI).
 * Aucun libellé comparé.
 */
final class AuditAccessGroupByStandardTest extends GrcmanagerIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ActiveStandards::reset();
        // Indépendant du groupe de l'instance (annulé avec la transaction du test).
        AuditTeam::setCisoGroupId(0);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        ActiveStandards::reset();
    }

    private function groupWith(int $usersId): int
    {
        $group = (int) (new Group())->add(['name' => 'PHPUnit 1671 ' . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        $this->assertGreaterThan(0, $group);
        $this->assertGreaterThan(0, (int) (new Group_User())->add(['groups_id' => $group, 'users_id' => $usersId]));

        return $group;
    }

    public function testIso9001AloneChoosesTheGroupInTheAuditBlockAndItGivesAccess(): void
    {
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO9001]));
        $this->assertFalse(AuditTeam::groupChosenInIsmsRoles());
        $this->assertFalse(AuditTeamBlock::data()['group_in_isms_roles'], 'Le bloc propose le choix du groupe.');

        $auditor = $this->createTestUser('Alice', 'Auditrice');
        $reader = $this->createTestUser('Quentin', 'Qualite');
        $auditId = (int) (new Audit())->add(['title' => 'Audit #1671', 'users_id' => $auditor]);
        $this->assertGreaterThan(0, $auditId);
        $this->assertFalse(AuditTeam::canAccessDocuments($auditId, $reader));

        $group = $this->groupWith($reader);
        $this->assertTrue(AuditTeam::saveGroupFromAuditBlock((string) $group));
        $this->assertSame($group, AuditTeam::getCisoGroupId());
        $this->assertTrue(AuditTeam::isCiso($reader));
        $this->assertTrue(AuditTeam::canAccessDocuments($auditId, $reader));

        // Même valeur : rien ne change ; 0 retire le groupe.
        $this->assertFalse(AuditTeam::saveGroupFromAuditBlock($group));
        $this->assertTrue(AuditTeam::saveGroupFromAuditBlock(0));
        $this->assertFalse(AuditTeam::canAccessDocuments($auditId, $reader));
    }

    public function testIso27001KeepsTheChoiceInTheIsmsRoles(): void
    {
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001]));
        $this->assertTrue(AuditTeam::groupChosenInIsmsRoles());
        $this->assertTrue(AuditTeamBlock::data()['group_in_isms_roles'], 'Le bloc mène aux rôles.');

        $reader = $this->createTestUser('Rita', 'Rssi');
        $group = $this->groupWith($reader);
        IsmsRoles::save([IsmsRoles::ROLE_CISO . '_groups_id' => $group]);
        $this->assertSame($group, AuditTeam::getCisoGroupId());

        // Le bloc Audits internes n'enregistre rien : un seul endroit de choix.
        $this->assertFalse(AuditTeam::saveGroupFromAuditBlock(0));
        $this->assertSame($group, AuditTeam::getCisoGroupId());
        $this->assertTrue(AuditTeam::isCiso($reader));
    }

    public function testGroupChosenWithIso9001IsKeptWhenIso27001IsActivated(): void
    {
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO9001]));
        $reader = $this->createTestUser('Paul', 'Pilote');
        $group = $this->groupWith($reader);
        $this->assertTrue(AuditTeam::saveGroupFromAuditBlock($group));

        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertSame($group, IsmsRoles::groupId(IsmsRoles::ROLE_CISO));
    }
}
