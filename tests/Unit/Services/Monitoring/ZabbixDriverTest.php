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
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixClient;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixDriver;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1254 : le pilote Zabbix enveloppe ZabbixClient sans changer son comportement. Faux serveur
 * en mémoire (aucun appel réseau), données fictives.
 */
final class ZabbixDriverTest extends TestCase
{
    private const NOW = 1_800_000_000;

    /** @var list<string> */
    private array $methods = [];

    /**
     * @param array<string, mixed> $answers
     */
    private function client(array $answers, int $status = 200): ZabbixClient
    {
        $answers += ['apiinfo.version' => '7.0.0'];

        return new ZabbixClient(
            'https://zabbix.example.test/api_jsonrpc.php',
            'jeton-fictif-zabbix',
            function (string $method, string $url, array $headers, ?string $body) use ($answers, $status): array {
                $request = json_decode((string) $body, true);
                $this->assertIsArray($request);
                $this->methods[] = (string) $request['method'];
                $answer = $answers[(string) $request['method']] ?? [];
                if ((string) $request['method'] === 'event.get' && isset($request['params']['eventids'])) {
                    $answer = $answers['event.get#ids'] ?? [];
                }

                $payload = ['jsonrpc' => '2.0', 'result' => $answer, 'id' => $request['id']];

                return ['status' => $status, 'body' => (string) json_encode($payload), 'retry_after' => 0];
            }
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function server(): array
    {
        return [
            'host.get'      => [
                [
                    'hostid' => '10501', 'host' => 'srv-web01', 'name' => 'Web server', 'status' => '0',
                    'interfaces' => [['ip' => '192.0.2.10', 'dns' => 'srv-web01.example.test', 'available' => '1']],
                    'inventory' => ['serialno_a' => 'SN-1234'],
                ],
                ['hostid' => 'not-a-number', 'host' => 'bad'],
            ],
            'event.get'     => [
                [
                    'eventid' => '9001', 'name' => 'Disk space is critically low', 'severity' => '4',
                    'clock' => (string) (self::NOW - 7200), 'r_eventid' => '9002', 'acknowledged' => '1',
                    'hosts' => [['hostid' => '10501']], 'tags' => [],
                ],
            ],
            'event.get#ids' => [['eventid' => '9002', 'clock' => (string) (self::NOW - 3600)]],
            'problem.get'   => [],
            'sla.get'       => [],
        ];
    }

    public function testFetchGivesTheSameRowsAsTheClient(): void
    {
        $direct = $this->client(self::server())->fetch(30, self::NOW);
        $driver = new ZabbixDriver($this->client(self::server()));
        $fetch = $driver->fetch(30, self::NOW);

        $this->assertTrue($fetch['complete']);
        $this->assertSame('', $fetch['error']);
        $this->assertSame('7.0.0', $fetch['version']);
        $this->assertSame(ZabbixClient::hostRows($direct['hosts']), $fetch['hosts']);
        $this->assertSame(
            ZabbixClient::problemRows($direct['events'], $direct['open'], $direct['recoveries']),
            $fetch['problems']
        );
        $this->assertSame([], $fetch['services']);
        // Le contrôle numérique des identifiants Zabbix reste en place.
        $this->assertCount(1, $fetch['hosts']);
        $this->assertSame('10501', $fetch['hosts'][0]['hostid']);
        $this->assertSame(self::NOW - 3600, $fetch['problems'][0]['r_clock']);
        // Uniquement des lectures.
        $this->assertNotEmpty($this->methods);
        foreach ($this->methods as $method) {
            $this->assertTrue(ZabbixClient::isReadMethod($method), $method);
        }
    }

    public function testErrorKeepsNothing(): void
    {
        $fetch = (new ZabbixDriver($this->client(self::server(), 401)))->fetch(30, self::NOW);

        $this->assertFalse($fetch['complete']);
        $this->assertSame(ZabbixClient::ERROR_UNAUTHORIZED, $fetch['error']);
        $this->assertSame([], $fetch['hosts']);
        $this->assertSame([], $fetch['problems']);
    }

    public function testSourceAndCapabilities(): void
    {
        $driver = new ZabbixDriver($this->client([]));

        $this->assertSame('zabbix', $driver->source());
        $this->assertTrue($driver->capabilities()[MonitoringDriver::CAPABILITY_SLA]);
        $this->assertSame('7.0.0', $driver->test()['version']);
    }
}
