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

use GlpiPlugin\Grcmanager\Services\Incident\EsetProtectParser;
use PHPUnit\Framework\TestCase;

/**
 * Issue #850 : lecture des réponses d'ESET Connect, d'après les exemples et schémas de la
 * documentation (help.eset.com/eset_connect).
 */
final class EsetProtectParserTest extends TestCase
{
    public function testTokenIsReadFromTheDocumentedAnswer(): void
    {
        self::assertSame(
            'abc.def',
            EsetProtectParser::token(
                '{"access_token":"abc.def","refresh_token":"r","token_type":"Bearer","expires_in":3600}'
            )
        );
        self::assertNull(EsetProtectParser::token('{"token_type":"Bearer"}'));
        self::assertNull(EsetProtectParser::token('not json'));
    }

    public function testPageReadsTheNextPageTokenAndTheTotal(): void
    {
        $page = EsetProtectParser::page(
            '{"detections":[{"uuid":"a"}],"nextPageToken":"tok","totalSize":"12"}',
            'detections'
        );
        self::assertSame('tok', $page['next_token'] ?? null);
        self::assertSame(12, $page['total'] ?? null);
        self::assertCount(1, $page['items'] ?? []);

        // Dernière page : nextPageToken vide ou absent ; liste vide omise.
        $last = EsetProtectParser::page('{"nextPageToken":""}', 'devices');
        self::assertNotNull($last);
        self::assertNull($last['next_token']);
        self::assertSame([], $last['items']);
        self::assertSame(3, EsetProtectParser::page('{"devices":[],"totalSize":3}', 'devices')['total'] ?? null);
        self::assertNull(EsetProtectParser::page('{"devices":"x"}', 'devices'));
        self::assertNull(EsetProtectParser::page('{}', 'unknown'));
    }

    public function testDeviceKeepsHostnameBiosSerialStatusAndComponents(): void
    {
        // Champs de l'exemple de réponse de GET /v1/devices, valeurs des descriptions du schéma.
        $device = EsetProtectParser::device([
            'uuid' => '123e4567-e89b-12d3-a456-426614174000', 'displayName' => 'Boss',
            'systemHostname' => 'DESKTOP-ABC123', 'enrollmentStatus' => 'DEVICE_ENROLLMENT_STATUS_FINISHED',
            'functionalityStatus' => 'DEVICE_FUNCTIONALITY_STATUS_ATTENTION_REQUIRED',
            'functionalityProblemCount' => '2', 'isMuted' => false,
            'hardwareProfiles' => [['bios' => ['manufacturer' => 'LENOVO', 'serialNumber' => 'MP10DQAF']]],
            'operatingSystem' => ['displayName' => 'Microsoft Windows 10 Enterprise 2015 LTSB'],
            'deployedComponents' => [['displayName' => 'ESET Management Agent', 'version' => ['name' => '10.2.3.145']]],
            'lastSyncTime' => '2026-01-02T03:04:05Z',
        ]);

        self::assertNotNull($device);
        self::assertSame('DESKTOP-ABC123', $device['computer_name']);
        self::assertSame('Boss', $device['display_name']);
        self::assertSame('MP10DQAF', $device['serial']);
        self::assertSame('required', $device['functionality']);
        self::assertSame(2, $device['problems']);
        self::assertSame('finished', $device['enrollment']);
        self::assertSame('ESET Management Agent 10.2.3.145', $device['components']);

        // Sans nom système (mobile, poste découvert) : le nom affiché sert de nom.
        $odd = EsetProtectParser::device(['uuid' => 'x', 'displayName' => 'Lemon', 'functionalityStatus' => 'ODD']);
        self::assertSame('Lemon', $odd['computer_name'] ?? '');
        self::assertSame('unknown', $odd['functionality'] ?? '');
        self::assertSame('unknown', $odd['enrollment'] ?? '');
        self::assertNull(EsetProtectParser::device(['displayName' => 'sans-uuid']));
    }

    public function testDetectionBecomesAProposalWithItsDeviceAndSeverity(): void
    {
        // Champs de l'exemple de GET /v1/detections, valeurs des descriptions du schéma.
        $item = [
            'uuid' => '123e4567-e89b-12d3-a456-426614174000', 'category' => 'DETECTION_CATEGORY_ANTIVIRUS',
            'context' => [
                'deviceUuid' => 'd1', 'userName' => 'CORP\\jdoe', 'process' => ['path' => 'C:\\Temp\\a.exe'],
            ],
            'displayName' => 'Win32/Kingsoft.B', 'objectName' => 'eicar.com', 'objectTypeName' => 'File',
            'objectHashSha256' => str_repeat('b', 64), 'occurTime' => '2026-01-02T03:04:05.123Z',
            'networkCommunication' => ['remoteIpAddress' => '2001:db8::1'],
            'severityLevel' => 'SEVERITY_LEVEL_MEDIUM', 'typeName' => 'Trojan',
        ];
        $proposal = EsetProtectParser::detection($item);

        self::assertNotNull($proposal);
        self::assertSame('123e4567-e89b-12d3-a456-426614174000', $proposal['alert_id']);
        self::assertSame('d1', $proposal['agent_id']);
        self::assertSame('medium', $proposal['severity']);
        self::assertSame('antivirus', $proposal['classification']);
        self::assertSame('Win32/Kingsoft.B : eicar.com', $proposal['title']);
        self::assertSame('C:\\Temp\\a.exe', $proposal['file_name']);
        self::assertSame('2001:db8::1', $proposal['ip']);
        self::assertSame('', $proposal['technique']);
        self::assertSame('', $proposal['console_url']);

        // Catégorie dépréciée absente : le type sert de classement.
        self::assertSame('Trojan', EsetProtectParser::detection(['category' => ''] + $item)['classification'] ?? '');
        self::assertNull(EsetProtectParser::detection(['severityLevel' => 'SEVERITY_LEVEL_INFORMATIONAL'] + $item));
        self::assertNull(EsetProtectParser::detection(['severityLevel' => 'SEVERITY_LEVEL_DIAGNOSTIC'] + $item));
        self::assertNull(EsetProtectParser::detection(['category' => 'DETECTION_CATEGORY_VULNERABILITY'] + $item));
        self::assertNull(EsetProtectParser::detection(['uuid' => ''] + $item));
        self::assertSame(
            '',
            EsetProtectParser::detection(['severityLevel' => 'SEVERITY_LEVEL_UNSPECIFIED'] + $item)['severity'] ?? 'x'
        );
    }

    public function testStartTimeIsWrittenInUtc(): void
    {
        self::assertSame('2024-10-30T10:00:00Z', EsetProtectParser::apiDate('2024-10-30T12:00+02:00'));
        self::assertSame('2026-01-02T03:04:05Z', EsetProtectParser::apiDate('2026-01-02T03:04:05.123Z'));
    }
}
