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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Endpoint;

use GlpiPlugin\Grcmanager\Services\Access\EntraGraphClient;
use GlpiPlugin\Grcmanager\Services\Endpoint\DefenderEndpointReader;
use GlpiPlugin\Grcmanager\Services\Endpoint\IntuneDeviceReader;
use PHPUnit\Framework\TestCase;

/**
 * Issue #839 : lecture d'Intune (Microsoft Graph) et de Defender for Endpoint par un faux serveur en
 * mémoire qui rejoue les réponses d'exemple de la documentation Microsoft Learn
 * (tests/fixtures/endpoint). Aucun appel réseau ; assertions sur des codes et des valeurs lues.
 */
final class EndpointReadersTest extends TestCase
{
    private const TENANT = 'exemple.onmicrosoft.com';
    private const CLIENT = '11111111-2222-3333-4444-555555555555';

    /** @var list<array{method: string, url: string, body: ?string}> */
    private array $calls = [];

    /**
     * @param list<array{status: int, body: string, retry_after?: int}> $responses réponses des GET, dans l'ordre
     */
    private function client(array $responses, int $tokenStatus = 200): EntraGraphClient
    {
        return new EntraGraphClient(
            self::TENANT,
            self::CLIENT,
            'secret-fictif',
            function (
                string $method,
                string $url,
                array $headers,
                ?string $body
            ) use (
                &$responses,
                $tokenStatus
            ): array {
                $this->calls[] = ['method' => $method, 'url' => $url, 'body' => $body];
                if ($method === 'POST') {
                    return [
                        'status'      => $tokenStatus,
                        'body'        => $tokenStatus === 200 ? '{"access_token":"jeton-fictif"}' : '{}',
                        'retry_after' => 0,
                    ];
                }

                return (array_shift($responses) ?? ['status' => 500, 'body' => '']) + ['retry_after' => 0];
            },
            static function (int $seconds): void {
            }
        );
    }

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../../../fixtures/endpoint/' . $name);
    }

    /** @return list<array{method: string, url: string, body: ?string}> */
    private function gets(): array
    {
        return array_values(array_filter($this->calls, static fn (array $c): bool => $c['method'] === 'GET'));
    }

    public function testIntuneReadsTheDocumentedProperties(): void
    {
        $reader = new IntuneDeviceReader($this->client([
            ['status' => 200, 'body' => self::fixture('intune-managed-devices-doc-example.json')],
        ]));
        $result = $reader->read();

        self::assertSame('', $result['error']);
        self::assertCount(2, $result['devices']);
        [$doc, $pc] = $result['devices'];
        self::assertSame('705c034c-034c-705c-4c03-5c704c035c70', $doc['key']);
        self::assertSame('compliant', $doc['compliance']);
        self::assertTrue($doc['encrypted']);
        self::assertSame('company', $doc['owner']);
        self::assertNotNull($doc['last_sync'], 'Fraction de 7 chiffres et fuseau -08:00 lus.');
        self::assertSame('noncompliant', $pc['compliance']);
        self::assertFalse($pc['encrypted']);
        self::assertSame('SN-GRC-839-07', $pc['serial']);
        self::assertSame('80fe8ff8-2624-418e-9591-41f0491218f9', $pc['aad_id']);
        self::assertArrayNotHasKey('upn', $pc, 'Aucun compte utilisateur gardé.');

        $gets = $this->gets();
        self::assertSame(EntraGraphClient::INTUNE_DEVICES_URL, $gets[0]['url'], 'Requête documentée, sans paramètre.');
        $token = $this->calls[0];
        self::assertStringContainsString('scope=' . rawurlencode(EntraGraphClient::SCOPE), (string) $token['body']);
    }

    public function testIntuneFollowsNextLinkAndReportsErrors(): void
    {
        $next = EntraGraphClient::INTUNE_DEVICES_URL . '?$skiptoken=page2';
        $reader = new IntuneDeviceReader($this->client([
            ['status' => 200, 'body' => (string) json_encode([
                'value' => [['id' => 'a', 'complianceState' => 'inGracePeriod']], '@odata.nextLink' => $next,
            ])],
            ['status' => 200, 'body' => (string) json_encode([
                'value' => [['id' => 'b', 'complianceState' => 'valeur-inconnue']],
            ])],
        ]));
        $result = $reader->read();
        self::assertSame(['inGracePeriod', 'unknown'], array_column($result['devices'], 'compliance'));
        self::assertSame($next, $this->gets()[1]['url']);

        self::assertSame(
            EntraGraphClient::ERROR_FORBIDDEN,
            (new IntuneDeviceReader($this->client([['status' => 403, 'body' => '']])))->read()['error']
        );
        self::assertSame(
            EntraGraphClient::ERROR_UNAUTHORIZED,
            (new IntuneDeviceReader($this->client([], 401)))->read()['error']
        );
    }

    public function testDefenderUsesItsOwnTokenAndAggregatesVulnerabilities(): void
    {
        $client = $this->client([
            ['status' => 200, 'body' => self::fixture('defender-machines-doc-example.json')],
            ['status' => 200, 'body' => self::fixture('defender-vulnerabilities-doc-example.json')],
        ])->forDefender();
        $result = (new DefenderEndpointReader($client))->read();

        self::assertSame('', $result['error']);
        $byId = array_column($result['devices'], null, 'key');
        $doc = $byId['1e5bc9d7e413ddd7902c2932e418702b84d0cc07'];
        self::assertSame(['Active', 'Low', 'Low'], [$doc['health'], $doc['exposure'], $doc['risk']]);
        self::assertSame('mymachine1.contoso.com', $doc['name']);
        self::assertSame(0, $doc['vulns']['total']);
        $pc = $byId['5afa3afc92a7c63d4b70129e0a6f33f63a427e21'];
        self::assertSame('80fe8ff8-2624-418e-9591-41f0491218f9', $pc['aad_id']);
        self::assertSame(['Inactive', 'High'], [$pc['health'], $pc['exposure']]);
        // CVE-2026-0839 sur deux logiciels : comptée une fois, gravité la plus haute (Critical).
        self::assertSame(
            ['total' => 2, 'critical' => 1, 'high' => 0, 'medium' => 0, 'low' => 1],
            array_intersect_key($pc['vulns'], array_flip(['total', 'critical', 'high', 'medium', 'low']))
        );
        self::assertSame(['CVE-2026-0839', 'CVE-2020-6494'], $pc['vulns']['cves']);

        // Issue #1410 : chaque couple machine et CVE, un par logiciel touché, pour le suivi du parc.
        self::assertCount(4, $result['findings']);
        self::assertSame([
            'machine'     => '7a704e17d1c2977c0e7b665fb18ae6e1fe7f3283',
            'cve'         => 'CVE-2016-3348',
            'severity'    => 'low',
            'application' => 'microsoft windows_server_2012_r2',
            'version'     => '6.3.9600.19728',
            'fixing_kb'   => '3185911',
        ], $result['findings'][1]);
        self::assertSame(
            ['critical', 'high'],
            array_column(array_slice($result['findings'], 2), 'severity'),
            'CVE-2026-0839 : une ligne par logiciel, regroupées ensuite par le suivi.'
        );

        self::assertStringContainsString(
            'scope=' . rawurlencode(EntraGraphClient::DEFENDER_SCOPE),
            (string) $this->calls[0]['body']
        );
        $gets = $this->gets();
        self::assertSame(EntraGraphClient::DEFENDER_API . 'machines?$top=10000&$skip=0', $gets[0]['url']);
        self::assertSame(
            EntraGraphClient::DEFENDER_API . 'vulnerabilities/machinesVulnerabilities?$top=10000&$skip=0',
            $gets[1]['url']
        );
    }

    public function testDefenderFindingsIgnoreLinesWithoutMachineOrValidCve(): void
    {
        $findings = DefenderEndpointReader::findings([
            ['machineId' => 'm1', 'cveId' => 'cve-2024-1234', 'severity' => 'Medium', 'productName' => 'app',
                'productVendor' => 'vendor', 'productVersion' => '1.2', 'fixingKbId' => null],
            ['machineId' => '', 'cveId' => 'CVE-2024-1234', 'severity' => 'High'],
            ['machineId' => 'm2', 'cveId' => 'TVM-2024-0001', 'severity' => 'High'],
            ['machineId' => 'm3', 'cveId' => 'CVE-2024-5678', 'severity' => 'Inconnue'],
        ]);

        self::assertSame(['m1', 'm3'], array_column($findings, 'machine'));
        self::assertSame(['CVE-2024-1234', 'CVE-2024-5678'], array_column($findings, 'cve'));
        self::assertSame(['medium', ''], array_column($findings, 'severity'));
        self::assertSame(['vendor app', ''], array_column($findings, 'application'));
        self::assertSame('', $findings[0]['fixing_kb']);
    }

    public function testDefenderPagesWithSkipWhileAPageIsFull(): void
    {
        $machine = static fn (string $id): array => ['id' => $id, 'computerDnsName' => $id];
        $client = $this->client([
            ['status' => 200, 'body' => (string) json_encode(['value' => [$machine('m1'), $machine('m2')]])],
            ['status' => 200, 'body' => (string) json_encode(['value' => [$machine('m3')]])],
            ['status' => 404, 'body' => ''],
        ])->forDefender();
        $result = (new DefenderEndpointReader($client, 2))->read();
        // 404 sur les vulnérabilités : ce n'est pas l'absence de machines, l'erreur remonte.
        self::assertSame(EntraGraphClient::ERROR_NOT_FOUND, $result['error']);
        $gets = $this->gets();
        self::assertStringEndsWith('machines?$top=2&$skip=0', $gets[0]['url']);
        self::assertStringEndsWith('machines?$top=2&$skip=2', $gets[1]['url']);

        $this->calls = [];
        $empty = (new DefenderEndpointReader($this->client([
            ['status' => 404, 'body' => ''],
            ['status' => 200, 'body' => '{"value":[]}'],
        ])->forDefender()))->read();
        self::assertSame(['', []], [$empty['error'], $empty['devices']], '404 : aucune machine récente (documenté).');
    }

    public function testDefenderDisabledFeatureIsALicenceProblemAndOtherHostsAreRefused(): void
    {
        $disabled = (string) json_encode(['error' => [
            'code'   => EntraGraphClient::DEFENDER_DISABLED_CODE,
            'message' => 'Tenant feature is not enabled',
            'target' => 'x',
        ]]);
        $defender = static fn (EntraGraphClient $client): DefenderEndpointReader => new DefenderEndpointReader(
            $client->forDefender()
        );
        $result = $defender($this->client([['status' => 403, 'body' => $disabled]]))->read();
        self::assertSame(EntraGraphClient::ERROR_LICENSE, $result['error']);

        $forbidden = (string) json_encode(['error' => ['code' => 'Forbidden', 'message' => 'x', 'target' => 'y']]);
        $result = $defender($this->client([['status' => 403, 'body' => $forbidden]]))->read();
        self::assertSame(EntraGraphClient::ERROR_FORBIDDEN, $result['error']);

        // Le client Defender ne lit rien sur Graph, ni l'inverse.
        $onDefender = $this->client([])->forDefender()->fetchCollection(EntraGraphClient::INTUNE_DEVICES_URL);
        self::assertSame(EntraGraphClient::ERROR_INVALID, $onDefender['error']);
        $onGraph = $this->client([])->fetchCollection(EntraGraphClient::DEFENDER_API . 'machines');
        self::assertSame(EntraGraphClient::ERROR_INVALID, $onGraph['error']);
    }

    public function testDefenderWaitsOnRetryAfterOnlyForTheAutomaticReading(): void
    {
        // Sur clic, pas d'attente : 429 remonte tel quel (Retry-After documenté, common-errors).
        $result = (new DefenderEndpointReader($this->client([
            ['status' => 429, 'body' => '', 'retry_after' => 30],
        ])->forDefender()))->read();
        self::assertSame(EntraGraphClient::ERROR_RATE_LIMITED, $result['error']);

        // Tâche automatique : la même page est redemandée après l'attente.
        $this->calls = [];
        $result = (new DefenderEndpointReader($this->client([
            ['status' => 429, 'body' => '', 'retry_after' => 30],
            ['status' => 200, 'body' => '{"value":[]}'],
            ['status' => 200, 'body' => '{"value":[]}'],
        ])->allowWaiting()->forDefender()))->read();
        self::assertSame('', $result['error']);
        $gets = $this->gets();
        self::assertSame($gets[0]['url'], $gets[1]['url']);
    }
}
