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
use Config;
use Migration;
use GlpiPlugin\Grcmanager\AssetClassification;
use GlpiPlugin\Grcmanager\Install\ZabbixTables;
use GlpiPlugin\Grcmanager\Services\Monitoring\OpManagerDriver;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixConfig;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixRules as Rules;
use GlpiPlugin\Grcmanager\Tests\Mock\MockOpManager;
use GlpiPlugin\Grcmanager\ZabbixMonitoring;
use PluginGrcmanagerSecurityIncident;

/**
 * Issue #1254 : module « Supervision (NMS) » lu par le pilote OpManager, contre le faux serveur écrit
 * d'après la documentation officielle (aucun appel réseau), sur des actifs fictifs d'une entité de
 * test. Identifiants textuels (noms d'équipement) et colonne « source ».
 */
final class OpManagerMonitoringTest extends GrcmanagerIntegrationTestCase
{
    private const URL = 'https://opmanager.example.test:8061';

    private int $entity;

    private int $computer;

    /** @var array<string, mixed> */
    private array $savedSession;

    protected function setUp(): void
    {
        parent::setUp();
        ZabbixMonitoring::reset();
        $this->savedSession = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
        ];
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo OpManager ' . random_int(1000, 9999));
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->entity]);
        $_SESSION['glpiactive_entity'] = $this->entity;

        global $DB;
        // Rapproché par son nom avec l'équipement « srv-web01.example.test » du faux serveur.
        $this->computer = (int) (new Computer())->add(['name' => 'srv-web01', 'entities_id' => $this->entity]);
        $this->assertGreaterThan(0, $this->computer);
        $DB->insert(AssetClassification::getTable(), [
            'itemtype' => Computer::class, 'items_id' => $this->computer, 'availability' => 'high',
        ]);

        $saved = ZabbixConfig::save(self::URL, MockOpManager::VIEWER_KEY, false, $this->entity, false, 'opmanager');
        $this->assertTrue($saved['saved']);
    }

    protected function tearDown(): void
    {
        // Retour à l'outil par défaut ; la clé fictive est effacée.
        Config::setConfigurationValues(ZabbixConfig::CONTEXT, [
            ZabbixConfig::TYPE_KEY          => 'zabbix',
            ZabbixConfig::OPMANAGER_URL_KEY => '',
            ZabbixConfig::OPMANAGER_KEY_KEY => '',
        ]);
        foreach ($this->savedSession as $key => $value) {
            $_SESSION[$key] = $value;
        }
        ZabbixMonitoring::reset();
        parent::tearDown();
    }

    private function driver(): OpManagerDriver
    {
        $server = new MockOpManager(time());

        return new OpManagerDriver(
            self::URL,
            MockOpManager::VIEWER_KEY,
            static function (string $method, string $url, array $headers, ?string $body) use ($server): array {
                $query = [];
                parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

                return $server->handle(
                    $method,
                    (string) parse_url($url, PHP_URL_PATH),
                    array_map('strval', $query),
                    $headers
                );
            }
        );
    }

    public function testTheConfiguredTypeGivesTheOpManagerDriver(): void
    {
        $this->assertSame('opmanager', ZabbixConfig::type());
        $this->assertTrue(ZabbixConfig::isConfigured());
        $this->assertInstanceOf(OpManagerDriver::class, ZabbixConfig::driver());
        // La clé est chiffrée en base, jamais en clair.
        $stored = Config::getConfigurationValues(ZabbixConfig::CONTEXT, [ZabbixConfig::OPMANAGER_KEY_KEY]);
        $this->assertNotSame(MockOpManager::VIEWER_KEY, (string) ($stored[ZabbixConfig::OPMANAGER_KEY_KEY] ?? ''));
    }

    public function testReadStoresTextIdentifiersAndSource(): void
    {
        $result = ZabbixMonitoring::read($this->driver());
        $this->assertSame('', $result['error']);
        $this->assertSame(3, $result['hosts']);
        $this->assertSame(4, $result['problems']);
        $this->assertSame(0, $result['services']);
        $this->assertSame(3, countElementsInTable(ZabbixTables::HOSTS, [
            'entities_id' => $this->entity, 'source' => 'opmanager',
        ]));
        $this->assertSame(1, countElementsInTable(ZabbixTables::HOSTS, [
            'entities_id' => $this->entity, 'hostid' => 'srv-web01.example.test',
        ]));

        $page = ZabbixMonitoring::pageData();
        $this->assertFalse($page['sla_capable']);
        $this->assertSame('ManageEngine OpManager', $page['nms']);
        $web = null;
        foreach ($page['rows'] as $row) {
            if ($row['itemtype'] === Computer::class && $row['id'] === $this->computer) {
                $web = $row;
            }
        }
        $this->assertNotNull($web);
        $this->assertSame(Rules::STATUS_MONITORED, $web['status']);
        $this->assertSame(1, $web['open_high']);

        $high = array_values(array_filter(
            $page['problems'],
            static fn (array $row): bool => $row['eventid'] === '1001'
        ))[0];
        $incidentId = ZabbixMonitoring::proposeIncident($high['id']);
        $this->assertGreaterThan(0, $incidentId);
        $incident = new PluginGrcmanagerSecurityIncident();
        $this->assertTrue($incident->getFromDB($incidentId));
        $this->assertSame('opmanager:1001', $incident->fields['external_id']);
    }

    public function testMigrationKeepsTheColumnsIdempotent(): void
    {
        global $DB;

        $migration = new Migration(PLUGIN_GRCMANAGER_VERSION);
        ZabbixTables::migrate($migration);
        ZabbixTables::migrate($migration);
        foreach ([ZabbixTables::HOSTS, ZabbixTables::PROBLEMS, ZabbixTables::SERVICES] as $table) {
            $this->assertTrue($DB->fieldExists($table, 'source'), $table);
        }
    }
}
