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
use GlpiPlugin\Grcmanager\Services\Monitoring\LibreNmsDriver;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixClient;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixConfig;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixRules as Rules;
use GlpiPlugin\Grcmanager\Tests\Mock\MockLibreNms;
use GlpiPlugin\Grcmanager\ZabbixMonitoring;
use PluginGrcmanagerSecurityIncident;

/**
 * Issue #1284 : module « Supervision (NMS) » lu par le pilote LibreNMS, contre le faux serveur écrit
 * d'après la documentation officielle (aucun appel réseau), sur des actifs fictifs d'une entité de
 * test. Rapprochement par le numéro de série, acquittement lu, colonne « source ». Aucun libellé
 * traduit n'est comparé : même résultat en anglais et en français.
 */
final class LibreNmsMonitoringTest extends GrcmanagerIntegrationTestCase
{
    private const URL = 'https://librenms.example.test';

    private int $entity;

    /** Issue #1400 : instant figé, partagé par le faux serveur et par le code lu. */
    private int $now;

    /** Rapproché par son numéro de série avec l'équipement 1 du faux serveur (nom différent). */
    private int $bySerial;

    /** Rapproché par son nom avec l'équipement 2 (core-sw01.example.test). */
    private int $byName;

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
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo LibreNMS ' . random_int(1000, 9999));
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->entity]);
        $_SESSION['glpiactive_entity'] = $this->entity;

        global $DB;
        $this->bySerial = (int) (new Computer())->add([
            'name' => 'PhpUnitDemo-web', 'serial' => 'SN-DEMO-0001', 'entities_id' => $this->entity,
        ]);
        $this->byName = (int) (new Computer())->add(['name' => 'core-sw01', 'entities_id' => $this->entity]);
        $this->assertGreaterThan(0, $this->bySerial);
        $this->assertGreaterThan(0, $this->byName);
        foreach ([$this->bySerial, $this->byName] as $id) {
            $DB->insert(AssetClassification::getTable(), [
                'itemtype' => Computer::class, 'items_id' => $id, 'availability' => 'high',
            ]);
        }

        $saved = ZabbixConfig::save(self::URL, MockLibreNms::VIEWER_TOKEN, false, $this->entity, false, 'librenms');
        $this->assertTrue($saved['saved']);
    }

    protected function tearDown(): void
    {
        // Retour à l'outil par défaut ; le jeton fictif est effacé.
        Config::setConfigurationValues(ZabbixConfig::CONTEXT, [
            ZabbixConfig::TYPE_KEY           => 'zabbix',
            ZabbixConfig::LIBRENMS_URL_KEY   => '',
            ZabbixConfig::LIBRENMS_TOKEN_KEY => '',
        ]);
        foreach ($this->savedSession as $key => $value) {
            $_SESSION[$key] = $value;
        }
        ZabbixMonitoring::reset();
        parent::tearDown();
    }

    private function driver(string $token = MockLibreNms::VIEWER_TOKEN): LibreNmsDriver
    {
        $server = new MockLibreNms($this->now);

        return new LibreNmsDriver(
            self::URL,
            $token,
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

    public function testTheConfiguredTypeGivesTheLibreNmsDriver(): void
    {
        $this->assertSame('librenms', ZabbixConfig::type());
        $this->assertTrue(ZabbixConfig::isConfigured());
        $this->assertInstanceOf(LibreNmsDriver::class, ZabbixConfig::driver());
        $this->assertSame(self::URL, ZabbixConfig::libreNmsUrl());
        // Le jeton est chiffré en base, jamais en clair.
        $stored = Config::getConfigurationValues(ZabbixConfig::CONTEXT, [ZabbixConfig::LIBRENMS_TOKEN_KEY]);
        $this->assertNotSame(
            MockLibreNms::VIEWER_TOKEN,
            (string) ($stored[ZabbixConfig::LIBRENMS_TOKEN_KEY] ?? '')
        );
        $this->assertContains(ZabbixConfig::LIBRENMS_TOKEN_KEY, ZabbixConfig::SECURED);
    }

    public function testSavingKeepsTheOtherToolsSettings(): void
    {
        // Une adresse refusée n'est pas enregistrée ; un jeton vide garde celui enregistré.
        $refused = ZabbixConfig::save('ftp://librenms.example.test', '', false, $this->entity, false, 'librenms');
        $this->assertFalse($refused['saved']);
        $this->assertTrue(ZabbixConfig::save(self::URL, '', false, $this->entity, false, 'librenms')['saved']);
        $this->assertTrue(ZabbixConfig::hasLibreNmsToken());
        // Effacement du jeton : la connexion n'est plus configurée.
        $this->assertTrue(ZabbixConfig::save(self::URL, '', true, $this->entity, false, 'librenms')['saved']);
        $this->assertFalse(ZabbixConfig::hasLibreNmsToken());
        $this->assertFalse(ZabbixConfig::isConfigured());
    }

    public function testErrorMessagesAreThoseOfLibreNms(): void
    {
        $codes = [
            ZabbixClient::ERROR_CONFIG, ZabbixClient::ERROR_UNAUTHORIZED, ZabbixClient::ERROR_FORBIDDEN,
            ZabbixClient::ERROR_INTERNAL, ZabbixClient::ERROR_UNREACHABLE, ZabbixClient::ERROR_METHOD,
        ];
        foreach ($codes as $code) {
            $message = ZabbixMonitoring::errorMessage($code, 'librenms');
            $this->assertNotSame('', $message);
            $this->assertNotSame(ZabbixMonitoring::errorMessage($code, 'zabbix'), $message, $code);
            $this->assertNotSame(ZabbixMonitoring::errorMessage($code, 'opmanager'), $message, $code);
        }
    }

    public function testReadStoresHostsAlertsAndSource(): void
    {
        global $DB;

        $result = ZabbixMonitoring::read($this->driver());
        $this->assertSame('', $result['error']);
        $this->assertSame(4, $result['hosts']);
        $this->assertSame(4, $result['problems']);
        $this->assertSame(0, $result['services']);
        $this->assertSame(MockLibreNms::VERSION, ZabbixConfig::lastRead()['version']);
        $this->assertSame(4, countElementsInTable(ZabbixTables::HOSTS, [
            'entities_id' => $this->entity, 'source' => 'librenms',
        ]));
        $this->assertSame(4, countElementsInTable(ZabbixTables::PROBLEMS, [
            'entities_id' => $this->entity, 'source' => 'librenms',
        ]));
        $acknowledged = $DB->request([
            'FROM'  => ZabbixTables::PROBLEMS,
            'WHERE' => ['entities_id' => $this->entity, 'eventid' => '12'],
        ])->current();
        $this->assertIsArray($acknowledged);
        $this->assertSame(1, (int) $acknowledged['is_acknowledged']);
        $this->assertSame('2', (string) $acknowledged['problem_code']);

        $page = ZabbixMonitoring::pageData();
        $this->assertFalse($page['sla_capable']);
        $this->assertFalse($page['observed_times']);
        $this->assertSame('LibreNMS', $page['nms']);
        $rows = [];
        foreach ($page['rows'] as $row) {
            if ($row['itemtype'] === Computer::class) {
                $rows[$row['id']] = $row;
            }
        }
        // Numéro de série : l'équipement 1 (srv-web01) est rapproché d'un ordinateur d'un autre nom.
        $this->assertArrayHasKey($this->bySerial, $rows);
        $this->assertSame(Rules::STATUS_MONITORED, $rows[$this->bySerial]['status']);
        // status 0 dans LibreNMS : supervisé mais injoignable, avec l'alerte critique ouverte.
        $this->assertArrayHasKey($this->byName, $rows);
        $this->assertSame(Rules::STATUS_UNAVAILABLE, $rows[$this->byName]['status']);
        $this->assertSame(1, $rows[$this->byName]['open_high']);

        $critical = array_values(array_filter(
            $page['problems'],
            static fn (array $row): bool => $row['eventid'] === '11'
        ))[0];
        $incidentId = ZabbixMonitoring::proposeIncident($critical['id']);
        $this->assertGreaterThan(0, $incidentId);
        $incident = new PluginGrcmanagerSecurityIncident();
        $this->assertTrue($incident->getFromDB($incidentId));
        $this->assertSame('librenms:11', $incident->fields['external_id']);
    }

    public function testRefusedReadingReplacesNothing(): void
    {
        $this->assertSame('', ZabbixMonitoring::read($this->driver())['error']);
        $result = ZabbixMonitoring::read($this->driver(MockLibreNms::FORBIDDEN_TOKEN));
        $this->assertSame(ZabbixClient::ERROR_FORBIDDEN, $result['error']);
        $this->assertSame(4, countElementsInTable(ZabbixTables::HOSTS, [
            'entities_id' => $this->entity, 'source' => 'librenms',
        ]));
        $this->assertSame(ZabbixClient::ERROR_FORBIDDEN, ZabbixConfig::lastRead()['error']);
    }
}
