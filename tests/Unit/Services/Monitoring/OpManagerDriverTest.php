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

    private function driver(string $key = MockOpManager::VIEWER_KEY): OpManagerDriver
    {
        $server = new MockOpManager(self::NOW);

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
            }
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
        $this->assertCount(3, $hosts);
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
        $this->assertSame(['1001', '1002', '1004', '1003'], array_column($fetch['problems'], 'eventid'));
        $this->assertSame(ZabbixRules::SEVERITY_DISASTER, $problems['1001']['severity']);
        $this->assertTrue($problems['1001']['is_open']);
        $this->assertSame(self::NOW - 7200, $problems['1001']['clock']);
        $this->assertSame(ZabbixRules::CAPACITY_STORAGE, $problems['1001']['capacity']);
        $this->assertNull($problems['1001']['r_clock']);
        $this->assertFalse($problems['1001']['acknowledged']);
        // Revenue à la normale : fermée, gravité d'origine inconnue.
        $this->assertFalse($problems['1002']['is_open']);
        $this->assertSame(ZabbixRules::SEVERITY_NOT_CLASSIFIED, $problems['1002']['severity']);
        // Ouverte avant la période : lue par les alarmes en cours.
        $this->assertTrue($problems['1003']['is_open']);
        $this->assertSame(ZabbixRules::SEVERITY_DISASTER, $problems['1003']['severity']);
        $this->assertSame(ZabbixRules::SEVERITY_AVERAGE, $problems['1004']['severity']);
        $this->assertSame(ZabbixRules::CAPACITY_MEMORY, $problems['1004']['capacity']);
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
        $this->assertSame(date('Y-m-d H:i:s', self::NOW - 30 * 86400), $query['fromTime']);
        $this->assertSame(date('Y-m-d H:i:s', self::NOW), $query['toTime']);
        parse_str((string) parse_url($this->calls[2]['url'], PHP_URL_QUERY), $query);
        $this->assertSame('ActiveAlarms', $query['alertType']);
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
            'clé inconnue'  => ['0000000000000000000000000000dead', ZabbixClient::ERROR_UNAUTHORIZED],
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
}
