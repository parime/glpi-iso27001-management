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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Virtualization;

use GlpiPlugin\Grcmanager\Services\Virtualization\ProxmoxClient;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #840 : client Proxmox VE en lecture seule, sur un faux serveur dont les réponses suivent le
 * schéma officiel de l'API (tests/fixtures/virtualization/proxmox-api-example-test.json ; API viewer
 * https://pve.proxmox.com/pve-docs/api-viewer/). Aucun appel réseau.
 */
final class ProxmoxClientTest extends TestCase
{
    private const BASE = 'https://pve.example.test:8006';
    private const TOKEN_ID = 'audit@pve!grc';
    private const SECRET = '00000000-fict-ive0-0000-000000000000';

    /** @var list<array{method: string, url: string, headers: array<string, string>, verify: bool}> */
    private array $calls = [];

    /**
     * @param array<string, int> $statuses chemin => statut imposé
     */
    private function client(array $statuses = [], bool $verify = true): ProxmoxClient
    {
        $this->calls = [];
        $answers = json_decode(
            (string) file_get_contents(__DIR__ . '/../../../fixtures/virtualization/proxmox-api-example-test.json'),
            true
        );

        return new ProxmoxClient(
            self::BASE,
            self::TOKEN_ID,
            self::SECRET,
            $verify,
            function (string $method, string $url, array $headers, bool $verifyTls) use ($answers, $statuses): array {
                $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'verify' => $verifyTls];
                $path = substr($url, strlen(self::BASE . '/api2/json'));
                if (isset($statuses[$path])) {
                    return ['status' => $statuses[$path], 'body' => '', 'retry_after' => 0];
                }
                if (!isset($answers[$path])) {
                    return ['status' => 404, 'body' => '', 'retry_after' => 0];
                }

                return ['status' => 200, 'body' => (string) json_encode($answers[$path]), 'retry_after' => 0];
            }
        );
    }

    public function testOnlyReadPathsAreAllowed(): void
    {
        $this->assertTrue(ProxmoxClient::isReadPath('/cluster/resources'));
        $this->assertTrue(ProxmoxClient::isReadPath('/nodes/pve1/qemu/100/snapshot'));
        $this->assertFalse(ProxmoxClient::isReadPath('/nodes/pve1/qemu/100/status/start'));
        $this->assertFalse(ProxmoxClient::isReadPath('/nodes/pve1/qemu/100/snapshot/avant/rollback'));
        $this->assertFalse(ProxmoxClient::isReadPath('/nodes/../qemu/100/config'));
        $client = $this->client();
        $this->assertSame(ProxmoxClient::ERROR_REFUSED, $client->get('/nodes/pve1/qemu/100/status/start')['error']);
        $this->assertSame([], $this->calls);
    }

    public function testFetchReadsHostsAndVms(): void
    {
        $result = $this->client()->fetch();
        $this->assertSame('', $result['error']);
        $this->assertTrue($result['complete']);
        $this->assertSame('8.2', $result['version']);
        $this->assertSame(['pve1', 'pve2'], array_column($result['hosts'], 'name'));
        $this->assertSame('pve-demo', $result['hosts'][0]['cluster']);

        $vms = array_column($result['vms'], null, 'key');
        $this->assertSame(['qemu/100', 'qemu/101', 'lxc/200', 'qemu/9000'], array_keys($vms));
        $this->assertSame(Rules::HA_PROTECTED, $vms['qemu/100']['ha']);
        $this->assertSame('started', $vms['qemu/100']['ha_state']);
        $this->assertSame(Rules::HA_NONE, $vms['qemu/101']['ha']);
        $this->assertSame('6f1c2a3b-4d5e-4f60-8a7b-9c0d1e2f3a4b', $vms['qemu/100']['uuid']);
        $this->assertSame('7a2b3c4d-5e6f-4a70-9b8c-0d1e2f3a4b5c', $vms['qemu/101']['uuid']);
        // « current » n'est pas un instantané.
        $this->assertSame(1, $vms['qemu/100']['snapshot_count']);
        $this->assertSame(1577836800, $vms['qemu/100']['snapshot_oldest']);
        $this->assertSame(0, $vms['qemu/101']['snapshot_count']);
        $this->assertNull($vms['qemu/101']['snapshot_oldest']);
        $this->assertSame('web-01', $vms['lxc/200']['hostname']);
        $this->assertSame('Debian', $vms['lxc/200']['os']);
        $this->assertSame('stopped', $vms['lxc/200']['power']);
        $this->assertTrue($vms['qemu/9000']['is_template']);
        $this->assertSame('running', $vms['qemu/100']['power']);
    }

    public function testOnlyGetRequestsWithTheTokenHeader(): void
    {
        $this->client([], false)->fetch();
        $this->assertNotEmpty($this->calls);
        foreach ($this->calls as $call) {
            $this->assertSame('GET', $call['method']);
            $this->assertSame('PVEAPIToken=' . self::TOKEN_ID . '=' . self::SECRET, $call['headers']['Authorization']);
            // Le secret ne part jamais dans l'adresse.
            $this->assertStringNotContainsString(self::SECRET, $call['url']);
            $this->assertFalse($call['verify']);
        }
    }

    public function testErrorsStopTheReading(): void
    {
        $refused = $this->client(['/version' => 401])->fetch();
        $this->assertSame(ProxmoxClient::ERROR_UNAUTHORIZED, $refused['error']);
        $this->assertFalse($refused['complete']);

        $forbidden = $this->client(['/nodes/pve1/qemu/101/snapshot' => 403])->fetch();
        $this->assertSame(ProxmoxClient::ERROR_FORBIDDEN, $forbidden['error']);
        $this->assertFalse($forbidden['complete']);

        // Le nom du cluster demande Sys.Audit : un refus n'arrête pas la lecture.
        $noCluster = $this->client(['/cluster/status' => 403])->fetch();
        $this->assertTrue($noCluster['complete']);
        $this->assertSame('', $noCluster['hosts'][0]['cluster']);
    }

    public function testNotConfigured(): void
    {
        $client = new ProxmoxClient('', '', '');
        $this->assertSame(ProxmoxClient::ERROR_CONFIG, $client->fetch()['error']);
        $this->assertSame(ProxmoxClient::ERROR_CONFIG, $client->test()['error']);
    }

    public function testConnectionTest(): void
    {
        $this->assertSame(['version' => '8.2', 'error' => ''], $this->client()->test());
    }
}
