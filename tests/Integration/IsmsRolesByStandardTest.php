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

use Config;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\AuditTeam;
use GlpiPlugin\Grcmanager\IsmsFunction;
use GlpiPlugin\Grcmanager\IsmsRoles;
use GlpiPlugin\Grcmanager\Services\Competence\DefaultCompetences;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Group;

/**
 * Issue #1565 : RSSI proposé avec ISO 27001, DPO avec le RGPD, responsable du système de management
 * avec les autres normes. Les affectations existantes sont gardées. Aucun libellé comparé.
 */
final class IsmsRolesByStandardTest extends GrcmanagerIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ActiveStandards::reset();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        ActiveStandards::reset();
    }

    /** @param list<string> $standards */
    private function activate(array $standards): void
    {
        $this->assertTrue(ActiveStandards::save($standards));
    }

    /** @return list<string> fonctions par défaut ajoutées dans une entité neuve */
    private function addedDefaults(): array
    {
        global $DB;

        // Aucune fonction par défaut encore présente (annulé avec la transaction du test).
        $DB->delete(IsmsFunction::getTable(), [['NOT' => ['default_key' => '']]]);
        IsmsFunction::addDefaults(0);
        $keys = array_map(
            static fn (array $row): string => (string) $row['default_key'],
            IsmsFunction::visibleFunctions(false)
        );
        return $keys;
    }

    public function testIso27001AndGdprOfferTheCisoAndTheDpo(): void
    {
        $this->activate([StandardRules::ISO27001, StandardRules::GDPR]);

        $this->assertSame([IsmsRoles::ROLE_CISO, IsmsRoles::ROLE_DPO], array_keys(IsmsRoles::getRoles()));
        $this->assertSame(
            [IsmsRoles::ROLE_CISO, IsmsRoles::ROLE_DPO],
            array_column(IsmsRoles::summary(), 'key')
        );
        $added = $this->addedDefaults();
        $this->assertContains('ciso', $added);
        $this->assertContains('dpo', $added);
        $this->assertNotContains('system_manager', $added);
    }

    public function testIso9001AloneOffersTheManagementSystemManagerOnly(): void
    {
        $this->activate([StandardRules::ISO9001]);

        $this->assertSame([IsmsRoles::ROLE_MANAGER], array_keys(IsmsRoles::getRoles()));
        $added = $this->addedDefaults();
        $this->assertContains('system_manager', $added);
        $this->assertNotContains('ciso', $added);
        $this->assertNotContains('dpo', $added);
        $this->assertContains('all_staff', $added, 'Les fonctions communes restent proposées.');
        $this->assertNotSame('', IsmsFunction::label(['default_key' => 'system_manager']));
    }

    public function testHiddenRolesKeepTheirAssignments(): void
    {
        Config::deleteConfigurationValues(IsmsRoles::CONFIG_CONTEXT, [
            IsmsRoles::DPO_GROUP_KEY, IsmsRoles::DPO_EMAIL_KEY, IsmsRoles::CISO_EMAIL_KEY,
            IsmsRoles::MANAGER_GROUP_KEY, IsmsRoles::MANAGER_EMAIL_KEY,
        ]);
        $group = (int) (new Group())->add(['name' => 'PHPUnit 1565 ' . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        $this->activate([StandardRules::ISO27001, StandardRules::GDPR]);
        IsmsRoles::save([
            'ciso_groups_id' => $group, 'ciso_email' => 'rssi@example.org',
            'dpo_groups_id' => $group, 'dpo_email' => 'dpo@example.org',
        ]);

        // ISO 9001 seule : un formulaire vide ne touche ni au RSSI ni au DPO.
        $this->activate([StandardRules::ISO9001]);
        $result = IsmsRoles::save(['system_manager_groups_id' => $group, 'system_manager_email' => 'QM@example.org']);
        $this->assertSame([], $result['invalid']);
        $this->assertSame($group, AuditTeam::getCisoGroupId());
        $this->assertSame($group, IsmsRoles::groupId(IsmsRoles::ROLE_DPO));
        $this->assertSame('rssi@example.org', IsmsRoles::email(IsmsRoles::ROLE_CISO));
        $this->assertSame('dpo@example.org', IsmsRoles::email(IsmsRoles::ROLE_DPO));
        $this->assertSame($group, IsmsRoles::groupId(IsmsRoles::ROLE_MANAGER));
        $this->assertSame('qm@example.org', IsmsRoles::email(IsmsRoles::ROLE_MANAGER));
    }

    public function testARoleWhoseGroupWasDeletedIsNotSetAnymore(): void
    {
        global $DB;

        $this->activate([StandardRules::ISO27001]);
        $name = 'PHPUnit 663 ' . bin2hex(random_bytes(3));
        $group = (int) (new Group())->add(['name' => $name, 'entities_id' => 0]);
        IsmsRoles::save(['ciso_groups_id' => $group, 'ciso_email' => '']);
        $ciso = static fn (): array => array_column(IsmsRoles::summary(), null, 'key')[IsmsRoles::ROLE_CISO];
        $this->assertSame($group, $ciso()['group_id']);
        $this->assertStringContainsString($name, $ciso()['group_name']);

        $DB->delete(Group::getTable(), ['id' => $group]);
        $this->assertSame(0, $ciso()['group_id']);
        $this->assertSame('', $ciso()['group_name']);
        $this->assertSame('', $ciso()['group_url']);
    }

    public function testRulesOfferCommonFunctionsWhateverTheStandards(): void
    {
        $this->assertTrue(DefaultCompetences::offered('developer', []));
        $this->assertFalse(DefaultCompetences::offered('ciso', [StandardRules::TAPA]));
        $this->assertTrue(DefaultCompetences::offered('system_manager', [StandardRules::TAPA]));
        $this->assertFalse(DefaultCompetences::offered('dpo', [StandardRules::ISO27001]));
    }
}
