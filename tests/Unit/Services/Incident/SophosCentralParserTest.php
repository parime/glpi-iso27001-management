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

namespace GlpiPlugin\Grcmanager\Tests\Services\Incident;

use GlpiPlugin\Grcmanager\Services\Incident\SophosCentralParser;
use PHPUnit\Framework\TestCase;

/**
 * Issue #850 : lecture des réponses de Sophos Central, d'après les exemples de la documentation.
 */
final class SophosCentralParserTest extends TestCase
{
    public function testWhoamiAndDataRegionFollowThePublishedHosts(): void
    {
        $who = SophosCentralParser::whoami((string) json_encode([
            'id' => '57ca9a6b-885f-4e36-95ec-290548c26059', 'idType' => 'tenant',
            'apiHosts' => [
                'global'     => 'https://api.central.sophos.com',
                'dataRegion' => 'https://api-us03.central.sophos.com',
            ],
        ]));

        self::assertSame('tenant', $who['type'] ?? '');
        self::assertSame(
            'https://api-us03.central.sophos.com',
            SophosCentralParser::normalizeDataRegion($who['data_region'] ?? '')
        );
        self::assertSame(
            'https://api-eu02.central.sophos.com',
            SophosCentralParser::normalizeDataRegion('https://api-eu02.central.sophos.com/')
        );
        foreach (
            [
                'http://api-eu01.central.sophos.com', 'https://api-eu01.central.sophos.com.example.test',
                'https://evil.example.test', 'https://user:pw@api-eu01.central.sophos.com',
                'https://api-eu01.central.sophos.com:8443', 'https://api-eu01.central.sophos.com/x', '',
            ] as $refused
        ) {
            self::assertNull(SophosCentralParser::normalizeDataRegion($refused), $refused);
        }
        self::assertNull(SophosCentralParser::whoami('{"idType":"tenant"}'));
    }

    public function testTokenIsReadFromTheDocumentedAnswer(): void
    {
        self::assertSame(
            'abc.def',
            SophosCentralParser::token('{"access_token":"abc.def","expires_in":3600,"token_type":"bearer"}')
        );
        self::assertNull(SophosCentralParser::token('{"errorCode":"success"}'));
        self::assertNull(SophosCentralParser::token('not json'));
    }

    public function testPageReadsTheNextKeyAndTheOptionalItemCount(): void
    {
        $page = SophosCentralParser::page(
            '{"pages":{"fromKey":"3cc3deef","nextKey":"49bbba02","size":50,"maxSize":100},"items":[{"id":"a"}]}'
        );
        self::assertSame('49bbba02', $page['next_key'] ?? null);
        self::assertNull($page['total'] ?? null);
        self::assertCount(1, $page['items'] ?? []);

        $last = SophosCentralParser::page('{"pages":{"size":50,"maxSize":100,"items":7},"items":[]}');
        self::assertNotNull($last);
        self::assertNull($last['next_key']);
        self::assertSame(7, $last['total'] ?? null);
        self::assertNull(SophosCentralParser::page('{"pages":{}}'));
    }

    public function testEndpointKeepsHealthTamperProtectionAndAgentVersion(): void
    {
        // Reprise de l'exemple du guide « Getting started as a Tenant ».
        $endpoint = SophosCentralParser::endpoint([
            'id' => '4f725e46-a174-45a7-a352-49ed15840ab1', 'type' => 'computer', 'hostname' => 'DESKTOP-F82003',
            'health' => ['overall' => 'good', 'threats' => ['status' => 'good'], 'services' => ['status' => 'bad']],
            'os' => ['isServer' => false, 'platform' => 'windows', 'name' => 'Windows 10 Pro'],
            'assignedProducts' => [
                ['code' => 'endpointProtection', 'version' => '10.8.3.441'],
                ['code' => 'interceptX', 'version' => '2.0.14'],
                ['code' => 'coreAgent', 'version' => '2.4.0'],
            ],
            'lastSeenAt' => '2019-08-29T10:20:29.375Z',
        ]);

        self::assertNotNull($endpoint);
        self::assertSame('DESKTOP-F82003', $endpoint['computer_name']);
        self::assertSame('', $endpoint['serial']);
        self::assertSame('good', $endpoint['health']);
        self::assertSame('bad', $endpoint['services_health']);
        self::assertNull($endpoint['tamper_protection']);
        self::assertSame('2.4.0', $endpoint['agent_version']);
        self::assertStringContainsString('interceptX 2.0.14', $endpoint['products']);
        $odd = SophosCentralParser::endpoint(['id' => 'x', 'health' => ['overall' => 'odd']]);
        self::assertSame('unknown', $odd['health'] ?? '');
        self::assertNull(SophosCentralParser::endpoint(['hostname' => 'sans-id']));
    }

    public function testOnlyDetectionAlertsBecomeProposals(): void
    {
        // Reprise de l'exemple de la référence GET /common/v1/alerts, catégorie changée.
        $item = [
            'id' => 'f9415c5f-e0e9-41d7-8126-1956223a66f1', 'category' => 'pua',
            'description' => 'Generic reputation PUA detected C:\\Temp\\WinExeSvc.exe',
            'managedAgent' => ['id' => 'bb90527d-73a8-4e6e-85c6-20c2e0c5bc6f', 'type' => 'computer'],
            'person' => ['id' => '17dd896f-ee9f-4f7d-a2a2-6a8c0b48ff15'],
            'product' => 'endpoint', 'raisedAt' => '2021-02-12T15:04:53.780', 'severity' => 'medium',
            'type' => 'Event::Endpoint::PUADetected',
        ];
        $proposal = SophosCentralParser::alert($item);

        self::assertNotNull($proposal);
        self::assertSame('f9415c5f-e0e9-41d7-8126-1956223a66f1', $proposal['alert_id']);
        self::assertSame('bb90527d-73a8-4e6e-85c6-20c2e0c5bc6f', $proposal['agent_id']);
        self::assertSame('medium', $proposal['severity']);
        self::assertSame('pua', $proposal['classification']);
        self::assertSame('', $proposal['technique']);
        self::assertSame(SophosCentralParser::CONSOLE_URL, $proposal['console_url']);

        self::assertNull(SophosCentralParser::alert(['category' => 'updating'] + $item));
        self::assertNull(SophosCentralParser::alert(['id' => ''] + $item));
        self::assertSame('', SophosCentralParser::alert(['severity' => 'critical'] + $item)['severity'] ?? 'x');
    }

    public function testRaisedAtWithoutTimezoneIsReadAsUtc(): void
    {
        self::assertSame('2021-02-12T15:04:53.780Z', SophosCentralParser::apiDate('2021-02-12T15:04:53.780'));
    }
}
