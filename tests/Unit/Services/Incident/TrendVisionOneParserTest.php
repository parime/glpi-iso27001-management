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

use GlpiPlugin\Grcmanager\Services\Incident\TrendVisionOneParser;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1918 : lecture des objets de Trend Vision One, sur la forme des exemples officiels (voir
 * TrendVisionOneParser), valeurs fictives.
 */
final class TrendVisionOneParserTest extends TestCase
{
    public function testPageReadsItemsNextLinkAndTotal(): void
    {
        self::assertSame(
            ['items' => [['id' => 'a']], 'next_link' => 'https://x', 'total' => 7],
            TrendVisionOneParser::page('{"totalCount":7,"count":1,"items":[{"id":"a"},"x"],"nextLink":"https://x"}')
        );
        // Dernière page : nextLink absent ou null ; totalCount absent.
        self::assertSame(
            ['items' => [], 'next_link' => '', 'total' => null],
            TrendVisionOneParser::page('{"items":[],"nextLink":null}')
        );
        self::assertNull(TrendVisionOneParser::page('{"error":{"code":"x"}}'));
        self::assertNull(TrendVisionOneParser::page('not json'));

        $many = json_encode(['items' => array_fill(0, TrendVisionOneParser::MAX_ITEMS + 5, ['id' => 'a'])]);
        self::assertCount(
            TrendVisionOneParser::MAX_ITEMS,
            TrendVisionOneParser::page((string) $many)['items'] ?? []
        );
    }

    public function testEndpointKeepsTheDocumentedFields(): void
    {
        $endpoint = TrendVisionOneParser::endpoint([
            'agentGuid'       => 'guid-1',
            'endpointName'    => 'POSTE-1',
            'serialNumber'    => 'SN1',
            'osName'          => 'Windows 11',
            'osVersion'       => '10.0',
            'type'            => 'desktop',
            'isolationStatus' => 'on',
            'eppAgent'        => ['version' => '14.0', 'lastConnectedDateTime' => '2026-06-10T08:00:00Z'],
            'edrSensor'       => [
                'version' => '1.2', 'status' => 'enabled', 'lastConnectedDateTime' => '2026-06-12T08:00:00Z',
            ],
        ]);

        self::assertNotNull($endpoint);
        self::assertSame('guid-1', $endpoint['agent_guid']);
        self::assertSame('POSTE-1', $endpoint['computer_name']);
        self::assertSame('SN1', $endpoint['serial']);
        self::assertSame('Windows 11 10.0', $endpoint['os']);
        self::assertSame('14.0', $endpoint['agent_version']);
        self::assertSame('on', $endpoint['isolation']);
        self::assertSame('2026-06-12T08:00:00Z', $endpoint['last_seen']);
        self::assertSame('2026-06-12T08:00:00Z', $endpoint['protected_at']);
    }

    public function testADisabledSensorDoesNotCountAsProtection(): void
    {
        $sensor = ['status' => 'disabled', 'version' => '1.2', 'lastConnectedDateTime' => '2026-06-12T08:00:00Z'];
        $alone = TrendVisionOneParser::endpoint(['agentGuid' => 'g', 'edrSensor' => $sensor]);
        self::assertSame('2026-06-12T08:00:00Z', $alone['last_seen'] ?? null);
        self::assertSame('', $alone['protected_at'] ?? null);
        self::assertSame('1.2', $alone['agent_version'] ?? null);

        $both = TrendVisionOneParser::endpoint([
            'agentGuid' => 'g',
            'edrSensor' => $sensor,
            'eppAgent'  => ['lastConnectedDateTime' => '2026-06-10T08:00:00Z'],
        ]);
        self::assertSame('2026-06-10T08:00:00Z', $both['protected_at'] ?? null);

        // Poste découvert sans agent, sans date, ou sans identifiant.
        $bare = TrendVisionOneParser::endpoint(['agentGuid' => 'g', 'eppAgent' => null]);
        self::assertSame('', $bare['last_seen'] ?? null);
        self::assertSame('', $bare['protected_at'] ?? null);
        self::assertNull(TrendVisionOneParser::endpoint(['endpointName' => 'SANS-ID']));
    }

    public function testAlertUsesTheFirstHostAndAccount(): void
    {
        $alert = TrendVisionOneParser::alert([
            'id'              => 'WB-1',
            'status'          => 'In Progress',
            'model'           => 'phpu-1918-model',
            'description'     => 'phpu-1918-description',
            'severity'        => 'critical',
            'createdDateTime' => '2026-06-10T08:00:00Z',
            'workbenchLink'   => 'https://portal.xdr.trendmicro.com/index.html#/workbench/alerts/WB-1',
            'impactScope'     => ['entities' => [
                ['entityType' => 'account', 'entityValue' => 'domaine\\compte'],
                ['entityType' => 'host', 'entityValue' => ['guid' => 'g1', 'name' => 'H1', 'ips' => ['192.0.2.1']]],
                ['entityType' => 'host', 'entityValue' => ['guid' => 'g2', 'name' => 'H2']],
            ]],
            'indicators'      => [
                ['id' => 1, 'type' => 'registry_key', 'value' => 'hklm'],
                ['id' => 2, 'type' => 'command_line', 'value' => 'outil.exe'],
                ['id' => 3, 'type' => 'fullpath', 'value' => 'c:\\outil.exe'],
            ],
        ]);

        self::assertNotNull($alert);
        self::assertSame('WB-1', $alert['alert_id']);
        self::assertSame('phpu-1918-model', $alert['title']);
        self::assertSame('phpu-1918-description', $alert['classification']);
        self::assertSame('critical', $alert['severity']);
        self::assertSame('H1', $alert['hostname']);
        self::assertSame('g1', $alert['agent_id']);
        self::assertSame('domaine\\compte', $alert['username']);
        self::assertSame('outil.exe', $alert['command_line']);
        self::assertSame('c:\\outil.exe', $alert['file_name']);
        self::assertSame('In Progress', $alert['status']);
        self::assertStringStartsWith('https://portal.xdr.trendmicro.com/', $alert['console_url']);
    }

    public function testAlertOfAnotherShapeIsReadWithoutError(): void
    {
        // Alerte TI, ou entité sans objet : ni description, ni règle, ni poste.
        $alert = TrendVisionOneParser::alert([
            'id'                  => 'WB-2',
            'investigationStatus' => 'New',
            'impactScope'         => ['entities' => ['x', ['entityType' => 'host', 'entityValue' => 'texte']]],
            'matchedRules'        => 'x',
            'indicators'          => null,
        ]);
        self::assertNotNull($alert);
        self::assertSame('WB-2', $alert['title']);
        self::assertSame('', $alert['hostname']);
        self::assertSame('', $alert['technique']);
        self::assertSame('New', $alert['status']);
        self::assertNull(TrendVisionOneParser::alert(['model' => 'sans identifiant']));
    }

    public function testTechniquesAreCleanedAndLimitedToKnownOnes(): void
    {
        $rules = static fn (array $ids): array => [
            'matchedRules' => [['matchedFilters' => [['mitreTechniqueIds' => $ids]]]],
        ];
        // Préfixe de version, doublon, identifiant retiré d'ATT&CK, valeurs impropres.
        self::assertSame(
            ['T1548.002', 'T1112'],
            TrendVisionOneParser::techniques($rules(['V9.T1548.002', 'T1112', 'T1088', 't1112', '', 5, '<b>']))
        );
        self::assertSame([], TrendVisionOneParser::techniques([]));
    }

    public function testConsoleLinkIsKeptOnlyForTrend(): void
    {
        foreach (['https://portal.eu.xdr.trendmicro.com/#/a', 'https://portal.xdr.trendmicro.co.jp/#/a'] as $url) {
            self::assertSame($url, TrendVisionOneParser::consoleUrl($url));
        }
        $refused = [
            '', 'javascript:alert(1)', 'http://portal.xdr.trendmicro.com/', 'https://eviltrendmicro.com/',
            'https://trendmicro.com.evil.example.test/', 'https://trendmicro.com@evil.example.test/',
        ];
        foreach ($refused as $url) {
            self::assertSame('', TrendVisionOneParser::consoleUrl($url), $url);
        }
    }
}
