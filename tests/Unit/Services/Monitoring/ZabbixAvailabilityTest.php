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

use GlpiPlugin\Grcmanager\Services\Monitoring\AvailabilityRules;
use GlpiPlugin\Grcmanager\Services\Monitoring\MonitoringDriver;
use GlpiPlugin\Grcmanager\Services\Monitoring\OpManagerDriver;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixClient;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixDriver;
use PHPUnit\Framework\TestCase;

/**
 * Issue #945 : disponibilité des hôtes lue dans un faux serveur Zabbix 7.0 (aucun appel réseau),
 * données fictives : éléments icmpping et agent.ping, tendances horaires (trend.get) et historique
 * des heures mêlées (history.get).
 */
final class ZabbixAvailabilityTest extends TestCase
{
    private const NOW = 1_800_000_000;

    /** @var list<array{method: string, params: array<string, mixed>}> */
    private array $calls = [];

    /**
     * @param array<string, mixed> $answers méthode => résultat, ou ['__error' => [...]]
     */
    private function client(array $answers): ZabbixClient
    {
        $answers += ['apiinfo.version' => '7.0.0'];

        return new ZabbixClient(
            'https://zabbix.example.test/api_jsonrpc.php',
            'jeton-fictif-zabbix',
            function (string $method, string $url, array $headers, ?string $body) use ($answers): array {
                $request = json_decode((string) $body, true);
                $this->assertIsArray($request);
                $rpc = (string) $request['method'];
                $this->calls[] = ['method' => $rpc, 'params' => (array) $request['params']];
                $answer = $answers[$rpc] ?? [];
                $payload = is_array($answer) && isset($answer['__error'])
                    ? ['jsonrpc' => '2.0', 'error' => $answer['__error'], 'id' => $request['id']]
                    : ['jsonrpc' => '2.0', 'result' => $answer, 'id' => $request['id']];

                return ['status' => 200, 'body' => (string) json_encode($payload), 'retry_after' => 0];
            }
        );
    }

    /**
     * Trois hôtes : ping ICMP (une heure en panne, une heure mêlée), ping de l'agent seul (une heure
     * sans valeur), sans élément de disponibilité.
     *
     * @return array<string, mixed>
     */
    private static function server(): array
    {
        $to = AvailabilityRules::lastFullHour(self::NOW);
        $trends = [];
        for ($i = 1; $i <= 24; $i++) {
            $clock = $to - $i * 3600;
            [$min, $max] = match ($i) {
                3       => ['0', '0'],
                5       => ['0', '1'],
                default => ['1', '1'],
            };
            $trends[] = ['itemid' => '40001', 'clock' => (string) $clock, 'num' => '60', 'value_min' => $min,
                'value_max' => $max];
            if ($i !== 7) {
                $trends[] = ['itemid' => '40003', 'clock' => (string) $clock, 'num' => '60', 'value_min' => '1',
                    'value_max' => '1'];
            }
        }
        $history = [];
        for ($m = 0; $m < 60; $m++) {
            $history[] = [
                'itemid' => '40001', 'clock' => (string) ($to - 5 * 3600 + $m * 60), 'value' => $m < 30 ? '1' : '0',
            ];
        }

        return [
            'host.get'    => [
                ['hostid' => '10601', 'host' => 'srv-web01', 'name' => 'Web', 'status' => '0',
                    'interfaces' => [['ip' => '192.0.2.10', 'dns' => '', 'available' => '1']], 'inventory' => []],
                ['hostid' => '10602', 'host' => 'srv-app01', 'name' => 'App', 'status' => '0',
                    'interfaces' => [['ip' => '192.0.2.11', 'dns' => '', 'available' => '1']], 'inventory' => []],
                ['hostid' => '10603', 'host' => 'printer01', 'name' => 'Printer', 'status' => '0',
                    'interfaces' => [], 'inventory' => []],
                ['hostid' => '10604', 'host' => 'old01', 'name' => 'Old', 'status' => '1',
                    'interfaces' => [], 'inventory' => []],
            ],
            'event.get'   => [],
            'problem.get' => [],
            'sla.get'     => [],
            'item.get'    => [
                ['itemid' => '40001', 'hostid' => '10601', 'key_' => 'icmpping', 'value_type' => '3'],
                ['itemid' => '40002', 'hostid' => '10601', 'key_' => 'icmppingloss', 'value_type' => '0'],
                ['itemid' => '40004', 'hostid' => '10601', 'key_' => 'agent.ping', 'value_type' => '3'],
                ['itemid' => '40003', 'hostid' => '10602', 'key_' => 'agent.ping', 'value_type' => '3'],
                ['itemid' => 'x', 'hostid' => '10603', 'key_' => 'icmpping', 'value_type' => '3'],
            ],
            'trend.get'   => $trends,
            'history.get' => $history,
        ];
    }

    public function testDriverMeasuresTheAvailabilityOfMonitoredHostsWithReadMethodsOnly(): void
    {
        $driver = new ZabbixDriver($this->client(self::server()));
        $fetch = $driver->fetch(30, self::NOW);

        $this->assertTrue($fetch['complete']);
        $this->assertSame('', $fetch['availability_error'] ?? null);
        $rows = [];
        foreach ($fetch['availability'] ?? [] as $row) {
            $rows[$row['hostid']] = $row;
        }
        $this->assertSame(
            ['10601', '10602'],
            array_map('strval', array_keys($rows)),
            'Un élément par hôte, hôte sans ping ignoré.'
        );
        // Ping ICMP préféré au ping de l'agent : 22 heures joignables, une en panne, une à moitié.
        $this->assertSame(AvailabilityRules::METHOD_ICMP, $rows['10601']['method']);
        $this->assertSame(round(100 * 22.5 / 24, 2), $rows['10601']['rate']);
        $this->assertSame(24 * 3600, $rows['10601']['seconds']);
        $this->assertSame(0, $rows['10601']['estimated_seconds']);
        // Ping de l'agent : une heure sans valeur depuis la première valeur reçue.
        $this->assertSame(AvailabilityRules::METHOD_AGENT, $rows['10602']['method']);
        $this->assertSame(round(100 * 23 / 24, 2), $rows['10602']['rate']);

        $methods = array_column($this->calls, 'method');
        foreach ($methods as $method) {
            $this->assertTrue(ZabbixClient::isReadMethod($method), $method);
        }
        foreach ($this->calls as $call) {
            if ($call['method'] === 'item.get') {
                // Hôte non supervisé exclu ; seules des lectures d'éléments actifs entiers.
                $this->assertSame(['10601', '10602', '10603'], $call['params']['hostids']);
                $this->assertSame(['status' => 0, 'value_type' => 3], $call['params']['filter']);
            }
            if ($call['method'] === 'history.get') {
                $this->assertSame(['40001'], $call['params']['itemids'], 'Heures mêlées du ping ICMP seulement.');
            }
        }
        $this->assertTrue($driver->capabilities()[MonitoringDriver::CAPABILITY_HOST_AVAILABILITY]);
    }

    public function testRefusedMeasureDoesNotBlockTheReading(): void
    {
        $forbidden = self::server();
        $forbidden['trend.get'] = ['__error' => ['code' => -32500, 'message' => 'Application error.',
            'data' => 'No permissions to call "trend.get".']];
        $fetch = (new ZabbixDriver($this->client($forbidden)))->fetch(30, self::NOW);
        $this->assertTrue($fetch['complete']);
        $this->assertSame([], $fetch['availability'] ?? null);
        $this->assertSame('', $fetch['availability_error'] ?? null);
        $this->assertCount(4, $fetch['hosts']);

        $broken = self::server();
        $broken['item.get'] = ['__error' => ['code' => -32500, 'message' => 'Application error.', 'data' => 'Boom']];
        $fetch = (new ZabbixDriver($this->client($broken)))->fetch(30, self::NOW);
        $this->assertTrue($fetch['complete'], 'La lecture des hôtes et des problèmes est gardée.');
        $this->assertSame(ZabbixClient::ERROR_API, $fetch['availability_error'] ?? null);
        $this->assertSame([], $fetch['availability'] ?? null);
    }

    public function testHistoryUnavailableKeepsTheMixedHourEstimated(): void
    {
        $server = self::server();
        $server['history.get'] = [];
        $fetch = (new ZabbixDriver($this->client($server)))->fetch(30, self::NOW);
        $row = array_values(array_filter(
            $fetch['availability'] ?? [],
            static fn (array $row): bool => $row['hostid'] === '10601'
        ))[0];
        $this->assertSame(3600, $row['estimated_seconds']);
        $this->assertSame(round(100 * 22.5 / 24, 2), $row['rate']);
    }

    public function testOtherDriversDeclareTheCapability(): void
    {
        $driver = new OpManagerDriver('https://opmanager.example.test', 'cle-fictive', static fn (): array => [
            'status' => 200, 'body' => '{}', 'retry_after' => 0,
        ]);
        $this->assertFalse($driver->capabilities()[MonitoringDriver::CAPABILITY_HOST_AVAILABILITY]);
        $this->assertSame(
            [],
            ZabbixClient::availabilityItems([['itemid' => '1', 'hostid' => '2', 'key_' => 'icmppingsec']])
        );
    }
}
