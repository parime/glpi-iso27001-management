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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Monitoring;

use GlpiPlugin\Grcmanager\Services\Monitoring\LibreNmsDriver;
use GlpiPlugin\Grcmanager\Services\Monitoring\MonitoringDriver;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixClient;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixRules;
use GlpiPlugin\Grcmanager\Tests\Mock\MockLibreNms;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1284 : pilote LibreNMS contre le faux serveur écrit d'après la documentation officielle
 * (MockLibreNms), en mémoire, sans appel réseau. Assertions sur des codes et des nombres, jamais sur
 * des textes traduits : même résultat en anglais et en français.
 */
final class LibreNmsDriverTest extends TestCase
{
    private const URL = 'https://librenms.example.test';
    private const NOW = 1_800_000_000;

    /** @var list<array{method: string, url: string, headers: array<string, string>}> */
    private array $calls = [];

    private function driver(string $token = MockLibreNms::VIEWER_TOKEN): LibreNmsDriver
    {
        $server = new MockLibreNms(self::NOW);

        return new LibreNmsDriver(
            self::URL,
            $token,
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

    public function testFetchReadsDevicesAndOpenAlerts(): void
    {
        $fetch = $this->driver()->fetch(30, self::NOW);

        $this->assertTrue($fetch['complete']);
        $this->assertSame('', $fetch['error']);
        $this->assertSame(MockLibreNms::VERSION, $fetch['version']);
        $this->assertFalse($fetch['truncated']);
        $this->assertFalse($fetch['sla_supported']);
        $this->assertSame([], $fetch['services']);

        $hosts = array_column($fetch['hosts'], null, 'hostid');
        $this->assertCount(4, $hosts);
        $web = $hosts['1'];
        $this->assertSame('srv-web01.example.test', $web['host']);
        // Sans display, le nom est sysName.
        $this->assertSame('srv-web01', $web['name']);
        $this->assertSame(['192.0.2.10'], $web['ips']);
        $this->assertSame(['srv-web01.example.test'], $web['dns']);
        $this->assertTrue($web['monitored']);
        $this->assertSame([], $web['availability']);
        $this->assertSame('SN-DEMO-0001', $web['serial']);
        // display l'emporte ; status 0 = supervisé mais injoignable.
        $this->assertSame('Core switch', $hosts['2']['name']);
        $this->assertSame(
            ZabbixRules::STATUS_UNAVAILABLE,
            ZabbixRules::status(true, true, $hosts['2']['availability'])
        );
        $this->assertSame('', $hosts['2']['serial']);
        // Désactivé, ignoré : non supervisés (et pas « injoignables »).
        $this->assertFalse($hosts['3']['monitored']);
        $this->assertSame([], $hosts['3']['dns']);
        $this->assertSame(['192.0.2.50'], $hosts['3']['ips']);
        $this->assertFalse($hosts['4']['monitored']);
        $this->assertSame([], $hosts['4']['availability']);

        // Alertes ouvertes seulement (l'alerte 13, revenue à la normale, n'est pas lue), les plus
        // graves d'abord puis les plus récentes.
        $this->assertSame(['14', '11', '15', '12'], array_column($fetch['problems'], 'eventid'));
        $problems = array_column($fetch['problems'], null, 'eventid');
        $this->assertSame('2', $problems['11']['hostid']);
        $this->assertSame('Devices up/down', $problems['11']['name']);
        $this->assertSame(ZabbixRules::SEVERITY_DISASTER, $problems['11']['severity']);
        $this->assertSame(self::NOW - 3600, $problems['11']['clock']);
        $this->assertTrue($problems['11']['is_open']);
        $this->assertNull($problems['11']['r_clock']);
        $this->assertFalse($problems['11']['acknowledged']);
        $this->assertSame('1', $problems['11']['code']);
        // Acquittée (état 2), gravité warning de la règle, saturation de disque reconnue.
        $this->assertTrue($problems['12']['acknowledged']);
        $this->assertSame(ZabbixRules::SEVERITY_AVERAGE, $problems['12']['severity']);
        $this->assertSame(ZabbixRules::CAPACITY_STORAGE, $problems['12']['capacity']);
        // État 3 (aggravée) : ouverte ; mémoire.
        $this->assertTrue($problems['15']['is_open']);
        $this->assertSame(ZabbixRules::CAPACITY_MEMORY, $problems['15']['capacity']);
        // Équipement inconnu : l'alerte garde son device_id (elle n'apparaît sur aucun actif).
        $this->assertSame('99', $problems['14']['hostid']);
    }

    public function testOnlyDocumentedReadCallsAreSent(): void
    {
        $this->driver()->fetch(30, self::NOW);

        // system, devices, rules, puis un appel par état ouvert.
        $this->assertCount(3 + count(LibreNmsDriver::OPEN_STATES), $this->calls);
        $states = [];
        foreach ($this->calls as $call) {
            $this->assertSame('GET', $call['method']);
            $this->assertTrue(LibreNmsDriver::isReadPath((string) parse_url($call['url'], PHP_URL_PATH)));
            $this->assertStringStartsWith(self::URL . '/api/v0/', $call['url']);
            // Le jeton part dans l'en-tête X-Auth-Token, jamais dans l'adresse.
            $this->assertSame(MockLibreNms::VIEWER_TOKEN, $call['headers'][LibreNmsDriver::HEADER_TOKEN]);
            $this->assertStringNotContainsString(MockLibreNms::VIEWER_TOKEN, $call['url']);
            $query = [];
            parse_str((string) parse_url($call['url'], PHP_URL_QUERY), $query);
            if (str_ends_with((string) parse_url($call['url'], PHP_URL_PATH), '/alerts')) {
                $states[] = (int) $query['state'];
            }
            if (str_ends_with((string) parse_url($call['url'], PHP_URL_PATH), '/devices')) {
                $this->assertSame(['type' => 'all'], $query);
            }
        }
        $this->assertSame(LibreNmsDriver::OPEN_STATES, $states);
    }

    public function testAnyOtherPathIsRefusedBeforeSending(): void
    {
        $driver = $this->driver();
        foreach (['/api/v0/alerts/11', '/api/v0/devices/1', '/api/v0/devices/1/maintenance'] as $path) {
            $this->assertSame(ZabbixClient::ERROR_METHOD, $driver->get($path)['error']);
        }
        $this->assertSame([], $this->calls);
    }

    public function testTokenWithoutAccessToTheVersionStillReads(): void
    {
        $driver = $this->driver(MockLibreNms::USER_TOKEN);

        $this->assertSame(['version' => '', 'error' => ''], $driver->test());
        $fetch = $driver->fetch(30, self::NOW);
        $this->assertTrue($fetch['complete']);
        $this->assertSame('', $fetch['version']);
        $this->assertCount(4, $fetch['hosts']);
    }

    public function testEmptyServer(): void
    {
        $fetch = $this->driver(MockLibreNms::EMPTY_TOKEN)->fetch(30, self::NOW);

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
            'unknown token'     => ['mockunknowntoken', ZabbixClient::ERROR_UNAUTHORIZED],
            'no rights'         => [MockLibreNms::FORBIDDEN_TOKEN, ZabbixClient::ERROR_FORBIDDEN],
            'API error'         => [MockLibreNms::API_ERROR_TOKEN, ZabbixClient::ERROR_API],
            'missing token'     => ['', ZabbixClient::ERROR_CONFIG],
            'header injection'  => ["abc\r\nX-Injected: 1", ZabbixClient::ERROR_CONFIG],
            'space in token'    => ['abc def', ZabbixClient::ERROR_CONFIG],
        ];
    }

    #[DataProvider('refusals')]
    public function testRefusalsReplaceNothing(string $token, string $error): void
    {
        $fetch = $this->driver($token)->fetch(30, self::NOW);

        $this->assertFalse($fetch['complete']);
        $this->assertSame($error, $fetch['error']);
        $this->assertSame([], $fetch['hosts']);
        $this->assertSame([], $fetch['problems']);
        $this->assertSame($error, $this->driver($token)->test()['error']);
    }

    public function testConnectionTestAndCapabilities(): void
    {
        $driver = $this->driver();

        $this->assertSame(['version' => MockLibreNms::VERSION, 'error' => ''], $driver->test());
        $this->assertSame('librenms', $driver->source());
        $capabilities = $driver->capabilities();
        $this->assertFalse($capabilities[MonitoringDriver::CAPABILITY_SLA]);
        $this->assertTrue($capabilities[MonitoringDriver::CAPABILITY_ACKNOWLEDGEMENT]);
        $this->assertTrue($capabilities[MonitoringDriver::CAPABILITY_SERIAL]);
        $this->assertFalse($capabilities[MonitoringDriver::CAPABILITY_RECOVERY]);
    }

    public function testTransportErrors(): void
    {
        $internal = new LibreNmsDriver(self::URL, MockLibreNms::VIEWER_TOKEN, static fn (): array => [
            'status' => 0, 'body' => '', 'retry_after' => 0, 'error' => 'internal_address',
        ]);
        $this->assertSame(ZabbixClient::ERROR_INTERNAL, $internal->test()['error']);
        $down = new LibreNmsDriver(self::URL, MockLibreNms::VIEWER_TOKEN, static fn (): array => [
            'status' => 0, 'body' => '', 'retry_after' => 0, 'error' => 'transport_error',
        ]);
        $this->assertSame(ZabbixClient::ERROR_UNREACHABLE, $down->fetch(30, self::NOW)['error']);
        $html = new LibreNmsDriver(self::URL, MockLibreNms::VIEWER_TOKEN, static fn (): array => [
            'status' => 200, 'body' => '<html></html>', 'retry_after' => 0,
        ]);
        $this->assertSame(ZabbixClient::ERROR_INVALID, $html->fetch(30, self::NOW)['error']);
        $server = new LibreNmsDriver(self::URL, MockLibreNms::VIEWER_TOKEN, static fn (): array => [
            'status' => 500, 'body' => '', 'retry_after' => 0,
        ]);
        $this->assertSame(ZabbixClient::ERROR_STATUS, $server->fetch(30, self::NOW)['error']);
    }

    public function testBaseUrl(): void
    {
        $this->assertSame('https://librenms.example.test', LibreNmsDriver::normalizeBaseUrl(
            'https://librenms.example.test/'
        ));
        $this->assertSame('https://192.0.2.5:8443/librenms', LibreNmsDriver::normalizeBaseUrl(
            'https://192.0.2.5:8443/librenms'
        ));
        $this->assertNull(LibreNmsDriver::normalizeBaseUrl('http://librenms.example.test'));
        $this->assertSame('http://192.0.2.5:8000', LibreNmsDriver::normalizeBaseUrl('http://192.0.2.5:8000', true));
        $this->assertNull(LibreNmsDriver::normalizeBaseUrl('https://user:secret@librenms.example.test'));
        $this->assertNull(LibreNmsDriver::normalizeBaseUrl('https://librenms.example.test/?api_token=x'));
    }

    public function testTimestampsAndSeverities(): void
    {
        $this->assertSame(
            (int) strtotime('2026-12-01 10:20:30'),
            LibreNmsDriver::timestamp('2026-12-01 10:20:30')
        );
        $this->assertNull(LibreNmsDriver::timestamp('2026-12-01T10:20:30Z'));
        $this->assertNull(LibreNmsDriver::timestamp('2026-02-30 10:00:00'));
        $this->assertNull(LibreNmsDriver::timestamp(''));
        $this->assertSame(ZabbixRules::SEVERITY_DISASTER, LibreNmsDriver::severity('Critical'));
        $this->assertSame(ZabbixRules::SEVERITY_AVERAGE, LibreNmsDriver::severity('warning'));
        $this->assertSame(ZabbixRules::SEVERITY_NOT_CLASSIFIED, LibreNmsDriver::severity('ok'));
        $this->assertSame(ZabbixRules::SEVERITY_NOT_CLASSIFIED, LibreNmsDriver::severity(''));
    }

    public function testRowsIgnoreInvalidIdentifiers(): void
    {
        $rows = LibreNmsDriver::deviceRows([
            ['device_id' => ''],
            ['device_id' => ['1']],
            ['device_id' => "1\n2"],
            ['device_id' => '5', 'hostname' => 'a.example.test'],
            ['device_id' => '5', 'hostname' => 'duplicate.example.test'],
        ]);
        $this->assertSame(['5'], array_column($rows, 'hostid'));
        $this->assertSame('a.example.test', $rows[0]['name']);

        $problems = LibreNmsDriver::alertRows([
            ['id' => '', 'device_id' => '1', 'rule_id' => '1', 'state' => '1'],
            ['id' => '2', 'device_id' => '', 'rule_id' => '1', 'state' => '1'],
            ['id' => '3', 'device_id' => '1', 'rule_id' => '1', 'state' => '0'],
            // Règle inconnue : nom « #<rule_id> », gravité de l'alerte si elle en a une, heure = maintenant.
            ['id' => '4', 'device_id' => '1', 'rule_id' => '9', 'state' => '1', 'severity' => 'critical'],
        ], [], self::NOW);
        $this->assertSame(['4'], array_column($problems, 'eventid'));
        $this->assertSame('#9', $problems[0]['name']);
        $this->assertSame(ZabbixRules::SEVERITY_DISASTER, $problems[0]['severity']);
        $this->assertSame(self::NOW, $problems[0]['clock']);
    }
}
