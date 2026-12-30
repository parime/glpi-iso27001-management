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
use GlpiPlugin\Grcmanager\Install\ZabbixTables;
use GlpiPlugin\Grcmanager\Services\Monitoring\CentreonDriver;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixClient;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixConfig;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixRules as Rules;
use GlpiPlugin\Grcmanager\Services\Settings\SecretBinding;
use GlpiPlugin\Grcmanager\Tests\Mock\MockCentreon;
use GlpiPlugin\Grcmanager\ZabbixMonitoring;
use Migration;

/**
 * Issue #1969 : module « Supervision (NMS) » lu par le pilote Centreon, contre le faux serveur écrit
 * d'après la spécification OpenAPI officielle (aucun appel réseau), sur des actifs fictifs d'une entité
 * de test. Aucun libellé traduit n'est comparé.
 */
final class CentreonMonitoringTest extends GrcmanagerIntegrationTestCase
{
    private const URL = 'https://centreon.example.test';

    private int $entity;

    private int $now;

    /** @var array<string, int> nom => identifiant de l'ordinateur */
    private array $computers = [];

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
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo Centreon ' . random_int(1000, 9999));
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->entity]);
        $_SESSION['glpiactive_entity'] = $this->entity;
        foreach (['srv-web01', 'srv-db01', 'sw-branch', 'srv-new', 'srv-app01'] as $name) {
            $this->computers[$name] = $this->computer($name);
        }
        $saved = ZabbixConfig::save(self::URL, MockCentreon::VIEWER_TOKEN, false, $this->entity, false, 'centreon');
        $this->assertTrue($saved['saved']);
    }

    protected function tearDown(): void
    {
        // Retour à l'outil par défaut ; le jeton fictif est effacé.
        Config::setConfigurationValues(ZabbixConfig::CONTEXT, [
            ZabbixConfig::TYPE_KEY           => 'zabbix',
            ZabbixConfig::CENTREON_URL_KEY   => '',
            ZabbixConfig::CENTREON_TOKEN_KEY => '',
        ]);
        foreach ($this->savedSession as $key => $value) {
            $_SESSION[$key] = $value;
        }
        ZabbixMonitoring::reset();
        parent::tearDown();
    }

    private function computer(string $name): int
    {
        $id = (int) (new Computer())->add(['name' => $name, 'entities_id' => $this->entity]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function driver(string $token = MockCentreon::VIEWER_TOKEN): CentreonDriver
    {
        $server = new MockCentreon($this->now);

        return new CentreonDriver(
            self::URL . CentreonDriver::DEFAULT_PATH,
            $token,
            static fn (string $method, string $url, array $headers): array => $server->handle(
                $method,
                (string) parse_url($url, PHP_URL_PATH),
                (string) parse_url($url, PHP_URL_QUERY),
                $headers
            )
        );
    }

    /**
     * Lignes de la page, par nom d'ordinateur de test.
     *
     * @param array<string, mixed> $page
     * @return array<string, array<string, mixed>>
     */
    private function rows(array $page): array
    {
        $rows = [];
        foreach ($page['rows'] as $row) {
            $name = $row['itemtype'] === Computer::class ? array_search($row['id'], $this->computers, true) : false;
            if ($name !== false) {
                $rows[$name] = $row;
            }
        }

        return $rows;
    }

    public function testTheConfiguredTypeGivesTheCentreonDriver(): void
    {
        $this->assertSame('centreon', ZabbixConfig::type());
        $this->assertTrue(ZabbixConfig::isConfigured());
        $this->assertInstanceOf(CentreonDriver::class, ZabbixConfig::driver());
        $this->assertSame(self::URL . '/centreon', ZabbixConfig::centreonUrl());
        // Le jeton est chiffré en base, jamais en clair.
        $stored = Config::getConfigurationValues(ZabbixConfig::CONTEXT, [ZabbixConfig::CENTREON_TOKEN_KEY]);
        $this->assertNotSame('', (string) $stored[ZabbixConfig::CENTREON_TOKEN_KEY]);
        $this->assertStringNotContainsString(
            MockCentreon::VIEWER_TOKEN,
            (string) $stored[ZabbixConfig::CENTREON_TOKEN_KEY]
        );
        $this->assertContains(ZabbixConfig::CENTREON_TOKEN_KEY, ZabbixConfig::SECURED);
    }

    public function testTheTokenIsBoundToItsServer(): void
    {
        $save = fn (string $url, string $token = '', bool $clear = false): array
            => ZabbixConfig::save($url, $token, $clear, $this->entity, false, 'centreon');

        $this->assertFalse($save('ftp://centreon.example.test')['saved']);
        $moved = $save('https://other.example.test');
        $this->assertFalse($moved['saved']);
        $this->assertSame(SecretBinding::ERROR_SECRET_REQUIRED, $moved['error'] ?? '');
        $this->assertSame(self::URL, ZabbixConfig::centreonRawUrl());
        // Même serveur, chemin écrit : le jeton est gardé.
        $this->assertTrue($save(self::URL . '/centreon')['saved']);
        $this->assertTrue(ZabbixConfig::hasCentreonToken());
        // Adresse vidée : le jeton part avec elle.
        $this->assertTrue($save('')['saved']);
        $this->assertFalse(ZabbixConfig::hasCentreonToken());
        $this->assertFalse(ZabbixConfig::isConfigured());
    }

    public function testErrorMessagesAreThoseOfCentreon(): void
    {
        $codes = [
            ZabbixClient::ERROR_CONFIG, ZabbixClient::ERROR_UNAUTHORIZED, ZabbixClient::ERROR_FORBIDDEN,
            ZabbixClient::ERROR_INTERNAL, ZabbixClient::ERROR_UNREACHABLE, ZabbixClient::ERROR_STATUS,
            ZabbixClient::ERROR_METHOD, ZabbixClient::ERROR_INVALID,
        ];
        foreach ($codes as $code) {
            $message = ZabbixMonitoring::errorMessage($code, 'centreon');
            $this->assertNotSame('', $message);
            foreach (['zabbix', 'opmanager', 'librenms', 'prtg'] as $other) {
                $this->assertNotSame(ZabbixMonitoring::errorMessage($code, $other), $message, $code);
            }
        }
    }

    public function testReadShowsStatesProblemsAndMaintenances(): void
    {
        global $DB;

        $result = ZabbixMonitoring::read($this->driver());
        $this->assertSame('', $result['error']);
        $this->assertSame(6, $result['hosts']);
        $this->assertSame(6, $result['problems']);
        $this->assertSame(0, $result['services']);
        $this->assertFalse($result['truncated']);
        $this->assertSame(MockCentreon::VERSION, ZabbixConfig::lastRead()['version']);
        $this->assertSame(6, countElementsInTable(ZabbixTables::HOSTS, [
            'entities_id' => $this->entity, 'source' => 'centreon',
        ]));

        $page = ZabbixMonitoring::pageData();
        $this->assertSame('Centreon', $page['nms']);
        $this->assertFalse($page['sla_capable']);
        $this->assertFalse($page['availability_capable']);
        $rows = $this->rows($page);
        $this->assertCount(5, $rows);

        // DOWN : injoignable, deux problèmes graves, disponibilité estimée entamée.
        $this->assertSame(Rules::STATUS_UNAVAILABLE, $rows['srv-web01']['status']);
        $this->assertSame(2, $rows['srv-web01']['open_high']);
        $this->assertLessThan(100.0, $rows['srv-web01']['availability']);
        // UNREACHABLE : un problème, mais ni injoignable ni indisponible.
        $this->assertSame(Rules::STATUS_MONITORED, $rows['sw-branch']['status']);
        $this->assertSame(0, $rows['sw-branch']['open_high']);
        $this->assertSame(1, $rows['sw-branch']['open_other']);
        $this->assertSame(100.0, $rows['sw-branch']['availability']);
        // PENDING : signalé, sans disponibilité inventée.
        $this->assertTrue($rows['srv-new']['pending']);
        $this->assertNull($rows['srv-new']['availability']);
        $this->assertFalse($rows['srv-web01']['pending']);
        // Maintenance en cours, puis prévue.
        $this->assertTrue($rows['srv-db01']['maintenances'][0]['active']);
        $this->assertNotSame('', $rows['srv-db01']['maintenances'][0]['until']);
        $this->assertFalse($rows['srv-app01']['maintenances'][0]['active']);
        $this->assertSame([], $rows['srv-web01']['maintenances']);

        $disk = $DB->request([
            'FROM'  => ZabbixTables::PROBLEMS,
            'WHERE' => ['entities_id' => $this->entity, 'eventid' => 'h12-s22'],
        ])->current();
        $this->assertIsArray($disk);
        $this->assertSame(1, (int) $disk['is_in_maintenance']);
        $this->assertSame(0, (int) $disk['is_acknowledged']);
        $this->assertSame(Rules::CAPACITY_STORAGE, (string) $disk['capacity']);
        // srv-soft n'a pas d'ordinateur : listé, jamais rattaché.
        $this->assertSame(['srv-soft'], array_column($page['unmatched'], 'name'));
    }

    public function testAProbeTextIsEscaped(): void
    {
        $this->assertSame('', ZabbixMonitoring::read($this->driver())['error']);
        ob_start();
        ZabbixMonitoring::showPage();
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString(MockCentreon::VIEWER_TOKEN, $html);
    }

    public function testAHostMatchingTwoAssetsIsListedNotLinked(): void
    {
        $this->computer('srv-app01');
        $this->assertSame('', ZabbixMonitoring::read($this->driver())['error']);

        $page = ZabbixMonitoring::pageData();
        $unmatched = array_column($page['unmatched'], 'name');
        sort($unmatched);
        $this->assertSame(['srv-app01', 'srv-soft'], $unmatched);
        foreach ($page['rows'] as $row) {
            $this->assertNotContains('srv-app01', $row['hosts']);
        }
    }

    public function testRefusedReadingReplacesNothing(): void
    {
        $this->assertSame('', ZabbixMonitoring::read($this->driver())['error']);
        $date = ZabbixConfig::lastRead()['date'];
        foreach (
            [
                MockCentreon::FORBIDDEN_TOKEN => ZabbixClient::ERROR_FORBIDDEN,
                'mockexpiredtoken'            => ZabbixClient::ERROR_UNAUTHORIZED,
            ] as $token => $error
        ) {
            $this->assertSame($error, ZabbixMonitoring::read($this->driver($token))['error']);
            $this->assertSame(6, countElementsInTable(ZabbixTables::HOSTS, [
                'entities_id' => $this->entity, 'source' => 'centreon',
            ]));
            $this->assertSame($error, ZabbixConfig::lastRead()['error']);
            $this->assertSame($date, ZabbixConfig::lastRead()['date']);
        }
    }

    public function testMigrationCanBeReplayed(): void
    {
        global $DB;

        ZabbixTables::migrate(new Migration(PLUGIN_GRCMANAGER_VERSION));
        foreach (['is_pending', 'is_in_maintenance', 'maintenance_from', 'maintenance_until'] as $field) {
            $this->assertTrue($DB->fieldExists(ZabbixTables::HOSTS, $field), $field);
        }
        $this->assertTrue($DB->fieldExists(ZabbixTables::PROBLEMS, 'is_in_maintenance'));
    }
}
