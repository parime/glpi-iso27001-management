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
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\AuditTeam;
use GlpiPlugin\Grcmanager\Config\Block\IsmsRolesBlock;
use GlpiPlugin\Grcmanager\IsmsRoles;
use GlpiPlugin\Grcmanager\ManagerGroups;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardManagers;
use Group;
use ReflectionMethod;

/**
 * Issue #2058 : groupes des responsables créés à la demande depuis le bloc des rôles, sans doublon et sans
 * jamais remplacer un groupe choisi. Données fictives.
 */
final class ManagerGroupsTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        \GlpiPlugin\Grcmanager\NotificationSupport::$forceCgaActive = false;
        ActiveStandards::reset();
        ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001, StandardRules::ISO14001]);
        AuditTeam::setCisoGroupId(0);
        IsmsRoles::save(['system_manager_groups_id' => 0]);
    }

    protected function tearDown(): void
    {
        $_POST = [];
        $_SESSION = $this->session;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        \GlpiPlugin\Grcmanager\NotificationSupport::$forceCgaActive = null;
        parent::tearDown();
        ActiveStandards::reset();
        StandardManagers::reset();
    }

    private function named(string $name, int $entity = 0): int
    {
        return countElementsInTable(Group::getTable(), ['name' => $name, 'entities_id' => $entity]);
    }

    public function testNothingIsCreatedWithoutARequest(): void
    {
        $before = countElementsInTable(Group::getTable());
        ActiveStandards::save([StandardRules::ISO9001, StandardRules::TAPA]);
        StandardManagers::createMissingSettings();
        ManagerGroups::configData();
        $this->assertSame($before, countElementsInTable(Group::getTable()));
    }

    public function testAnEmptyNotifiableGroupIsCreatedAndChosenOnce(): void
    {
        $slot = 'standard:' . StandardRules::ISO9001;
        $missing = ManagerGroups::missing(0);
        $this->assertArrayHasKey($slot, $missing);
        $this->assertArrayHasKey('role:ciso', $missing);
        $this->assertArrayNotHasKey('standard:' . StandardRules::TAPA, $missing, 'Norme inactive.');

        $this->assertSame(ManagerGroups::NO_NAME, ManagerGroups::create($slot, ' ', 0)['result']);
        $created = ManagerGroups::create($slot, 'Qualité fictive 2058', 0);
        $this->assertSame(ManagerGroups::CREATED, $created['result']);
        $group = new Group();
        $this->assertTrue($group->getFromDB($created['id']));
        $this->assertSame(1, (int) $group->fields['is_notify']);
        $this->assertSame(1, (int) $group->fields['is_recursive']);
        $this->assertSame([], IsmsRoles::members($created['id']), 'Créé vide.');
        $this->assertSame($created['id'], StandardManagers::contact(StandardRules::ISO9001)['group_id']);
        $this->assertStringContainsString('Group_User', ManagerGroups::membersUrl($created['id']));

        // Déjà choisi : jamais remplacé.
        $this->assertSame(ManagerGroups::FILLED, ManagerGroups::create($slot, 'Autre fictif 2058', 0)['result']);
        $this->assertSame(0, $this->named('Autre fictif 2058'));
        $this->assertSame(ManagerGroups::FILLED, ManagerGroups::create('role:inconnu', 'X', 0)['result']);
    }

    public function testAGroupOfTheSameNameIsOfferedInsteadOfASecondOne(): void
    {
        $slot = 'standard:' . StandardRules::ISO14001;
        $name = ManagerGroups::missing(0)[$slot]['name'];
        $existing = (int) (new Group())->add(['name' => $name, 'entities_id' => 0]);
        $this->assertSame($existing, ManagerGroups::missing(0)[$slot]['existing_id']);

        $this->assertSame(ManagerGroups::EXISTS, ManagerGroups::create($slot, $name, 0)['result'], 'Non proposé.');
        $this->assertSame(ManagerGroups::USED, ManagerGroups::create($slot, $name, 0, $existing)['result']);
        $this->assertSame(1, $this->named($name));
        $this->assertSame($existing, StandardManagers::contact(StandardRules::ISO14001)['group_id']);
    }

    public function testTheCisoGroupOfConfigurationGlpiAutoIsReused(): void
    {
        // Groupe créé par l'autre plugin : même nom, entité racine ; même clé de réglage.
        $existing = (int) (new Group())->add([
            'name' => ManagerGroups::CGA_CISO_GROUP, 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $proposal = ManagerGroups::missing(0)['role:ciso'];
        $this->assertSame($existing, $proposal['existing_id']);
        $used = ManagerGroups::create('role:ciso', $proposal['existing_name'], 0, $existing);
        $this->assertSame(ManagerGroups::USED, $used['result']);
        $this->assertSame(1, $this->named(ManagerGroups::CGA_CISO_GROUP));
        $values = Config::getConfigurationValues(IsmsRoles::CONFIG_CONTEXT, ['ciso_groups_id']);
        $this->assertSame($existing, (int) $values['ciso_groups_id']);
    }

    public function testTheGlpiRightAndTheEntityAreRequired(): void
    {
        $slot = 'standard:' . StandardRules::ISO9001;
        $entity = $this->createTestEntity(0, 'Hors session 2058');
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = "'0'";
        $this->assertFalse(ManagerGroups::canCreateIn($entity));
        $this->assertTrue(ManagerGroups::canCreateIn(0));

        $_SESSION['glpiactiveprofile'][Group::$rightname] = READ;
        $this->assertSame(ManagerGroups::REFUSED, ManagerGroups::create($slot, 'Refus fictif 2058', 0)['result']);
        $this->assertSame(0, $this->named('Refus fictif 2058'));
        $html = TemplateRenderer::getInstance()->render(
            IsmsRolesBlock::template(),
            IsmsRolesBlock::data() + ['can_edit_config' => true, 'csrf_token' => 'x']
        );
        $this->assertStringContainsString('grc-missing-groups-denied', $html);
        $this->assertStringNotContainsString('create_manager_group', $html);
    }

    public function testTheListIsShownThenOnlyTheTickedGroupsAreCreated(): void
    {
        $html = TemplateRenderer::getInstance()->render(
            IsmsRolesBlock::template(),
            IsmsRolesBlock::data() + ['can_edit_config' => true, 'csrf_token' => 'x']
        );
        $this->assertStringContainsString('name="create_manager_groups"', $html);
        $this->assertStringContainsString('value="standard:iso9001"', $html);

        $create = new ReflectionMethod(IsmsRolesBlock::class, 'createGroups');
        $create->invoke(null, ['standard:iso9001' => 'Qualité liste 2058']);
        $this->assertSame(1, $this->named('Qualité liste 2058'));
        $this->assertNotEmpty($_SESSION['MESSAGE_AFTER_REDIRECT'][INFO] ?? []);
        // Même nom pour une autre place : signalé, pas doublé.
        $create->invoke(null, ['standard:iso14001' => 'Qualité liste 2058', 'role:ciso' => '']);
        $this->assertSame(1, $this->named('Qualité liste 2058'));
        $this->assertCount(2, $_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR] ?? []);
        $create->invoke(null, []);
        $this->assertCount(3, $_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR] ?? []);
    }

    public function testTheSettingsActionsCheckWhatIsPosted(): void
    {
        $call = static function (string $method, array $post): void {
            $_POST = $post;
            (new ReflectionMethod(IsmsRolesBlock::class, $method))->invoke(null);
        };
        $errors = static fn (): int => count($_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR] ?? []);
        $entity = $this->createTestEntity(0, 'Filiale réglage 2058');
        $_SESSION['glpiactiveentities'] = [0, $entity];
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];

        $call('saveRoles', ['standard_managers' => [StandardRules::ISO9001 => ['email' => 'qualite@example.org']]]);
        $this->assertSame(0, $errors());
        $call('saveRoles', ['standard_managers' => [StandardRules::ISO9001 => ['email' => 'x']]]);
        $this->assertSame(1, $errors());
        $exception = ['exception_standard' => StandardRules::ISO9001, 'exception_email' => 'filiale@example.org'];
        $call('saveException', $exception + ['exception_entities_id' => (string) $entity]);
        $this->assertSame('filiale@example.org', StandardManagers::contact(StandardRules::ISO9001, $entity)['email']);
        $call('saveException', $exception + ['exception_entities_id' => '0']);
        $this->assertSame(2, $errors());
        // Une adresse saisie à la main dans la requête n'est jamais utilisée.
        $call('sendTest', ['test_address' => 'pirate@example.org']);
        $this->assertSame(3, $errors());
        $this->assertSame(0, countElementsInTable(
            'glpi_queuednotifications',
            ['recipient' => 'pirate@example.org']
        ));
    }
}
