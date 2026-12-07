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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Compliance;

use GlpiPlugin\Grcmanager\Services\Compliance\ConfigScanParser;
use GlpiPlugin\Grcmanager\Services\Compliance\LynisParser as P;
use GlpiPlugin\Grcmanager\Services\Compliance\XccdfParser;
use PHPUnit\Framework\TestCase;

/**
 * Issue #933 : lecture des résultats de Lynis. Les deux fichiers de tests/fixtures/lynis/ viennent
 * d'une vraie analyse (`lynis audit system`, Lynis 3.1.8 du dépôt officiel CISOfy/lynis, dans un
 * conteneur Debian 12 jetable), rendus anonymes : nom example.test, adresses 192.0.2.x, identifiants
 * de machine remplacés par des zéros. Le journal lynis.log y est nommé lynis-log.txt (*.log ignoré par git).
 */
final class LynisParserTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../../fixtures/lynis/';

    public function testRealReportFile(): void
    {
        $result = P::parseFile(self::FIXTURES . 'lynis-report.dat');

        $this->assertSame(XccdfParser::ERROR_NONE, $result['error']);
        $this->assertFalse($result['truncated']);
        $this->assertCount(1, $result['reports']);
        $report = $result['reports'][0];
        $this->assertSame('db02', $report['hostname']);
        $this->assertSame('db02.example.test', $report['fqdn']);
        $this->assertSame(['192.0.2.10'], $report['addresses'], 'Loopback addresses are left out.');
        $this->assertSame('Lynis 3.1.8', $report['scanner']);
        $this->assertSame(P::BENCHMARK_ID, $report['benchmark_id']);
        $this->assertSame(P::PROFILE_ID, $report['profile_id']);
        $this->assertSame('2026-12-07 01:24:35', $report['start_time']);
        $this->assertSame('2026-12-07 01:24:57', $report['end_time']);
        $this->assertSame(60.0, $report['score'], 'Hardening index of Lynis.');
        $this->assertSame(100.0, $report['score_max']);
        // 232 tests exécutés, 29 avec au moins un constat (2 avertissements, 34 suggestions).
        $this->assertSame(203, $report['counts']['pass']);
        $this->assertSame(29, $report['counts']['fail']);
        $this->assertCount(36, $report['failed']);
        $this->assertSame(2, $report['high_failed']);
        $warnings = array_values(array_filter(
            $report['failed'],
            static fn (array $r): bool => $r['result'] === 'warning'
        ));
        $this->assertSame(['PKGS-7392', 'LOGG-2138'], array_column($warnings, 'rule_id'));
        $this->assertSame(['high', 'high'], array_column($warnings, 'severity'));
        $this->assertSame('Found one or more vulnerable packages.', $warnings[0]['title']);
        foreach ($report['failed'] as $rule) {
            if ($rule['result'] === 'suggestion') {
                $this->assertSame('low', $rule['severity']);
            }
        }
        $titles = array_column($report['failed'], 'title', 'rule_id');
        $this->assertSame(
            'Determine why /vmlinuz or /boot/vmlinuz is missing on this Debian/Ubuntu system.'
                . ' (/vmlinuz or /boot/vmlinuz)',
            $titles['KRNL-5788'],
            'Details are kept after the message.'
        );
    }

    public function testRealLogFileGivesTheSameCounts(): void
    {
        $result = P::parseFile(self::FIXTURES . 'lynis-log.txt');

        $this->assertSame(XccdfParser::ERROR_NONE, $result['error']);
        $report = $result['reports'][0];
        $this->assertSame('db02', $report['hostname']);
        $this->assertSame('', $report['fqdn']);
        $this->assertSame('Lynis 3.1.8', $report['scanner']);
        $this->assertSame('2026-12-07 01:24:35', $report['start_time']);
        $this->assertSame(60.0, $report['score']);
        $this->assertSame(203, $report['counts']['pass']);
        $this->assertSame(29, $report['counts']['fail']);
        $this->assertCount(36, $report['failed']);
        $this->assertSame(2, $report['high_failed']);
    }

    public function testDetectionAndDispatchByContent(): void
    {
        $this->assertSame(P::FORMAT_REPORT, P::detect("# Lynis Report\nreport_version_major=1\n"));
        $this->assertSame(P::FORMAT_REPORT, P::detect("\xEF\xBB\xBFreport_version_major=1\n"));
        $this->assertSame(P::FORMAT_LOG, P::detect("2026-01-01 10:00:00 Starting Lynis 3.1.8 with PID 1\n"));
        $this->assertSame('', P::detect("hostname=web\n"));
        $this->assertSame(ConfigScanParser::SOURCE_XCCDF, ConfigScanParser::detect("  <?xml version=\"1.0\"?>"));
        $this->assertSame(ConfigScanParser::SOURCE_LYNIS, ConfigScanParser::detect('# Lynis Report'));
        $this->assertSame('', ConfigScanParser::detect('id,name'));

        $parsed = ConfigScanParser::parseFile(self::FIXTURES . 'lynis-report.dat');
        $this->assertSame(ConfigScanParser::SOURCE_LYNIS, $parsed['reports'][0]['source']);
        $this->assertTrue(ConfigScanParser::acceptedName('Lynis-Report.DAT'));
        $this->assertTrue(ConfigScanParser::acceptedName('lynis.log'));
        $this->assertFalse(ConfigScanParser::acceptedName('report.html'));
    }

    public function testUnknownContentIsRefused(): void
    {
        $dir = sys_get_temp_dir();
        $path = (string) tempnam($dir, 'grc933');
        try {
            file_put_contents($path, "Name,Result\nweb,fail\n");
            $this->assertSame(ConfigScanParser::ERROR_FORMAT, ConfigScanParser::parseFile($path)['error']);
        } finally {
            @unlink($path);
        }
        $this->assertSame(XccdfParser::ERROR_INVALID, P::parseString("hostname=web\n")['error']);
        $this->assertSame(XccdfParser::ERROR_UNREADABLE, P::parseString('')['error']);
    }

    public function testInterruptedScanIsRefused(): void
    {
        $this->assertSame(XccdfParser::ERROR_INVALID, P::parseString(
            "# Lynis Report\nreport_version_major=1\nlynis_version=3.1.8\nhostname=web\n"
                . "warning[]=AUTH-9286|Weak password policy|-|-|\n"
        )['error']);
        $this->assertSame(XccdfParser::ERROR_INVALID, P::parseString(
            "2026-01-01 10:00:00 Starting Lynis 3.1.8 with PID 1\n2026-01-01 10:00:01 Hostname: web\n"
        )['error']);
    }

    public function testHostileValuesAreCleaned(): void
    {
        $result = P::parseString(
            "# Lynis Report\nreport_version_major=1\nlynis_version=3.1.8\n"
                . "report_datetime_start=1999-01-01 00:00:00\n"
                . "hostname=web\x01\x02" . str_repeat('x', 400) . "\n"
                . "domainname=example.test\n"
                . "network_ipv4_address[]=not-an-ip\nnetwork_ipv4_address[]=192.0.2.7\n"
                . "warning[]=../../etc/passwd|Path as test identifier|-|-|\n"
                . "warning[]=AUTH-9286|<script>alert(1)</script>|-|-|\n"
                . "warning[]=AUTH-9286|<script>alert(1)</script>|-|-|\n"
                . "suggestion[]=CUST-0001|" . str_repeat('y', 600) . "|-|-|\n"
                . "hardening_index=250\n"
                . "tests_executed=AUTH-9286|CUST-0001|BAD ID|FILE-6310|\n"
                . "finish=true\n"
        );

        $this->assertSame(XccdfParser::ERROR_NONE, $result['error']);
        $report = $result['reports'][0];
        $this->assertSame(255, mb_strlen($report['hostname']));
        $this->assertStringNotContainsString("\x01", $report['hostname']);
        $this->assertLessThanOrEqual(255, mb_strlen($report['fqdn']));
        $this->assertSame(['192.0.2.7'], $report['addresses']);
        $this->assertSame('', $report['start_time'], 'A date outside 2000-2100 is dropped.');
        $this->assertNull($report['score'], 'An index above 100 is not a score.');
        $this->assertSame(
            ['AUTH-9286', 'CUST-0001'],
            array_column($report['failed'], 'rule_id'),
            'No path as rule.'
        );
        $this->assertSame('<script>alert(1)</script>', $report['failed'][0]['title'], 'Escaped on display.');
        $this->assertSame(255, mb_strlen($report['failed'][1]['title']));
        $this->assertSame(1, $report['counts']['pass']);
        $this->assertSame(2, $report['counts']['fail']);
    }

    public function testFindingsAreCapped(): void
    {
        $lines = "# Lynis Report\nreport_version_major=1\nlynis_version=3.1.8\nhostname=web\n";
        for ($i = 0; $i < P::MAX_FINDINGS + 5; $i++) {
            $lines .= 'suggestion[]=CUST-0001|Suggestion ' . $i . "|-|-|\n";
        }
        $result = P::parseString($lines . "finish=true\n");

        $this->assertTrue($result['truncated']);
        $this->assertCount(P::MAX_FINDINGS, $result['reports'][0]['failed']);
        $this->assertTrue($result['reports'][0]['failed_truncated']);
    }
}
