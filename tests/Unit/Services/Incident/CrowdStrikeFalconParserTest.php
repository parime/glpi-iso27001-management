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

use GlpiPlugin\Grcmanager\Services\Incident\CrowdStrikeFalconParser;
use PHPUnit\Framework\TestCase;

/**
 * Issue #850 : lecture des réponses de CrowdStrike Falcon, d'après les schémas de la documentation
 * (developer.crowdstrike.com) : jeton, enveloppe meta/errors/resources, postes et alertes.
 */
final class CrowdStrikeFalconParserTest extends TestCase
{
    public function testTokenIsReadFromTheDocumentedAnswer(): void
    {
        self::assertSame(
            'abc.def',
            CrowdStrikeFalconParser::token('{"access_token":"abc.def","token_type":"bearer","expires_in":1799}')
        );
        self::assertNull(CrowdStrikeFalconParser::token('{"token_type":"bearer"}'));
        self::assertNull(CrowdStrikeFalconParser::token('not json'));
    }

    public function testIdsReadResourcesAndTheTotalOfThePagination(): void
    {
        $page = CrowdStrikeFalconParser::ids(
            '{"meta":{"query_time":0.1,"pagination":{"offset":0,"limit":2,"total":7},"trace_id":"t"},'
            . '"errors":[],"resources":["a"," b ","",3]}'
        );
        self::assertSame(['ids' => ['a', 'b'], 'total' => 7], $page);
        // Pas de pagination : total inconnu.
        self::assertSame(['ids' => [], 'total' => null], CrowdStrikeFalconParser::ids('{"resources":[]}'));
        self::assertNull(CrowdStrikeFalconParser::ids('{"resources":"x"}'));
        self::assertNull(CrowdStrikeFalconParser::ids('<html>'));
        self::assertSame(
            [['device_id' => 'x']],
            CrowdStrikeFalconParser::resources('{"resources":[{"device_id":"x"},"y"]}')
        );
        self::assertNull(CrowdStrikeFalconParser::resources('null'));
    }

    public function testDeviceKeepsTheDocumentedFieldsAndFallsBackForTheSystem(): void
    {
        $device = CrowdStrikeFalconParser::device([
            'device_id'       => 'a1',
            'hostname'        => 'POSTE-01',
            'serial_number'   => 'SN1',
            'os_product_name' => '',
            'platform_name'   => 'Windows',
            'os_version'      => 'Windows 11',
            'agent_version'   => '7.20.1',
            'last_seen'       => '2026-06-14T12:00:00Z',
            'status'          => 'normal',
            'device_policies' => ['prevention' => ['policy_id' => 'p']],
        ]);
        self::assertSame([
            'device_id'     => 'a1',
            'computer_name' => 'POSTE-01',
            'serial'        => 'SN1',
            'os'            => 'Windows Windows 11',
            'agent_version' => '7.20.1',
            'last_seen'     => '2026-06-14T12:00:00Z',
            'status'        => 'normal',
        ], $device);
        self::assertNull(CrowdStrikeFalconParser::device(['hostname' => 'sans identifiant']));
    }

    public function testAlertIsMappedToTheEdrImportFields(): void
    {
        $alert = CrowdStrikeFalconParser::alert([
            'composite_id'      => str_repeat('c', 32) . ':ind:' . str_repeat('a', 32) . ':1-2-3',
            'created_timestamp' => '2026-06-10T12:00:00.000Z',
            'display_name'      => 'Alerte',
            'description'       => 'Description',
            'severity'          => 70,
            'severity_name'     => 'High',
            'tactic'            => 'Execution',
            'technique'         => 'Command and Scripting Interpreter',
            'technique_id'      => 'T1059',
            'agent_id'          => str_repeat('a', 32),
            'user_name'         => 'u',
            'cmdline'           => 'cmd /c',
            'sha256'            => str_repeat('d', 64),
            'md5'               => str_repeat('e', 32),
            'filepath'          => '\\Device\\x.exe',
            'filename'          => 'x.exe',
            'falcon_host_link'  => 'https://falcon.eu-1.crowdstrike.com/x',
            'status'            => 'new',
        ]);
        self::assertNotNull($alert);
        self::assertSame(75, strlen($alert['alert_id']));
        self::assertSame('High', $alert['severity']);
        self::assertSame('T1059 Command and Scripting Interpreter', $alert['technique']);
        self::assertSame('\\Device\\x.exe', $alert['file_name']);
        self::assertSame('https://falcon.eu-1.crowdstrike.com/x', $alert['console_url']);
        self::assertSame('', $alert['hostname']);
        // Nom de gravité absent : la valeur numérique est gardée.
        $numeric = CrowdStrikeFalconParser::alert(['composite_id' => 'x', 'severity' => 30]);
        self::assertSame('30', $numeric['severity'] ?? '');
        self::assertNull(CrowdStrikeFalconParser::alert(['display_name' => 'sans identifiant']));
    }

    public function testConsoleLinkIsKeptOnlyForHttpsCrowdStrikeAddresses(): void
    {
        self::assertSame('', CrowdStrikeFalconParser::consoleUrl('javascript:alert(1)'));
        self::assertSame('', CrowdStrikeFalconParser::consoleUrl('http://falcon.crowdstrike.com/x'));
        self::assertSame('', CrowdStrikeFalconParser::consoleUrl('https://crowdstrike.com.evil.example/x'));
        $link = 'https://falcon.us-2.crowdstrike.com/a';
        self::assertSame($link, CrowdStrikeFalconParser::consoleUrl($link));
    }

    public function testApiDateIsUtcForFql(): void
    {
        self::assertSame('2026-06-10T12:00:00Z', CrowdStrikeFalconParser::apiDate('2026-06-10T14:00:00+02:00'));
        self::assertSame('1970-01-01T00:00:00Z', CrowdStrikeFalconParser::apiDate('pas une date'));
    }
}
