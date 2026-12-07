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

use GlpiPlugin\Grcmanager\Services\Virtualization\VCenterClient;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #840 : client vCenter en lecture seule, sur un faux serveur dont les réponses suivent la
 * vSphere Automation API 8.0.3 (tests/fixtures/virtualization/vcenter-api-example-test.json ;
 * https://developer.broadcom.com/xapis/vsphere-automation-api/8.0.3/). Aucun appel réseau.
 */
final class VCenterClientTest extends TestCase
{
    private const BASE = 'https://vcenter.example.test';
    private const USER = 'audit@vsphere.local';
    private const PASSWORD = 'mot-de-passe-fictif';

    /** @var list<array{method: string, url: string, headers: array<string, string>}> */
    private array $calls = [];

    /**
     * @param array<string, int> $statuses « MÉTHODE chemin » => statut imposé
     */
    private function client(array $statuses = []): VCenterClient
    {
        $this->calls = [];
        $answers = json_decode(
            (string) file_get_contents(__DIR__ . '/../../../fixtures/virtualization/vcenter-api-example-test.json'),
            true
        );

        return new VCenterClient(
            self::BASE,
            self::USER,
            self::PASSWORD,
            true,
            function (string $method, string $url, array $headers, bool $verifyTls) use ($answers, $statuses): array {
                $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers];
                $key = $method . ' ' . substr($url, strlen(self::BASE));
                if (isset($statuses[$key])) {
                    return ['status' => $statuses[$key], 'body' => '', 'retry_after' => 0];
                }
                if (!isset($answers[$key])) {
                    return ['status' => 404, 'body' => '', 'retry_after' => 0];
                }
                [$status, $body] = $answers[$key];

                return [
                    'status'      => (int) $status,
                    'body'        => $body === null ? '' : (string) json_encode($body),
                    'retry_after' => 0,
                ];
            }
        );
    }

    public function testOnlyReadRequestsAreAllowed(): void
    {
        $this->assertTrue(VCenterClient::isAllowed('POST', '/api/session'));
        $this->assertTrue(VCenterClient::isAllowed('DELETE', '/api/session'));
        $this->assertTrue(VCenterClient::isAllowed('GET', '/api/vcenter/vm'));
        $this->assertTrue(VCenterClient::isAllowed('GET', '/api/vcenter/vm/vm-42/guest/identity'));
        $this->assertFalse(VCenterClient::isAllowed('POST', '/api/vcenter/vm/vm-42/power'));
        $this->assertFalse(VCenterClient::isAllowed('DELETE', '/api/vcenter/vm/vm-42'));
        $this->assertFalse(VCenterClient::isAllowed('PATCH', '/api/vcenter/vm/vm-42'));
        $this->assertFalse(VCenterClient::isAllowed('GET', '/api/vcenter/vm/vm-42/hardware'));
        $this->assertFalse(VCenterClient::isAllowed('GET', '/api/session'));
    }

    public function testFetchReadsClustersHostsAndVms(): void
    {
        $result = $this->client()->fetch();
        $this->assertSame('', $result['error']);
        $this->assertTrue($result['complete']);
        $hosts = array_column($result['hosts'], null, 'key');
        $this->assertSame('Production', $hosts['host-10']['cluster']);
        $this->assertTrue($hosts['host-10']['ha_enabled']);
        $this->assertSame('', $hosts['host-11']['cluster']);
        $this->assertNull($hosts['host-11']['ha_enabled']);

        $vms = array_column($result['vms'], null, 'key');
        $this->assertSame(['vm-42', 'vm-44', 'vm-43'], array_keys($vms));
        $this->assertSame('esx01.example.test', $vms['vm-42']['host']);
        $this->assertSame(Rules::HA_PROTECTED, $vms['vm-42']['ha']);
        $this->assertSame('4211a1b2-c3d4-4e5f-8a6b-7c8d9e0f1a2b', $vms['vm-42']['uuid']);
        $this->assertSame('crm-app.example.test', $vms['vm-42']['hostname']);
        $this->assertSame(['192.0.2.42'], $vms['vm-42']['ips']);
        $this->assertSame('Red Hat Enterprise Linux 9 (64-bit)', $vms['vm-42']['os']);
        // VMware Tools absent (503) : non bloquant, système déclaré gardé.
        $this->assertSame('', $vms['vm-44']['hostname']);
        $this->assertSame('RHEL_9_64', $vms['vm-44']['os']);
        // Hôte hors cluster : pas de haute disponibilité ; instantanés non disponibles par l'API REST.
        $this->assertSame(Rules::HA_NONE, $vms['vm-43']['ha']);
        $this->assertSame('stopped', $vms['vm-43']['power']);
        $this->assertNull($vms['vm-43']['snapshot_count']);
    }

    public function testSessionIsOpenedThenClosed(): void
    {
        $this->client()->fetch();
        $first = $this->calls[0];
        $last = $this->calls[count($this->calls) - 1];
        $this->assertSame('POST', $first['method']);
        $this->assertSame(
            'Basic ' . base64_encode(self::USER . ':' . self::PASSWORD),
            $first['headers']['Authorization']
        );
        $this->assertSame('DELETE', $last['method']);
        foreach (array_slice($this->calls, 1) as $call) {
            $this->assertSame('fictive-session-0001', $call['headers']['vmware-api-session-id']);
            $this->assertArrayNotHasKey('Authorization', $call['headers']);
            $this->assertStringNotContainsString(self::PASSWORD, $call['url']);
            $this->assertContains($call['method'], ['GET', 'DELETE']);
        }
    }

    public function testErrors(): void
    {
        $refused = $this->client(['POST /api/session' => 401])->fetch();
        $this->assertSame(VCenterClient::ERROR_UNAUTHORIZED, $refused['error']);
        $this->assertFalse($refused['complete']);

        $forbidden = $this->client(['GET /api/vcenter/host' => 403])->fetch();
        $this->assertSame(VCenterClient::ERROR_FORBIDDEN, $forbidden['error']);
        // La session est fermée même après une erreur.
        $this->assertSame('DELETE', $this->calls[count($this->calls) - 1]['method']);

        $this->assertSame(VCenterClient::ERROR_CONFIG, (new VCenterClient('', '', ''))->fetch()['error']);
        $this->assertSame(['error' => ''], $this->client()->test());
    }
}
