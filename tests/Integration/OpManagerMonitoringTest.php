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
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessItem;
use GlpiPlugin\Grcmanager\Install\OpManagerAlarmTables;
use GlpiPlugin\Grcmanager\Install\ZabbixTables;
use GlpiPlugin\Grcmanager\Services\Monitoring\OpManagerAlarmMemory;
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

    /** Issue #1400 : instant figé, partagé par le faux serveur et par le code lu. */
    private int $now;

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
            'glpi_currenttime'          => $_SESSION['glpi_currenttime'] ?? null,
        ];
        $this->now = $this->freezeClock();
        OpManagerAlarmMemory::forget();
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
        OpManagerAlarmMemory::forget();
        ZabbixMonitoring::reset();
        parent::tearDown();
    }

    private function driver(?MockOpManager $server = null, string $key = MockOpManager::VIEWER_KEY): OpManagerDriver
    {
        $server ??= new MockOpManager($this->now);

        return new OpManagerDriver(
            self::URL,
            $key,
            static function (string $method, string $url, array $headers, ?string $body) use ($server): array {
                $query = [];
                parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

                return $server->handle(
                    $method,
                    (string) parse_url($url, PHP_URL_PATH),
                    array_map('strval', $query),
                    $headers
                );
            },
            OpManagerAlarmMemory::observe(...)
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
        $this->assertSame(5, $result['hosts']);
        $this->assertSame(7, $result['problems']);
        $this->assertSame(0, $result['services']);
        $this->assertSame(5, countElementsInTable(ZabbixTables::HOSTS, [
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
        // Issue #1281 : code du problème (récurrence) et mémoire des alarmes, rejouables.
        $this->assertTrue($DB->fieldExists(ZabbixTables::PROBLEMS, 'problem_code'));
        OpManagerAlarmTables::install('unsigned', 'utf8mb4', 'utf8mb4_unicode_ci');
        OpManagerAlarmTables::migrate($migration);
        $this->assertTrue($DB->tableExists(OpManagerAlarmTables::ALARMS));
        $this->assertTrue($DB->fieldExists(OpManagerAlarmTables::ALARMS, 'date_first_seen'));
    }

    /**
     * Issue #1281 : une alarme vue ouverte puis effacée a un début et une fin observés, sa gravité
     * vue ouverte, et entre dans la comparaison au RTO ; la même alarme qui revient (appareil +
     * alarmcode) est comptée ; repli de rattachement des VM par displayName.
     */
    public function testObservedStartAndEndCoverClearedAlarmsInRto(): void
    {
        global $DB;

        $vm = (int) (new Computer())->add(['name' => 'vm-app01', 'entities_id' => $this->entity]);
        $this->assertGreaterThan(0, $vm);
        $process = (int) (new BusinessProcess())->add([
            'name' => 'PhpUnitDemo OpManager process ' . random_int(1000, 9999),
            'entities_id' => $this->entity, 'rto_hours' => 1,
        ]);
        $this->assertGreaterThan(0, $process);
        $DB->insert(BusinessProcessItem::getTable(), [
            'plugin_grcmanager_businessprocesses_id' => $process,
            'itemtype' => Computer::class, 'items_id' => $vm,
        ]);

        // Première lecture : l'alarme 1005 de la VM (deviceName de l'hôte VMware) est ouverte.
        $start = $this->now - 4 * 3600;
        $server = new MockOpManager($start);
        $_SESSION['glpi_currenttime'] = date('Y-m-d H:i:s', $start);
        $this->assertSame('', ZabbixMonitoring::read($this->driver($server))['error']);
        $this->assertSame(1, countElementsInTable(OpManagerAlarmTables::ALARMS, [
            'alarmid' => '1005', 'hostid' => 'vm-app01.example.test', 'date_cleared' => null,
        ]));

        // Effacée dans OpManager, puis deuxième lecture trois heures plus tard.
        $server->clearAlarm('1005', $start + 2 * 3600);
        $server->setNow($start + 3 * 3600);
        $_SESSION['glpi_currenttime'] = date('Y-m-d H:i:s', $start + 3 * 3600);
        ZabbixMonitoring::reset();
        $this->assertSame('', ZabbixMonitoring::read($this->driver($server))['error']);

        $stored = $DB->request([
            'FROM'  => ZabbixTables::PROBLEMS,
            'WHERE' => ['entities_id' => $this->entity, 'eventid' => '1005'],
        ])->current();
        $this->assertIsArray($stored);
        $this->assertSame('vm-app01.example.test', $stored['hostid']);
        $this->assertSame(0, (int) $stored['is_open']);
        $this->assertSame(Rules::SEVERITY_HIGH, (int) $stored['severity']);
        $this->assertSame(date('Y-m-d H:i:s', $start - 1800), $stored['date_problem']);
        $this->assertSame(date('Y-m-d H:i:s', $start + 3 * 3600), $stored['date_recovery']);
        $this->assertSame('CPU_UTIL', $stored['problem_code']);

        $page = ZabbixMonitoring::pageData();
        $row = null;
        foreach ($page['rows'] as $candidate) {
            if ($candidate['itemtype'] === Computer::class && $candidate['id'] === $vm) {
                $row = $candidate;
            }
        }
        $this->assertNotNull($row);
        $this->assertSame(Rules::STATUS_MONITORED, $row['status']);
        // Arrêt observé de 3 h 30, RTO d'une heure : écart, alors que l'alarme est effacée.
        $this->assertSame(0, $row['open_high']);
        $this->assertSame(7 * 1800, $row['longest']);
        $this->assertTrue($row['rto_gap']);
        $this->assertTrue($page['observed_times']);

        // Récurrence : 1001 et 1007 = même appareil, même alarmcode.
        $problems = array_column($page['problems'], null, 'eventid');
        $this->assertSame(2, $problems['1001']['recurrences']);
        $this->assertSame(1, $problems['1005']['recurrences']);
    }

    public function testTruncatedReadingIsReported(): void
    {
        $result = ZabbixMonitoring::read($this->driver(null, MockOpManager::HISTORY_KEY));
        $this->assertSame('', $result['error']);
        $this->assertTrue($result['truncated']);
        $lastRead = ZabbixConfig::lastRead();
        $this->assertSame(7 + MockOpManager::HISTORY_ALARMS, $lastRead['alarms_total']);
        $this->assertSame(OpManagerDriver::MAX_ALARMS, ZabbixMonitoring::pageData()['alarms_limit']);

        // « Effacer les lectures » oublie aussi les alarmes observées.
        $this->assertGreaterThan(0, countElementsInTable(OpManagerAlarmTables::ALARMS));
        $this->assertTrue(ZabbixMonitoring::clear());
        $this->assertSame(0, countElementsInTable(OpManagerAlarmTables::ALARMS));
    }
}
