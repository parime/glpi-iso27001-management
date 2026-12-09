<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * Portions Copyright (C) 2026 Teguh DHAMAR (NMS Integration)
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
use GlpiPlugin\Grcmanager\AssetClassification;
use GlpiPlugin\Grcmanager\Install\ZabbixTables;
use GlpiPlugin\Grcmanager\Services\Monitoring\PrtgDriver;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixClient;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixConfig;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixRules as Rules;
use GlpiPlugin\Grcmanager\Tests\Mock\MockPrtg;
use GlpiPlugin\Grcmanager\ZabbixMonitoring;
use PluginGrcmanagerSecurityIncident;

/**
 * Issue #1284 : module « Supervision (NMS) » lu par le pilote PRTG, contre le faux serveur écrit
 * d'après la documentation officielle (aucun appel réseau), sur des actifs fictifs d'une entité de
 * test. Rapprochement par le nom, équipement en pause, acquittement lu, colonne « source ». Aucun
 * libellé traduit n'est comparé : même résultat en anglais et en français.
 */
final class PrtgMonitoringTest extends GrcmanagerIntegrationTestCase
{
    private const URL = 'https://prtg.example.test';

    private int $entity;

    /** Issue #1400 : instant figé, partagé par le faux serveur et par le code lu. */
    private int $now;

    /** Rapproché par son nom de l'équipement 2001 (srv-web01, capteurs Down). */
    private int $web;

    /** Rapproché par son nom de l'équipement 2003, en pause dans PRTG. */
    private int $printer;

    /** @var array<string, mixed> */
    private array $savedSession;

    protected function setUp(): void
    {
        parent::setUp();
        ZabbixMonitoring::reset();
        $this->now = $this->freezeClock();
        $this->savedSession = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
        ];
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo PRTG ' . random_int(1000, 9999));
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->entity]);
        $_SESSION['glpiactive_entity'] = $this->entity;

        global $DB;
        $this->web = (int) (new Computer())->add(['name' => 'srv-web01', 'entities_id' => $this->entity]);
        $this->printer = (int) (new Computer())->add(['name' => 'Printer floor 2', 'entities_id' => $this->entity]);
        $this->assertGreaterThan(0, $this->web);
        $this->assertGreaterThan(0, $this->printer);
        foreach ([$this->web, $this->printer] as $id) {
            $DB->insert(AssetClassification::getTable(), [
                'itemtype' => Computer::class, 'items_id' => $id, 'availability' => 'high',
            ]);
        }

        $saved = ZabbixConfig::save(self::URL, MockPrtg::VIEWER_KEY, false, $this->entity, false, 'prtg');
        $this->assertTrue($saved['saved']);
    }

    protected function tearDown(): void
    {
        // Retour à l'outil par défaut ; la clé fictive est effacée.
        Config::setConfigurationValues(ZabbixConfig::CONTEXT, [
            ZabbixConfig::TYPE_KEY     => 'zabbix',
            ZabbixConfig::PRTG_URL_KEY => '',
            ZabbixConfig::PRTG_KEY_KEY => '',
        ]);
        foreach ($this->savedSession as $key => $value) {
            $_SESSION[$key] = $value;
        }
        ZabbixMonitoring::reset();
        parent::tearDown();
    }

    private function driver(string $key = MockPrtg::VIEWER_KEY): PrtgDriver
    {
        $server = new MockPrtg($this->now);

        return new PrtgDriver(
            self::URL,
            $key,
            static fn (string $method, string $url, array $headers, ?string $body): array => $server->handle(
                $method,
                (string) parse_url($url, PHP_URL_PATH),
                (string) parse_url($url, PHP_URL_QUERY),
                $headers
            )
        );
    }

    public function testTheConfiguredTypeGivesThePrtgDriver(): void
    {
        $this->assertSame('prtg', ZabbixConfig::type());
        $this->assertTrue(ZabbixConfig::isConfigured());
        $this->assertInstanceOf(PrtgDriver::class, ZabbixConfig::driver());
        $this->assertSame(self::URL, ZabbixConfig::prtgUrl());
        // La clé est chiffrée en base, jamais en clair.
        $stored = Config::getConfigurationValues(ZabbixConfig::CONTEXT, [ZabbixConfig::PRTG_KEY_KEY]);
        $this->assertNotSame(MockPrtg::VIEWER_KEY, (string) ($stored[ZabbixConfig::PRTG_KEY_KEY] ?? ''));
        $this->assertContains(ZabbixConfig::PRTG_KEY_KEY, ZabbixConfig::SECURED);
    }

    public function testSavingKeepsTheOtherToolsSettings(): void
    {
        // Une adresse refusée n'est pas enregistrée ; une clé vide garde celle enregistrée.
        $refused = ZabbixConfig::save('ftp://prtg.example.test', '', false, $this->entity, false, 'prtg');
        $this->assertFalse($refused['saved']);
        $this->assertTrue(ZabbixConfig::save(self::URL, '', false, $this->entity, false, 'prtg')['saved']);
        $this->assertTrue(ZabbixConfig::hasPrtgKey());
        // Effacement de la clé : la connexion n'est plus configurée.
        $this->assertTrue(ZabbixConfig::save(self::URL, '', true, $this->entity, false, 'prtg')['saved']);
        $this->assertFalse(ZabbixConfig::hasPrtgKey());
        $this->assertFalse(ZabbixConfig::isConfigured());
    }

    public function testErrorMessagesAreThoseOfPrtg(): void
    {
        $codes = [
            ZabbixClient::ERROR_CONFIG, ZabbixClient::ERROR_UNAUTHORIZED, ZabbixClient::ERROR_FORBIDDEN,
            ZabbixClient::ERROR_INTERNAL, ZabbixClient::ERROR_UNREACHABLE, ZabbixClient::ERROR_METHOD,
        ];
        foreach ($codes as $code) {
            $message = ZabbixMonitoring::errorMessage($code, 'prtg');
            $this->assertNotSame('', $message);
            foreach (['zabbix', 'opmanager', 'librenms'] as $other) {
                $this->assertNotSame(ZabbixMonitoring::errorMessage($code, $other), $message, $code);
            }
        }
    }

    public function testReadStoresDevicesSensorsInAlarmAndSource(): void
    {
        global $DB;

        $result = ZabbixMonitoring::read($this->driver());
        $this->assertSame('', $result['error']);
        $this->assertSame(4, $result['hosts']);
        // Cinq capteurs en alarme, dont un sur un équipement que la clé ne voit pas.
        $this->assertSame(5, $result['problems']);
        $this->assertSame(0, $result['services']);
        $this->assertSame(MockPrtg::VERSION, ZabbixConfig::lastRead()['version']);
        $this->assertSame(4, countElementsInTable(ZabbixTables::HOSTS, [
            'entities_id' => $this->entity, 'source' => 'prtg',
        ]));
        $acknowledged = $DB->request([
            'FROM'  => ZabbixTables::PROBLEMS,
            'WHERE' => ['entities_id' => $this->entity, 'eventid' => '3002'],
        ])->current();
        $this->assertIsArray($acknowledged);
        $this->assertSame(1, (int) $acknowledged['is_acknowledged']);
        $this->assertSame('prtg', (string) $acknowledged['source']);
        $this->assertSame('3002', (string) $acknowledged['problem_code']);

        $page = ZabbixMonitoring::pageData();
        $this->assertFalse($page['sla_capable']);
        $this->assertSame('Paessler PRTG', $page['nms']);
        $rows = [];
        foreach ($page['rows'] as $row) {
            if ($row['itemtype'] === Computer::class) {
                $rows[$row['id']] = $row;
            }
        }
        // L'état « Down » d'un équipement PRTG résume ses capteurs : supervisé, pas injoignable ;
        // ses deux capteurs Down (dont un acquitté) sont des problèmes graves ouverts.
        $this->assertArrayHasKey($this->web, $rows);
        $this->assertSame(Rules::STATUS_MONITORED, $rows[$this->web]['status']);
        $this->assertSame(2, $rows[$this->web]['open_high']);
        // En pause dans PRTG : non supervisé.
        $this->assertArrayHasKey($this->printer, $rows);
        $this->assertSame(Rules::STATUS_DISABLED, $rows[$this->printer]['status']);

        $ping = array_values(array_filter(
            $page['problems'],
            static fn (array $row): bool => $row['eventid'] === '3001'
        ))[0];
        $incidentId = ZabbixMonitoring::proposeIncident($ping['id']);
        $this->assertGreaterThan(0, $incidentId);
        $incident = new PluginGrcmanagerSecurityIncident();
        $this->assertTrue($incident->getFromDB($incidentId));
        $this->assertSame('prtg:3001', $incident->fields['external_id']);
    }

    public function testRefusedReadingReplacesNothing(): void
    {
        $this->assertSame('', ZabbixMonitoring::read($this->driver())['error']);
        foreach (
            [
                MockPrtg::FORBIDDEN_KEY => ZabbixClient::ERROR_FORBIDDEN,
                'mockunknownkey'        => ZabbixClient::ERROR_UNAUTHORIZED,
            ] as $key => $error
        ) {
            $this->assertSame($error, ZabbixMonitoring::read($this->driver($key))['error']);
            $this->assertSame(4, countElementsInTable(ZabbixTables::HOSTS, [
                'entities_id' => $this->entity, 'source' => 'prtg',
            ]));
            $this->assertSame($error, ZabbixConfig::lastRead()['error']);
        }
    }
}
