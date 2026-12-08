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

use GlpiPlugin\Grcmanager\Services\Monitoring\MonitoringDriver;
use GlpiPlugin\Grcmanager\Services\Monitoring\PrtgDriver;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixClient;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixRules;
use GlpiPlugin\Grcmanager\Tests\Mock\MockPrtg;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1284 : pilote PRTG (API classique) contre le faux serveur écrit d'après la documentation
 * officielle (MockPrtg), en mémoire, sans appel réseau. Assertions sur des codes et des nombres,
 * jamais sur des textes traduits : même résultat en anglais et en français.
 */
final class PrtgDriverTest extends TestCase
{
    private const URL = 'https://prtg.example.test';
    private const NOW = 1_800_000_000;

    /** @var list<array{method: string, url: string, headers: array<string, string>}> */
    private array $calls = [];

    private function driver(string $key = MockPrtg::VIEWER_KEY): PrtgDriver
    {
        $server = new MockPrtg(self::NOW);

        return new PrtgDriver(
            self::URL,
            $key,
            function (string $method, string $url, array $headers, ?string $body) use ($server): array {
                $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers];
                $this->assertNull($body);

                return $server->handle(
                    $method,
                    (string) parse_url($url, PHP_URL_PATH),
                    (string) parse_url($url, PHP_URL_QUERY),
                    $headers
                );
            }
        );
    }

    public function testFetchReadsDevicesAndSensorsInAlarm(): void
    {
        $fetch = $this->driver()->fetch(30, self::NOW);

        $this->assertTrue($fetch['complete']);
        $this->assertSame('', $fetch['error']);
        $this->assertSame(MockPrtg::VERSION, $fetch['version']);
        $this->assertFalse($fetch['truncated']);
        $this->assertFalse($fetch['sla_supported']);
        $this->assertSame([], $fetch['services']);

        $hosts = array_column($fetch['hosts'], null, 'hostid');
        $this->assertCount(4, $hosts);
        $web = $hosts['2001'];
        $this->assertSame('srv-web01', $web['name']);
        $this->assertSame('srv-web01.example.test', $web['host']);
        $this->assertSame([], $web['ips']);
        $this->assertSame(['srv-web01.example.test'], $web['dns']);
        $this->assertTrue($web['monitored']);
        // Un équipement « Down » (un de ses capteurs l'est) n'est pas lu comme injoignable.
        $this->assertSame([], $web['availability']);
        $this->assertSame('', $web['serial']);
        $this->assertSame(['192.0.2.1'], $hosts['2002']['ips']);
        // En pause : non supervisé.
        $this->assertFalse($hosts['2003']['monitored']);

        // Capteurs en alarme seulement (HTTP Up et Toner en pause exclus) : gravité, puis le plus récent.
        $this->assertSame(['3007', '3001', '3002', '3004', '3003'], array_column($fetch['problems'], 'eventid'));
        $problems = array_column($fetch['problems'], null, 'eventid');
        $ping = $problems['3001'];
        $this->assertSame('2001', $ping['hostid']);
        // Message sans balises HTML.
        $this->assertSame('Ping: Destination host unreachable', $ping['name']);
        $this->assertSame(ZabbixRules::SEVERITY_DISASTER, $ping['severity']);
        $this->assertSame(self::NOW - 3600, $ping['clock']);
        $this->assertTrue($ping['is_open']);
        $this->assertNull($ping['r_clock']);
        $this->assertFalse($ping['acknowledged']);
        $this->assertSame('3001', $ping['code']);
        // Down (acquitté) : gravité 5, acquitté.
        $this->assertTrue($problems['3002']['acknowledged']);
        $this->assertSame(ZabbixRules::SEVERITY_DISASTER, $problems['3002']['severity']);
        // Warning et Unusual : gravité 3 ; entités décodées une fois ; saturation de mémoire.
        $this->assertSame(ZabbixRules::SEVERITY_AVERAGE, $problems['3003']['severity']);
        $this->assertSame('Memory: Available memory < 10 %', $problems['3003']['name']);
        $this->assertSame(ZabbixRules::CAPACITY_MEMORY, $problems['3003']['capacity']);
        $this->assertSame(ZabbixRules::SEVERITY_AVERAGE, $problems['3004']['severity']);
        // Down (partiel) d'un équipement non lu : gardé, rattaché à son parentid.
        $this->assertSame('2999', $problems['3007']['hostid']);
        $this->assertSame(ZabbixRules::CAPACITY_CPU, $problems['3007']['capacity']);
    }

    public function testOnlyDocumentedReadCallsAreSent(): void
    {
        $this->driver()->fetch(30, self::NOW);

        $this->assertCount(2, $this->calls);
        foreach ($this->calls as $call) {
            $this->assertSame('GET', $call['method']);
            $this->assertTrue(PrtgDriver::isReadPath((string) parse_url($call['url'], PHP_URL_PATH)));
            $this->assertStringStartsWith(self::URL . '/api/table.json?', $call['url']);
            // La clé part dans l'en-tête Authorization, jamais dans l'adresse.
            $this->assertSame('Bearer ' . MockPrtg::VIEWER_KEY, $call['headers']['Authorization']);
            $this->assertStringNotContainsString(MockPrtg::VIEWER_KEY, $call['url']);
            $this->assertStringNotContainsString('apitoken', $call['url']);
            $this->assertStringNotContainsString('passhash', $call['url']);
        }
        $this->assertStringContainsString(
            'content=devices&columns=' . PrtgDriver::COLUMNS_DEVICES,
            $this->calls[0]['url']
        );
        // Les cinq états d'alarme, filtres répétés (OU documenté).
        $this->assertStringEndsWith(
            '&filter_status=5&filter_status=13&filter_status=14&filter_status=4&filter_status=10',
            $this->calls[1]['url']
        );
    }

    public function testAnyOtherPathIsRefusedBeforeSending(): void
    {
        $driver = $this->driver();
        $paths = ['/api/acknowledgealarm.htm', '/api/pause.htm', '/api/setobjectproperty.htm', '/api/status.json'];
        foreach ($paths as $path) {
            $this->assertSame(ZabbixClient::ERROR_METHOD, $driver->get($path)['error']);
        }
        $this->assertSame([], $this->calls);
    }

    public function testDevicesArePaginated(): void
    {
        $fetch = $this->driver(MockPrtg::MANY_KEY)->fetch(30, self::NOW);

        $this->assertTrue($fetch['complete']);
        $this->assertCount(MockPrtg::MANY_DEVICES, $fetch['hosts']);
        // Deux pages d'équipements, puis les capteurs.
        $this->assertCount(3, $this->calls);
        $this->assertStringContainsString(
            '&count=' . PrtgDriver::PAGE_SIZE . '&start=' . PrtgDriver::PAGE_SIZE,
            $this->calls[1]['url']
        );
    }

    public function testEmptyServer(): void
    {
        $fetch = $this->driver(MockPrtg::EMPTY_KEY)->fetch(30, self::NOW);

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
            'unknown key'      => ['mockunknownkey', ZabbixClient::ERROR_UNAUTHORIZED],
            'no rights'        => [MockPrtg::FORBIDDEN_KEY, ZabbixClient::ERROR_FORBIDDEN],
            'missing key'      => ['', ZabbixClient::ERROR_CONFIG],
            'header injection' => ["abc\r\nX-Injected: 1", ZabbixClient::ERROR_CONFIG],
            'space in key'     => ['abc def', ZabbixClient::ERROR_CONFIG],
        ];
    }

    #[DataProvider('refusals')]
    public function testRefusalsReplaceNothing(string $key, string $error): void
    {
        $fetch = $this->driver($key)->fetch(30, self::NOW);

        $this->assertFalse($fetch['complete']);
        $this->assertSame($error, $fetch['error']);
        $this->assertSame([], $fetch['hosts']);
        $this->assertSame([], $fetch['problems']);
        $this->assertSame($error, $this->driver($key)->test()['error']);
    }

    public function testConnectionTestAndCapabilities(): void
    {
        $driver = $this->driver();

        $this->assertSame(['version' => MockPrtg::VERSION, 'error' => ''], $driver->test());
        $this->assertSame('prtg', $driver->source());
        $capabilities = $driver->capabilities();
        $this->assertFalse($capabilities[MonitoringDriver::CAPABILITY_SLA]);
        $this->assertTrue($capabilities[MonitoringDriver::CAPABILITY_ACKNOWLEDGEMENT]);
        $this->assertFalse($capabilities[MonitoringDriver::CAPABILITY_SERIAL]);
        $this->assertFalse($capabilities[MonitoringDriver::CAPABILITY_RECOVERY]);
        $this->assertFalse($capabilities[MonitoringDriver::CAPABILITY_HOST_AVAILABILITY]);
    }

    public function testTransportAndApiErrors(): void
    {
        $internal = new PrtgDriver(self::URL, MockPrtg::VIEWER_KEY, static fn (): array => [
            'status' => 0, 'body' => '', 'retry_after' => 0, 'error' => 'internal_address',
        ]);
        $this->assertSame(ZabbixClient::ERROR_INTERNAL, $internal->test()['error']);
        $down = new PrtgDriver(self::URL, MockPrtg::VIEWER_KEY, static fn (): array => [
            'status' => 0, 'body' => '', 'retry_after' => 0, 'error' => 'transport_error',
        ]);
        $this->assertSame(ZabbixClient::ERROR_UNREACHABLE, $down->fetch(30, self::NOW)['error']);
        $html = new PrtgDriver(self::URL, MockPrtg::VIEWER_KEY, static fn (): array => [
            'status' => 200, 'body' => '<html></html>', 'retry_after' => 0,
        ]);
        $this->assertSame(ZabbixClient::ERROR_INVALID, $html->fetch(30, self::NOW)['error']);
        $refused = new PrtgDriver(self::URL, MockPrtg::VIEWER_KEY, static fn (): array => [
            'status' => 400, 'body' => '<prtg><error>Sorry, there is no object with the specified id.</error></prtg>',
            'retry_after' => 0,
        ]);
        $this->assertSame(ZabbixClient::ERROR_API, $refused->fetch(30, self::NOW)['error']);
    }

    public function testBaseUrl(): void
    {
        $this->assertSame('https://prtg.example.test', PrtgDriver::normalizeBaseUrl('https://prtg.example.test/'));
        $this->assertNull(PrtgDriver::normalizeBaseUrl('http://prtg.example.test'));
        $this->assertSame('http://192.0.2.5:8080', PrtgDriver::normalizeBaseUrl('http://192.0.2.5:8080', true));
        $this->assertNull(PrtgDriver::normalizeBaseUrl('https://prtg.example.test/?apitoken=x'));
        $this->assertNull(PrtgDriver::normalizeBaseUrl('https://user:secret@prtg.example.test'));
    }

    public function testRawDatesAndMessages(): void
    {
        // Exemples de la documentation : 0 = 30/12/1899 0 h, 35065 = 01/01/1996 0 h (UTC supposé).
        $this->assertSame(gmmktime(0, 0, 0, 1, 1, 1996), PrtgDriver::rawDate(35065));
        $this->assertSame(gmmktime(12, 0, 0, 1, 1, 1996), PrtgDriver::rawDate('35065.5'));
        $this->assertNull(PrtgDriver::rawDate(''));
        $this->assertNull(PrtgDriver::rawDate(0));
        // Entités décodées une seule fois.
        $this->assertSame('a < b &amp; c', PrtgDriver::cleanMessage('<b>a</b> &lt; b &amp;amp; c'));
        $this->assertSame('Value < 5', PrtgDriver::cleanMessage('Value < 5'));
    }

    public function testRowsIgnoreInvalidIdentifiersAndOtherStates(): void
    {
        $rows = PrtgDriver::deviceRows([
            ['objid' => ''],
            ['objid' => ['1']],
            ['objid' => 5, 'device' => '', 'host' => '192.0.2.9', 'status_RAW' => 12],
            ['objid' => 5, 'device' => 'duplicate'],
        ]);
        $this->assertSame(['5'], array_column($rows, 'hostid'));
        $this->assertSame('192.0.2.9', $rows[0]['name']);
        // Orthographe « _RAW » aussi lue : 12 = en pause jusqu'à une date.
        $this->assertFalse($rows[0]['monitored']);

        $problems = PrtgDriver::sensorRows([
            ['objid' => '', 'parentid' => 1, 'status_raw' => 5],
            ['objid' => 2, 'parentid' => '', 'status_raw' => 5],
            ['objid' => 3, 'parentid' => 1, 'status_raw' => 3],
            ['objid' => 4, 'parentid' => 1, 'status_raw' => 1],
            ['objid' => 5, 'parentid' => 1, 'status_RAW' => 14, 'sensor' => '', 'message' => ''],
        ], self::NOW);
        $this->assertSame(['5'], array_column($problems, 'eventid'));
        $this->assertSame('#5', $problems[0]['name']);
        $this->assertSame(self::NOW, $problems[0]['clock']);
    }
}
