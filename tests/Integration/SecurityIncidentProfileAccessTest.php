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

use CommonITILActor;
use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\IncidentSecurityGroup;
use GlpiPlugin\Grcmanager\SecurityIncidentTeam;
use GlpiPlugin\Grcmanager\StandardRights;
use Group;
use Group_User;
use PluginGrcmanagerSecurityIncident;
use PluginGrcmanagerSecurityIncident_User;
use User;

/**
 * Issue #1625 : un profil qui n'a que la ligne « Incidents de sécurité » (cases « Voir (auteur) » et
 * « Voir tout », sans case « Lire » : comme les changements de GLPI, la lecture de ses incidents est
 * le bit « Voir (auteur) ») et l'accès à ISO 27001 voit le menu et la liste. Sans ces cases, il reste
 * refusé. Hors du groupe sécurité réglé dans le plugin, il est refusé avec un message qui dit pourquoi
 * (la liste vide et le menu absent, sans explication, faisaient croire à un droit manquant).
 */
final class SecurityIncidentProfileAccessTest extends GrcmanagerIntegrationTestCase
{
    private const RIGHT = 'plugin_grcmanager_securityincident';

    /** @var array<string, mixed> */
    private array $savedProfile = [];

    private int $savedId = 0;

    /** @var array<int, int> */
    private array $savedGroups = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedProfile = $_SESSION['glpiactiveprofile'];
        $this->savedId = (int) $_SESSION['glpiID'];
        $this->savedGroups = $_SESSION['glpigroups'] ?? [];
        IncidentSecurityGroup::save(0);
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;
        $_SESSION['glpiID'] = $this->savedId;
        $_SESSION['glpigroups'] = $this->savedGroups;
        IncidentSecurityGroup::save(0);
        parent::tearDown();
    }

    /**
     * Session d'un profil technicien sans aucun droit du plugin sauf $incidentRights sur les
     * incidents de sécurité, avec l'accès à ISO 27001, sans droit de configuration de GLPI.
     */
    private function technicianSession(int $userId, int $incidentRights): void
    {
        foreach (array_keys($_SESSION['glpiactiveprofile']) as $name) {
            if (is_string($name) && str_starts_with($name, 'plugin_grcmanager')) {
                $_SESSION['glpiactiveprofile'][$name] = 0;
            }
        }
        $_SESSION['glpiactiveprofile']['config'] = 0;
        $_SESSION['glpiactiveprofile'][self::RIGHT] = $incidentRights;
        $_SESSION['glpiactiveprofile'][StandardRights::ISO27001] = READ;
        $_SESSION['glpiID'] = $userId;
        $_SESSION['glpigroups'] = [];
        IncidentSecurityGroup::reset();
    }

    private function newUser(): int
    {
        return (int) (new User())->add(['name' => 'phpunit-1625-' . bin2hex(random_bytes(4))]);
    }

    /**
     * Les cases proposées sur la ligne du profil sont celles que la liste et le menu demandent.
     */
    public function testIncidentRowOffersTheBoxesTheModuleChecks(): void
    {
        $offered = array_keys((new PluginGrcmanagerSecurityIncident())->getRights());

        $this->assertContains(PluginGrcmanagerSecurityIncident::READMY, $offered);
        $this->assertContains(PluginGrcmanagerSecurityIncident::READALL, $offered);
    }

    /**
     * Le parcours de l'issue : toutes les cases de la ligne cochées, accès à ISO 27001, aucun autre
     * droit du plugin.
     */
    public function testTechnicianWithEveryIncidentBoxSeesMenuAndList(): void
    {
        $this->technicianSession(
            $this->newUser(),
            PluginGrcmanagerSecurityIncident::READMY | PluginGrcmanagerSecurityIncident::READALL
                | UPDATE | CREATE | DELETE | READNOTE | UPDATENOTE
        );

        $this->assertTrue(PluginGrcmanagerSecurityIncident::canView());
        $menu = PluginGrcmanagerSecurityIncident::getMenuContent();
        $this->assertIsArray($menu);
        $this->assertStringContainsString('securityincident.php', (string) ($menu['page'] ?? ''));
        $this->assertTrue(empty($menu['parent_hidden']), 'La liste elle-même est dans le menu.');
        IncidentSecurityGroup::checkAccess();
    }

    /**
     * « Voir (auteur) » seul : ses incidents et ceux de son équipe d'intervention, pas les autres
     * (règle de canViewItem() et de la recherche).
     */
    public function testOwnIncidentsOnlyWithSeeAuthor(): void
    {
        global $DB;

        $userId = $this->newUser();
        $teamIncident = new PluginGrcmanagerSecurityIncident();
        $teamId = (int) $teamIncident->add(['name' => 'PHPUnit 1625 équipe', 'entities_id' => 0]);
        $DB->insert(SecurityIncidentTeam::getTable(), [
            'plugin_grcmanager_securityincidents_id' => $teamId,
            'users_id'                               => $userId,
            'role'                                   => SecurityIncidentTeam::RESPONDER,
            'users_id_added'                         => 2,
        ]);
        $requesterIncident = new PluginGrcmanagerSecurityIncident();
        $requesterId = (int) $requesterIncident->add(['name' => 'PHPUnit 1625 demandeur', 'entities_id' => 0]);
        (new PluginGrcmanagerSecurityIncident_User())->add([
            'plugin_grcmanager_securityincidents_id' => $requesterId,
            'users_id'                               => $userId,
            'type'                                   => CommonITILActor::REQUESTER,
        ]);
        $otherIncident = new PluginGrcmanagerSecurityIncident();
        $otherId = (int) $otherIncident->add(['name' => 'PHPUnit 1625 autre', 'entities_id' => 0]);

        $this->technicianSession($userId, PluginGrcmanagerSecurityIncident::READMY);

        $this->assertTrue(PluginGrcmanagerSecurityIncident::canView());
        $this->assertIsArray(PluginGrcmanagerSecurityIncident::getMenuContent());
        $this->assertTrue($teamIncident->getFromDB($teamId) && $teamIncident->canViewItem());
        $this->assertTrue($requesterIncident->getFromDB($requesterId) && $requesterIncident->canViewItem());
        $this->assertTrue($otherIncident->getFromDB($otherId));
        $this->assertFalse($otherIncident->canViewItem());

        $table = PluginGrcmanagerSecurityIncident::getTable();
        $listed = array_map('intval', array_column(iterator_to_array($DB->request([
            'SELECT' => ["$table.id"],
            'FROM'   => $table,
            'WHERE'  => SecurityIncidentTeam::restrictSearch([["$table.id" => [$teamId, $requesterId, $otherId]]]),
        ]), false), 'id'));
        sort($listed);
        $this->assertSame([$teamId, $requesterId], $listed);
    }

    /**
     * Pas de fuite : sans aucune case de la ligne, le module reste fermé, menu compris.
     */
    public function testProfileWithoutIncidentBoxesStaysDenied(): void
    {
        $this->technicianSession($this->newUser(), 0);

        $this->assertFalse(PluginGrcmanagerSecurityIncident::canView());
        $this->assertFalse(PluginGrcmanagerSecurityIncident::canCreate());
        $menu = PluginGrcmanagerSecurityIncident::getMenuContent();
        $this->assertStringNotContainsString(
            'front/securityincident.php',
            is_array($menu) ? (string) ($menu['page'] ?? '') : ''
        );

        // Mettre à jour ou créer sans « Voir » n'ouvre pas la liste non plus.
        $this->technicianSession($this->newUser(), UPDATE | CREATE);
        $this->assertFalse(PluginGrcmanagerSecurityIncident::canView());
    }

    /**
     * Hors du groupe sécurité réglé dans le plugin : refus avec un message qui nomme le groupe (la
     * page de la liste s'ouvrait vide, le menu disparaissait, sans explication). Membre du groupe :
     * aucun refus.
     */
    public function testOutsideTheSecurityGroupTheRefusalSaysWhy(): void
    {
        $groupName = 'PHPUnit 1625 cellule ' . bin2hex(random_bytes(3));
        $groupId = (int) (new Group())->add(['name' => $groupName, 'entities_id' => 0, 'is_recursive' => 1]);
        $memberId = $this->newUser();
        (new Group_User())->add(['groups_id' => $groupId, 'users_id' => $memberId]);
        IncidentSecurityGroup::save($groupId);

        $this->technicianSession($this->newUser(), PluginGrcmanagerSecurityIncident::READALL);
        $this->assertFalse(PluginGrcmanagerSecurityIncident::canView());
        try {
            IncidentSecurityGroup::checkAccess();
            $this->fail('Hors du groupe sécurité, la page doit être refusée.');
        } catch (AccessDeniedHttpException $exception) {
            $this->assertStringContainsString($groupName, (string) $exception->getMessageToDisplay());
        }

        $this->technicianSession($memberId, PluginGrcmanagerSecurityIncident::READALL);
        $this->assertTrue(PluginGrcmanagerSecurityIncident::canView());
        IncidentSecurityGroup::checkAccess();
    }
}
