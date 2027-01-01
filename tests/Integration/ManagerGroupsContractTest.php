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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\AuditTeam;
use GlpiPlugin\Grcmanager\Config\Block\IsmsRolesBlock;
use GlpiPlugin\Grcmanager\Config\StartChecklist;
use GlpiPlugin\Grcmanager\IsmsRoles;
use GlpiPlugin\Grcmanager\ManagerGroups;
use GlpiPlugin\Grcmanager\NotificationSupport;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardManagers;
use GlpiPlugin\Grcmanager\Tests\Integration\Fake\CgaManagerGroups;
use Group;
use ReflectionMethod;

/**
 * Issue #2058 : contrat public de ManagerGroups, utilisé aussi par Configuration GLPI Auto (CGA), et
 * partage du travail entre les deux plugins. Un échec ici casse l'autre plugin : augmenter
 * ManagerGroups::CONTRACT plutôt que d'adapter le test. Données fictives.
 */
final class ManagerGroupsContractTest extends GrcmanagerIntegrationTestCase
{
    private const WIZARD = '/plugins/configurationglpiauto/front/wizard.php';

    protected function setUp(): void
    {
        parent::setUp();
        ActiveStandards::reset();
        ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001, StandardRules::ISO14001]);
        AuditTeam::setCisoGroupId(0);
        IsmsRoles::save(['system_manager_groups_id' => 0]);
        NotificationSupport::$forceCgaActive = false;
    }

    protected function tearDown(): void
    {
        NotificationSupport::$forceCgaActive = null;
        ManagerGroups::$capabilityClass = null;
        CgaManagerGroups::$url = self::WIZARD;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        parent::tearDown();
        ActiveStandards::reset();
        StandardManagers::reset();
    }

    private function block(): string
    {
        return TemplateRenderer::getInstance()->render(
            IsmsRolesBlock::template(),
            IsmsRolesBlock::data() + ['can_edit_config' => true, 'csrf_token' => 'x']
        );
    }

    private function rolesUrl(): string
    {
        foreach (StartChecklist::build()['steps'] as $step) {
            if ($step['key'] === 'roles') {
                return $step['url'];
            }
        }

        return '';
    }

    public function testThePublicSignaturesAreStable(): void
    {
        $this->assertSame(1, ManagerGroups::CONTRACT);
        $this->assertSame(
            'GlpiPlugin\\Configurationglpiauto\\GrcmanagerManagerGroups',
            ManagerGroups::CGA_CAPABILITY
        );
        $expected = [
            'defaultEntity' => '(): int',
            'canCreateIn'   => '(int $entity): bool',
            'roles'         => '(int $entity): array',
            'missing'       => '(int $entity): array',
            'checkReAuthentication' => '(): void',
            'create'        => '(string $slot, string $name, int $entity, int $acceptedId): array',
            'attach'        => '(string $slot, int $groupsId): string',
            'membersUrl'    => '(int $groupsId): string',
        ];
        foreach ($expected as $name => $signature) {
            $method = new ReflectionMethod(ManagerGroups::class, $name);
            $this->assertTrue($method->isPublic() && $method->isStatic(), $name);
            $parameters = array_map(
                static fn (\ReflectionParameter $p): string => $p->getType() . ' $' . $p->getName(),
                $method->getParameters()
            );
            $this->assertSame($signature, '(' . implode(', ', $parameters) . '): ' . $method->getReturnType(), $name);
        }
        $this->assertSame(
            ['created', 'used', 'exists', 'filled', 'refused', 'no_name'],
            [
                ManagerGroups::CREATED, ManagerGroups::USED, ManagerGroups::EXISTS, ManagerGroups::FILLED,
                ManagerGroups::REFUSED, ManagerGroups::NO_NAME,
            ]
        );
    }

    public function testRolesFollowTheActiveStandards(): void
    {
        $roles = ManagerGroups::roles(0);
        $this->assertSame(
            ['role:ciso', 'role:system_manager', 'standard:iso9001', 'standard:iso14001'],
            array_keys($roles)
        );
        foreach ($roles as $slot => $role) {
            $this->assertSame(
                ['slot', 'label', 'name', 'group_id', 'existing_id', 'existing_name', 'covered'],
                array_keys($role)
            );
            $this->assertSame($slot, $role['slot']);
            $this->assertNotSame('', $role['name']);
            $this->assertSame(0, $role['group_id']);
        }
        $this->assertEquals($roles, ManagerGroups::missing(0));

        $quality = ManagerGroups::create('standard:iso9001', 'Qualité contrat 2058', 0)['id'];
        $this->assertSame($quality, ManagerGroups::roles(0)['standard:iso9001']['group_id']);
        $this->assertArrayNotHasKey('standard:iso9001', ManagerGroups::missing(0));
        $this->assertFalse(ManagerGroups::roles(0)['role:system_manager']['covered']);
        ManagerGroups::create('standard:iso14001', 'Environnement contrat 2058', 0);
        $this->assertTrue(
            ManagerGroups::roles(0)['role:system_manager']['covered'],
            'Chaque norme a son responsable : le responsable commun est facultatif.'
        );
    }

    public function testAttachNeverReplacesAndChecksTheRights(): void
    {
        $first = (int) (new Group())->add(['name' => 'Premier 2058', 'entities_id' => 0]);
        $second = (int) (new Group())->add(['name' => 'Second 2058', 'entities_id' => 0]);
        $this->assertSame(ManagerGroups::REFUSED, ManagerGroups::attach('role:ciso', 99999999));
        $right = $_SESSION['glpiactiveprofile'][Group::$rightname];
        $_SESSION['glpiactiveprofile'][Group::$rightname] = 0;
        $this->assertSame(ManagerGroups::REFUSED, ManagerGroups::attach('role:ciso', $first));
        $_SESSION['glpiactiveprofile'][Group::$rightname] = $right;
        $this->assertSame(ManagerGroups::USED, ManagerGroups::attach('role:ciso', $first));
        $this->assertSame(ManagerGroups::FILLED, ManagerGroups::attach('role:ciso', $second));
        $this->assertSame($first, AuditTeam::getCisoGroupId());
        $this->assertSame(ManagerGroups::FILLED, ManagerGroups::attach('role:dpo', $second), 'RGPD inactif.');
    }

    public function testWithoutCgaTheGroupsAreCreatedByGrc(): void
    {
        ManagerGroups::$capabilityClass = CgaManagerGroups::class;
        $this->assertNull(ManagerGroups::cgaUrl(), 'Plugin absent ou inactif : sa classe ne suffit pas.');
        $html = $this->block();
        $this->assertStringContainsString('name="create_manager_groups"', $html);
        $this->assertStringNotContainsString('grc-missing-groups-cga', $html);
        $this->assertStringContainsString(IsmsRolesBlock::ANCHOR, $this->rolesUrl());
    }

    public function testAnOlderCgaLeavesTheButtonsAndItsCisoGroupIsKept(): void
    {
        NotificationSupport::$forceCgaActive = true;
        // Ancien CGA : sans la capacité, ou avec une classe qui ne déclare pas le contrat.
        ManagerGroups::$capabilityClass = 'GlpiPlugin\\Configurationglpiauto\\ClasseAbsente2058';
        $this->assertNull(ManagerGroups::cgaUrl());
        ManagerGroups::$capabilityClass = self::class;
        $this->assertNull(ManagerGroups::cgaUrl());
        $this->assertStringContainsString('name="create_manager_groups"', $this->block());
        $this->assertSame(ManagerGroups::CGA_CISO_GROUP, ManagerGroups::roles(0)['role:ciso']['name']);

        // Il crée « RSSI » et écrit la clé : GRC ne propose plus rien pour ce rôle.
        $ciso = (int) (new Group())->add([
            'name' => ManagerGroups::CGA_CISO_GROUP, 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        \Config::setConfigurationValues(IsmsRoles::CONFIG_CONTEXT, ['ciso_groups_id' => (string) $ciso]);
        $this->assertArrayNotHasKey('role:ciso', ManagerGroups::missing(0));
        $this->assertSame(
            ManagerGroups::FILLED,
            ManagerGroups::create('role:ciso', ManagerGroups::CGA_CISO_GROUP, 0)['result']
        );
    }

    public function testACompatibleCgaTakesOver(): void
    {
        NotificationSupport::$forceCgaActive = true;
        ManagerGroups::$capabilityClass = CgaManagerGroups::class;
        $this->assertSame(self::WIZARD, ManagerGroups::cgaUrl());
        $html = $this->block();
        $this->assertStringContainsString('grc-missing-groups-cga', $html);
        $this->assertStringContainsString('href="' . self::WIZARD . '"', $html);
        $this->assertStringNotContainsString('create_manager_group', $html);
        $this->assertSame(self::WIZARD, $this->rolesUrl());

        // Envoi forgé du formulaire de GRC : rien n'est créé.
        $before = countElementsInTable(Group::getTable());
        (new ReflectionMethod(IsmsRolesBlock::class, 'createGroups'))->invoke(null, ['role:ciso' => 'Forge 2058']);
        $this->assertSame($before, countElementsInTable(Group::getTable()));
        // CGA, lui, passe par le contrat.
        $this->assertSame(ManagerGroups::CREATED, ManagerGroups::create('role:ciso', 'RSSI CGA', 0)['result']);

        // Sans accès à l'assistant : pas de lien, mais une explication.
        CgaManagerGroups::$url = '';
        $html = $this->block();
        $this->assertStringContainsString('grc-missing-groups-cga', $html);
        $this->assertStringNotContainsString(self::WIZARD, $html);
        $this->assertStringContainsString(IsmsRolesBlock::ANCHOR, $this->rolesUrl());
    }

    public function testTheStartChecklistKeepsTheStepUntilEveryRoleHasAGroup(): void
    {
        $this->assertNotSame('', $this->rolesUrl());
        foreach (array_keys(ManagerGroups::missing(0)) as $index => $slot) {
            ManagerGroups::create($slot, 'Liste ' . $index . ' 2058', 0);
        }
        $this->assertSame([], ManagerGroups::missing(0));
        $this->assertSame('', $this->rolesUrl());
        ActiveStandards::save([StandardRules::ISO27001]);
        $this->assertSame('', $this->rolesUrl(), 'ISO 27001 seule : le groupe RSSI a sa propre étape.');
    }
}
