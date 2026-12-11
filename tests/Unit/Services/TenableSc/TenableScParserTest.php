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

namespace GlpiPlugin\Grcmanager\Tests\Services\TenableSc;

use GlpiPlugin\Grcmanager\Services\Scanner\ScannerReports;
use GlpiPlugin\Grcmanager\Services\TenableSc\TenableScParser;
use GlpiPlugin\Grcmanager\Tests\Mock\MockTenableSc;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1480 : lecture des réponses de Tenable Security Center, d'après les exemples de la
 * documentation officielle (fixtures fictives de même forme).
 */
final class TenableScParserTest extends TestCase
{
    /** @return list<array<string, mixed>> */
    private static function vulnerabilities(): array
    {
        return json_decode(MockTenableSc::fixture('vulnerabilities.json'), true);
    }

    public function testEnvelopeAndSystemVersion(): void
    {
        $envelope = TenableScParser::envelope(MockTenableSc::fixture('system.json'));
        self::assertNotNull($envelope);
        self::assertSame(0, $envelope['error_code']);
        self::assertSame('6.4.0', TenableScParser::version($envelope['response']));
        self::assertNull(TenableScParser::envelope('<html>'));
        self::assertNull(TenableScParser::envelope('{"type":"regular"}'));
        self::assertSame('', TenableScParser::version(['version' => '<script>']));
    }

    public function testUserRepositoriesAndHosts(): void
    {
        $envelope = TenableScParser::envelope(MockTenableSc::fixture('current-user.json'));
        $user = TenableScParser::user($envelope['response']);
        self::assertSame(['username' => 'glpi-lecture', 'role' => 'Lecture seule'], $user);

        $repositories = TenableScParser::repositories(
            TenableScParser::envelope(MockTenableSc::fixture('repositories.json'))['response']
        );
        self::assertCount(2, $repositories);
        self::assertSame(1, $repositories[0]['id']);
        self::assertSame(4, $repositories[0]['vulns']);
        self::assertNotSame('', $repositories[0]['last_update']);

        $hosts = TenableScParser::hosts(TenableScParser::envelope(MockTenableSc::fixture('hosts.json'))['response']);
        self::assertCount(3, $hosts);
        self::assertSame('192.0.2.10', $hosts[0]['ip']);
        self::assertSame('68262460-941b-4762-906e-47298f79911e', $hosts[0]['uuid']);
        self::assertSame('', $hosts[2]['netbios']);
        self::assertNull(TenableScParser::hosts(['results' => []]));
    }

    public function testFindingKeepsTheToolLevelAndPrefersCvss3(): void
    {
        $finding = TenableScParser::finding(self::vulnerabilities()[0]);

        self::assertNotNull($finding);
        self::assertSame('192.0.2.10', $finding['host']);
        self::assertSame('srv-web-tsc.example.test', $finding['hostname']);
        self::assertSame('8080/tcp', $finding['port']);
        self::assertSame('119500', $finding['test_id']);
        self::assertSame(9.8, $finding['severity']);
        self::assertSame(ScannerReports::SCORE_CVSS3, $finding['score_source']);
        self::assertSame(['CVE-2018-1000861'], $finding['cves']);
        self::assertSame('CGI abuses', $finding['family']);
        self::assertNotSame('', $finding['first_seen']);
    }

    public function testNetbiosNameSeveralCvesAndScoreFallbacks(): void
    {
        $rows = self::vulnerabilities();
        $high = TenableScParser::finding($rows[3]);
        self::assertSame('poste-compta-tsc', $high['hostname']);
        self::assertSame(['CVE-2023-0001', 'CVE-2023-0002'], $high['cves']);
        // Pas de CVSS v3 : le CVSS v2 de 7.5 est du niveau élevé donné par l'outil.
        self::assertSame(7.5, $high['severity']);
        self::assertSame(ScannerReports::SCORE_CVSS2, $high['score_source']);

        $low = TenableScParser::finding($rows[4]);
        self::assertSame('', $low['port']);
        self::assertSame(ScannerReports::LEVEL_FLOOR[ScannerReports::SEVERITY_LOW], $low['severity']);
        self::assertSame(ScannerReports::SCORE_TOOL, $low['score_source']);
    }

    public function testInformationAndWebApplicationResultsAreNotHostFindings(): void
    {
        $rows = self::vulnerabilities();
        self::assertNull(TenableScParser::finding($rows[5]));
        self::assertNull(TenableScParser::finding($rows[6]));
        self::assertNull(TenableScParser::finding([
            'pluginID' => '1', 'severity' => ['id' => '9'], 'ip' => '192.0.2.1',
        ]));
    }

    public function testTimestamps(): void
    {
        self::assertSame('', TenableScParser::timestamp('-1'));
        self::assertSame('', TenableScParser::timestamp('1770798'));
        self::assertSame('', TenableScParser::timestamp('abc'));
        self::assertMatchesRegularExpression(
            '/^2025-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
            TenableScParser::timestamp('1765300000')
        );
    }

    public function testAnalysisPage(): void
    {
        $page = TenableScParser::analysisPage(['totalRecords' => '12', 'results' => [['pluginID' => '1'], 'x']]);
        self::assertSame(12, $page['total']);
        self::assertCount(1, $page['results']);
        self::assertNull(TenableScParser::analysisPage(['results' => 'x']));
    }
}
