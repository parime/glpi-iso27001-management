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

use Computer;
use GlpiPlugin\Grcmanager\AssetSecurity360;
use GlpiPlugin\Grcmanager\Feature\Security360CoreSourcesFeature as Sources;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\Security360\Security360Rules as Rules;
use PluginGrcmanagerSecurityIncident;
use PluginGrcmanagerSecurityIncident_Item;

/**
 * Issue #1513 (couverture) : sources principales de la vue Sécurité 360° d'un actif (risques liés,
 * incidents de sécurité liés, vulnérabilités, chiffrement, conformité de configuration, contrôleur
 * de gestion). État calculé d'après les données (critique, à surveiller, conforme), discrètes sans
 * données, rien sans le droit de lecture ni hors des entités de la session.
 */
final class Security360CoreSourcesTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    private int $entity = 0;

    private int $hiddenEntity = 0;

    private Computer $server;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $this->entity = $this->createTestEntity(0, 'PHPU-1513 360');
        $this->hiddenEntity = $this->createTestEntity(0, 'PHPU-1513 360 hidden');
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->entity]);
        $_SESSION['glpiactive_entity'] = $this->entity;
        AssetSecurity360::reset();
        $this->server = new Computer();
        $id = (int) $this->server->add(['name' => 'PHPU-1513-SRV', 'entities_id' => $this->entity]);
        $this->assertTrue($this->server->getFromDB($id));
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        AssetSecurity360::reset();
        parent::tearDown();
    }

    private function linkedRisk(string $title, string $probability, string $impact, int $entity): int
    {
        global $DB;

        $id = (int) (new Risk())->add([
            'title' => $title, 'probability' => $probability, 'impact' => $impact, 'entities_id' => $entity,
        ]);
        if ($id <= 0) {
            // Entité hors session : posé directement, comme une donnée d'une autre filiale.
            $DB->insert(Risk::getTable(), [
                'title' => $title, 'probability' => $probability, 'impact' => $impact, 'risk_level' => 'critical',
                'entities_id' => $entity,
            ]);
            $id = (int) $DB->insertId();
        }
        $DB->insert('glpi_plugin_grcmanager_risks_items', [
            'plugin_grcmanager_risks_id' => $id, 'itemtype' => Computer::class, 'items_id' => $this->server->getID(),
        ]);

        return $id;
    }

    private function linkedIncident(string $name, int $status, int $priority): int
    {
        $id = (int) (new PluginGrcmanagerSecurityIncident())->add([
            'name' => $name, 'content' => 'PHPU-1513', 'entities_id' => $this->entity, 'priority' => $priority,
        ]);
        $this->assertGreaterThan(0, $id);
        global $DB;
        $DB->update(PluginGrcmanagerSecurityIncident::getTable(), ['status' => $status], ['id' => $id]);
        $this->assertGreaterThan(0, (int) (new PluginGrcmanagerSecurityIncident_Item())->add([
            'plugin_grcmanager_securityincidents_id' => $id,
            'itemtype'                               => Computer::class,
            'items_id'                               => $this->server->getID(),
        ]));

        return $id;
    }

    public function testSourcesStayDiscreetWithoutData(): void
    {
        $this->assertNull(Sources::risks($this->server));
        $this->assertNull(Sources::incidents($this->server));
        $this->assertNull(Sources::encryption($this->server), 'aucun volume inventorié');
        $this->assertNull(Sources::configuration($this->server), 'aucun rapport de configuration');
        $this->assertNull(Sources::managementController($this->server), 'aucun contrôleur de gestion');
    }

    public function testLinkedRisksGiveTheWorstLevelOfTheSession(): void
    {
        $this->linkedRisk('PHPU-1513 medium', 'possible', 'medium', $this->entity);
        $medium = Sources::risks($this->server);
        $this->assertNotNull($medium);
        $this->assertSame(Rules::STATUS_WARNING, $medium['status']);
        $this->assertSame(['PHPU-1513 medium'], $medium['facts']);

        // Un risque critique d'une autre filiale ne change rien.
        $this->linkedRisk('PHPU-1513 hidden', 'certain', 'critical', $this->hiddenEntity);
        $this->assertSame(Rules::STATUS_WARNING, Sources::risks($this->server)['status']);
        $this->assertNotContains('PHPU-1513 hidden', Sources::risks($this->server)['facts']);

        $this->linkedRisk('PHPU-1513 high', 'certain', 'critical', $this->entity);
        $high = Sources::risks($this->server);
        $this->assertSame(Rules::STATUS_CRITICAL, $high['status']);
        $this->assertCount(2, $high['facts']);
        $this->assertStringContainsString('id=' . $this->server->getID(), $high['url']);

        // Sans le droit de lire le registre : la source disparaît.
        $_SESSION['glpiactiveprofile'][Risk::$rightname] = 0;
        $this->assertNull(Sources::risks($this->server));
    }

    public function testLinkedIncidentsAreCriticalOnlyWhenAnOpenOneIsUrgent(): void
    {
        $closed = $this->linkedIncident('PHPU-1513 closed', PluginGrcmanagerSecurityIncident::CLOSED, 5);
        $done = Sources::incidents($this->server);
        $this->assertNotNull($done);
        $this->assertSame(Rules::STATUS_OK, $done['status'], 'incident clos : rien à traiter');

        $this->linkedIncident('PHPU-1513 open low', PluginGrcmanagerSecurityIncident::INCOMING, 2);
        $open = Sources::incidents($this->server);
        $this->assertSame(Rules::STATUS_WARNING, $open['status']);
        $this->assertSame(['PHPU-1513 open low'], $open['facts']);

        $this->linkedIncident('PHPU-1513 open urgent', PluginGrcmanagerSecurityIncident::INCOMING, 5);
        $urgent = Sources::incidents($this->server);
        $this->assertSame(Rules::STATUS_CRITICAL, $urgent['status']);
        $this->assertNotContains('PHPU-1513 closed', $urgent['facts']);
        $this->assertGreaterThan(0, $closed);

        // Sans le droit de lire les incidents : la source disparaît.
        $_SESSION['glpiactiveprofile'][PluginGrcmanagerSecurityIncident::$rightname] = 0;
        $this->assertNull(Sources::incidents($this->server));
    }
}
