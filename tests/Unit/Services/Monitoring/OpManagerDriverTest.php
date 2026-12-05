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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Monitoring;

use GlpiPlugin\Grcmanager\Services\Monitoring\MonitoringDriver;
use GlpiPlugin\Grcmanager\Services\Monitoring\OpManagerAlarmMemory;
use GlpiPlugin\Grcmanager\Services\Monitoring\OpManagerDriver;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixClient;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixRules;
use GlpiPlugin\Grcmanager\Tests\Mock\MockOpManager;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1254 : pilote OpManager contre le faux serveur écrit d'après la documentation officielle
 * (MockOpManager), en mémoire, sans appel réseau. Assertions sur des codes et des nombres, jamais
 * sur des textes traduits.
 */
final class OpManagerDriverTest extends TestCase
{
    private const URL = 'https://opmanager.example.test:8061';
    private const NOW = 1_800_000_000;

    /** @var list<array{method: string, url: string, headers: array<string, string>}> */
    private array $calls = [];

    /**
     * Mémoire des alarmes, en mémoire vive (issue #1281).
     *
     * @var array<string, array{eventid: string, hostid: string, code: string, name: string, severity: int,
     *     capacity: string, first_seen: int, last_seen: int, cleared: ?int}>
     */
    private array $memory = [];

    private function driver(
        string $key = MockOpManager::VIEWER_KEY,
        ?MockOpManager $server = null,
        bool $memory = false
    ): OpManagerDriver {
        $server ??= new MockOpManager(self::NOW);

        return new OpManagerDriver(
            self::URL,
            $key,
            function (string $method, string $url, array $headers, ?string $body) use ($server): array {
                $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers];
                $this->assertNull($body);
                $query = [];
                parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

                return $server->handle(
                    $method,
                    (string) parse_url($url, PHP_URL_PATH),
                    array_map('strval', $query),
                    $headers
                );
            },
            $memory ? function (array $active, int $now, int $keepFrom): array {
                $this->memory = OpManagerAlarmMemory::merge($this->memory, $active, $now, $keepFrom);

                return $this->memory;
            } : null
        );
    }

    public function testFetchReadsDevicesAndAlarms(): void
    {
        $fetch = $this->driver()->fetch(30, self::NOW);

        $this->assertTrue($fetch['complete']);
        $this->assertSame('', $fetch['error']);
        $this->assertFalse($fetch['truncated']);
        $this->assertFalse($fetch['sla_supported']);
        $this->assertSame([], $fetch['services']);

        $hosts = array_column($fetch['hosts'], null, 'hostid');
        $this->assertCount(5, $hosts);
        $web = $hosts['srv-web01.example.test'];
        $this->assertSame('Web server', $web['name']);
        $this->assertSame(['192.0.2.10'], $web['ips']);
        $this->assertSame(['srv-web01.example.test'], $web['dns']);
        $this->assertTrue($web['monitored']);
        $this->assertSame([], $web['availability']);
        $this->assertSame('', $web['serial']);
        // Service Down : supervisé mais injoignable ; Unmanaged : non supervisé.
        $this->assertSame(
            ZabbixRules::STATUS_UNAVAILABLE,
            ZabbixRules::status(true, true, $hosts['core-sw01.example.test']['availability'])
        );
        $this->assertFalse($hosts['192.0.2.50']['monitored']);
        $this->assertSame([], $hosts['192.0.2.50']['dns']);

        $problems = array_column($fetch['problems'], null, 'eventid');
        // Alarmes en cours d'abord, puis celles de la période, les plus récentes d'abord.
        $this->assertSame(
            ['1001', '1003', '1004', '1005', '1006', '1002', '1007'],
            array_column($fetch['problems'], 'eventid')
        );
        $this->assertSame(0, $fetch['alarms_total'] ?? 0);
        $this->assertSame(ZabbixRules::SEVERITY_DISASTER, $problems['1001']['severity']);
        $this->assertTrue($problems['1001']['is_open']);
        $this->assertSame(self::NOW - 7200, $problems['1001']['clock']);
        $this->assertSame(ZabbixRules::CAPACITY_STORAGE, $problems['1001']['capacity']);
        $this->assertNull($problems['1001']['r_clock']);
        $this->assertFalse($problems['1001']['acknowledged']);
        $this->assertSame('DISK_UTIL', $problems['1001']['code']);
        // Revenue à la normale sans avoir été vue ouverte : fermée, gravité d'origine et fin inconnues.
        $this->assertFalse($problems['1002']['is_open']);
        $this->assertSame(ZabbixRules::SEVERITY_NOT_CLASSIFIED, $problems['1002']['severity']);
        $this->assertNull($problems['1002']['r_clock']);
        // Ouverte avant la période : lue par les alarmes en cours.
        $this->assertTrue($problems['1003']['is_open']);
        $this->assertSame(ZabbixRules::SEVERITY_DISASTER, $problems['1003']['severity']);
        $this->assertSame(ZabbixRules::SEVERITY_AVERAGE, $problems['1004']['severity']);
        $this->assertSame(ZabbixRules::CAPACITY_MEMORY, $problems['1004']['capacity']);
        // Repli de rattachement (VM d'un hôte VMware) : displayName, puis ipAddress ; sinon deviceName.
        $this->assertSame('vm-app01.example.test', $problems['1005']['hostid']);
        $this->assertSame('vm-db01.example.test', $problems['1006']['hostid']);
        $this->assertSame('unknown-host.example.test', $problems['1004']['hostid']);
    }

    public function testOnlyDocumentedReadCallsAreSent(): void
    {
        $this->driver()->fetch(30, self::NOW);

        $this->assertCount(3, $this->calls);
        foreach ($this->calls as $call) {
            $this->assertSame('GET', $call['method']);
            $this->assertTrue(OpManagerDriver::isReadPath((string) parse_url($call['url'], PHP_URL_PATH)));
            $this->assertStringStartsWith(self::URL . '/api/json/', $call['url']);
            // La clé part dans l'en-tête apikey, jamais dans l'adresse.
            $this->assertSame(MockOpManager::VIEWER_KEY, $call['headers']['apikey']);
            $this->assertStringNotContainsString(MockOpManager::VIEWER_KEY, $call['url']);
        }
        $query = [];
        parse_str((string) parse_url($this->calls[1]['url'], PHP_URL_QUERY), $query);
        $this->assertSame(['alertType' => 'ActiveAlarms'], $query);
        // L'appel de la période garde toujours son filtre : sans lui, tout l'historique arriverait.
        parse_str((string) parse_url($this->calls[2]['url'], PHP_URL_QUERY), $query);
        $this->assertSame(date('Y-m-d H:i:s', self::NOW - 30 * 86400), $query['fromTime']);
        $this->assertSame(date('Y-m-d H:i:s', self::NOW), $query['toTime']);
    }

    public function testAnyOtherPathIsRefusedBeforeSending(): void
    {
        $driver = $this->driver();
        $actions = ['/api/json/alarm/acknowledgeAlarm', '/api/json/alarm/clearAlarm', '/api/json/alarm/deleteAlarm'];
        foreach ($actions as $path) {
            $this->assertSame(ZabbixClient::ERROR_METHOD, $driver->get($path)['error']);
        }
        $this->assertSame([], $this->calls);
    }

    public function testDevicesArePaginated(): void
    {
        $fetch = $this->driver(MockOpManager::MANY_KEY)->fetch(30, self::NOW);

        $this->assertTrue($fetch['complete']);
        $this->assertCount(MockOpManager::MANY_DEVICES, $fetch['hosts']);
        $this->assertSame(3 + 2, count($this->calls));
        $query = [];
        parse_str((string) parse_url($this->calls[2]['url'], PHP_URL_QUERY), $query);
        $this->assertSame(['page' => '3', 'rows' => (string) OpManagerDriver::ROWS_PER_PAGE], $query);
    }

    public function testEmptyServer(): void
    {
        $fetch = $this->driver(MockOpManager::EMPTY_KEY)->fetch(30, self::NOW);

        $this->assertTrue($fetch['complete']);
        $this->assertSame([], $fetch['hosts']);
        $this->assertSame([], $fetch['problems']);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function refusals(): array
    {
        return [
            'clé inconnue'  => ['mockunknownkey', ZabbixClient::ERROR_UNAUTHORIZED],
            'droits'        => [MockOpManager::FORBIDDEN_KEY, ZabbixClient::ERROR_FORBIDDEN],
            'débit dépassé' => [MockOpManager::RATE_LIMIT_KEY, ZabbixClient::ERROR_STATUS],
            'clé absente'   => ['', ZabbixClient::ERROR_CONFIG],
            'clé invalide'  => ["abc\r\nX-Injected: 1", ZabbixClient::ERROR_CONFIG],
        ];
    }

    /**
     * @dataProvider refusals
     */
    public function testRefusalsReplaceNothing(string $key, string $error): void
    {
        $fetch = $this->driver($key)->fetch(30, self::NOW);

        $this->assertFalse($fetch['complete']);
        $this->assertSame($error, $fetch['error']);
        $this->assertSame([], $fetch['hosts']);
        $this->assertSame($error, $this->driver($key)->test()['error']);
    }

    public function testConnectionTestAndCapabilities(): void
    {
        $driver = $this->driver();

        $this->assertSame(['version' => '', 'error' => ''], $driver->test());
        $this->assertSame('opmanager', $driver->source());
        $capabilities = $driver->capabilities();
        $this->assertFalse($capabilities[MonitoringDriver::CAPABILITY_SLA]);
        $this->assertFalse($capabilities[MonitoringDriver::CAPABILITY_ACKNOWLEDGEMENT]);
        $this->assertFalse($capabilities[MonitoringDriver::CAPABILITY_SERIAL]);
    }

    public function testTransportErrors(): void
    {
        $internal = new OpManagerDriver(self::URL, MockOpManager::VIEWER_KEY, static fn (): array => [
            'status' => 0, 'body' => '', 'retry_after' => 0, 'error' => 'internal_address',
        ]);
        $this->assertSame(ZabbixClient::ERROR_INTERNAL, $internal->test()['error']);
        $down = new OpManagerDriver(self::URL, MockOpManager::VIEWER_KEY, static fn (): array => [
            'status' => 0, 'body' => '', 'retry_after' => 0, 'error' => 'transport_error',
        ]);
        $this->assertSame(ZabbixClient::ERROR_UNREACHABLE, $down->fetch(30, self::NOW)['error']);
        $html = new OpManagerDriver(self::URL, MockOpManager::VIEWER_KEY, static fn (): array => [
            'status' => 200, 'body' => '<html></html>', 'retry_after' => 0,
        ]);
        $this->assertSame(ZabbixClient::ERROR_INVALID, $html->fetch(30, self::NOW)['error']);
    }

    public function testBaseUrl(): void
    {
        $this->assertSame('https://opmanager.example.test:8061', OpManagerDriver::normalizeBaseUrl(
            'https://opmanager.example.test:8061/'
        ));
        $this->assertNull(OpManagerDriver::normalizeBaseUrl('http://opmanager.example.test:8060'));
        $this->assertSame('http://192.0.2.5:8060', OpManagerDriver::normalizeBaseUrl('http://192.0.2.5:8060', true));
        $this->assertNull(OpManagerDriver::normalizeBaseUrl('https://user:secret@opmanager.example.test'));
        $this->assertNull(OpManagerDriver::normalizeBaseUrl('https://opmanager.example.test/?apiKey=x'));
    }

    public function testRowsIgnoreInvalidIdentifiers(): void
    {
        $rows = OpManagerDriver::deviceRows([
            ['deviceName' => ''],
            ['deviceName' => str_repeat('a', 256)],
            ['deviceName' => "bad\nname"],
            ['deviceName' => 'ok.example.test', 'ipaddress' => 'not-an-ip'],
            ['deviceName' => 'ok.example.test'],
        ]);
        $this->assertCount(1, $rows);
        $this->assertSame([], $rows[0]['ips']);
        $this->assertSame([], OpManagerDriver::alarmRows([['alarmId' => '1'], ['deviceName' => 'x']]));
    }

    /**
     * Issue #1281 : début observé (première lecture où l'alarme est ouverte, ou sa dernière
     * modification si plus ancienne), fin observée (première lecture où elle ne l'est plus) et
     * gravité vue ouverte, sur deux lectures successives.
     */
    public function testMemoryGivesObservedStartEndAndSeverity(): void
    {
        $server = new MockOpManager(self::NOW);
        $first = $this->driver(MockOpManager::VIEWER_KEY, $server, true)->fetch(30, self::NOW);
        $this->assertTrue($first['complete']);
        $this->assertNull($this->memory['1001']['cleared']);
        $this->assertSame(self::NOW - 7200, $this->memory['1001']['first_seen']);

        $server->clearAlarm('1001', self::NOW + 300);
        $server->setNow(self::NOW + 600);
        $second = $this->driver(MockOpManager::VIEWER_KEY, $server, true)->fetch(30, self::NOW + 600);
        $problems = array_column($second['problems'], null, 'eventid');

        $this->assertFalse($problems['1001']['is_open']);
        $this->assertSame(self::NOW - 7200, $problems['1001']['clock']);
        $this->assertSame(self::NOW + 600, $problems['1001']['r_clock']);
        // Gravité vue ouverte, pas « non classée » (numericSeverity 5 une fois effacée).
        $this->assertSame(ZabbixRules::SEVERITY_DISASTER, $problems['1001']['severity']);
        $this->assertSame(self::NOW + 600, $this->memory['1001']['cleared']);
        // Toujours ouverte : début gardé.
        $this->assertTrue($problems['1003']['is_open']);
        $this->assertSame(self::NOW - 120 * 86400, $problems['1003']['clock']);
        $this->assertNull($problems['1003']['r_clock']);
    }

    public function testMemoryMerge(): void
    {
        $row = static fn (string $id, int $clock, int $severity = ZabbixRules::SEVERITY_HIGH): array => [
            'eventid' => $id, 'hostid' => 'h.example.test', 'code' => 'CPU_UTIL', 'name' => 'CPU',
            'severity' => $severity, 'capacity' => '', 'clock' => $clock,
        ];
        $now = self::NOW;
        // Première lecture : début = dernière modification si plus ancienne, sinon la lecture.
        $memory = OpManagerAlarmMemory::merge([], [$row('a', $now - 50), $row('b', $now + 99), $row('b', 0)], $now, 0);
        $this->assertSame($now - 50, $memory['a']['first_seen']);
        $this->assertSame($now, $memory['b']['first_seen']);
        // Deuxième lecture : « a » toujours ouverte (début gardé), « b » effacée (passée à 5 : la
        // gravité vue ouverte est gardée).
        $cleared = $row('a', $now + 500, ZabbixRules::SEVERITY_NOT_CLASSIFIED);
        $memory = OpManagerAlarmMemory::merge($memory, [$cleared], $now + 600, 0);
        $this->assertSame($now - 50, $memory['a']['first_seen']);
        $this->assertSame($now + 600, $memory['a']['last_seen']);
        $this->assertSame(ZabbixRules::SEVERITY_HIGH, $memory['a']['severity']);
        $this->assertSame($now + 600, $memory['b']['cleared']);
        $this->assertSame($now, $memory['b']['last_seen']);
        // « b » de nouveau ouverte sous le même identifiant : nouvelle occurrence.
        $memory = OpManagerAlarmMemory::merge($memory, [$row('b', $now + 1000)], $now + 1200, 0);
        $this->assertSame($now + 1000, $memory['b']['first_seen']);
        $this->assertNull($memory['b']['cleared']);
        $this->assertSame($now + 1200, $memory['a']['cleared']);
        // Effacée avant le début de la période : oubliée.
        $memory = OpManagerAlarmMemory::merge($memory, [], $now + 1800, $now + 1500);
        $this->assertArrayNotHasKey('a', $memory);
        $this->assertSame($now + 1800, $memory['b']['cleared']);
    }

    public function testMemoryOnlyAlarmIsAdded(): void
    {
        $rows = OpManagerDriver::withMemory([], [
            'x' => [
                'eventid' => 'x', 'hostid' => 'h.example.test', 'code' => 'CPU_UTIL', 'name' => 'CPU',
                'severity' => ZabbixRules::SEVERITY_HIGH, 'capacity' => '', 'first_seen' => 100,
                'last_seen' => 200, 'cleared' => 300,
            ],
            'y' => [
                'eventid' => 'y', 'hostid' => 'h.example.test', 'code' => 'CPU_UTIL', 'name' => 'CPU',
                'severity' => ZabbixRules::SEVERITY_HIGH, 'capacity' => '', 'first_seen' => 100,
                'last_seen' => 200, 'cleared' => null,
            ],
        ]);
        // Seule l'alarme effacée que la lecture n'a pas renvoyée est ajoutée, avec début et fin observés.
        $this->assertCount(1, $rows);
        $this->assertSame(['x', 100, 300, false, 'CPU_UTIL'], [
            $rows[0]['eventid'], $rows[0]['clock'], $rows[0]['r_clock'], $rows[0]['is_open'], $rows[0]['code'],
        ]);
    }

    /**
     * Issue #1281 : sans filtre, listAlarms renvoie tout l'historique sans pagination. Au-delà de
     * MAX_ALARMS, la lecture est tronquée et le dit (alarms_total) ; les alarmes en cours sont gardées.
     */
    public function testTruncatedHistoryKeepsOpenAlarms(): void
    {
        $fetch = $this->driver(MockOpManager::HISTORY_KEY)->fetch(30, self::NOW);

        $this->assertTrue($fetch['complete']);
        $this->assertTrue($fetch['truncated']);
        $this->assertSame(7 + MockOpManager::HISTORY_ALARMS, $fetch['alarms_total'] ?? 0);
        $this->assertCount(OpManagerDriver::MAX_ALARMS, $fetch['problems']);
        $ids = array_column($fetch['problems'], 'eventid');
        foreach (['1001', '1003', '1004', '1005', '1006'] as $open) {
            $this->assertContains($open, $ids);
        }
        // Les plus anciennes alarmes de l'historique sont celles qui manquent.
        $this->assertContains('500001', $ids);
        $this->assertNotContains((string) (500000 + MockOpManager::HISTORY_ALARMS), $ids);
    }

    public function testHostResolverFallbacks(): void
    {
        $resolve = OpManagerDriver::hostResolver([
            ['deviceName' => 'a.example.test', 'displayName' => 'Same', 'ipaddress' => '192.0.2.1'],
            ['deviceName' => 'b.example.test', 'displayName' => 'same', 'ipaddress' => '192.0.2.2'],
            ['deviceName' => 'c.example.test', 'displayName' => 'Unique VM', 'ipaddress' => '192.0.2.2'],
        ]);
        $this->assertSame('a.example.test', $resolve(['deviceName' => 'a.example.test', 'displayName' => 'Unique VM']));
        $this->assertSame('c.example.test', $resolve(['deviceName' => '192.0.2.200.1', 'displayName' => 'unique vm']));
        // Nom porté par deux équipements : pas de choix au hasard, repli sur l'adresse.
        $this->assertSame('a.example.test', $resolve([
            'deviceName' => '192.0.2.200.2', 'displayName' => 'Same', 'ipAddress' => '192.0.2.1',
        ]));
        // Adresse ambiguë aussi : l'alarme garde son deviceName (hôte inconnu).
        $this->assertSame('192.0.2.200.3', $resolve([
            'deviceName' => '192.0.2.200.3', 'displayName' => 'Same', 'ipAddress' => '192.0.2.2',
        ]));
    }
}
