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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Scanner;

use GlpiPlugin\Grcmanager\Services\Scanner\NessusReport;
use GlpiPlugin\Grcmanager\Services\Scanner\ScannerReports as R;
use PHPUnit\Framework\TestCase;

/**
 * Issue #841 : lecture d'un fichier .nessus (v2) d'après la documentation de Tenable : exemple
 * livré, niveaux de gravité, informations et contrôles de conformité écartés, fichiers piégés.
 */
final class NessusReportTest extends TestCase
{
    private static function example(): string
    {
        return dirname(__DIR__, 4) . '/resources/nessus-example.nessus';
    }

    public function testExampleIsRecognisedAndRead(): void
    {
        $parsed = R::parseFile(self::example());

        $this->assertSame('', $parsed['error']);
        $this->assertSame('nessus', $parsed['scanner']);
        $this->assertSame('Serveurs example.test', $parsed['report']['task']);
        $this->assertSame('', $parsed['report']['uuid']);
        $this->assertStringStartsWith('2026-03-02', $parsed['report']['scan_start']);
        // Trois constats ; l'information (severity 0) et le contrôle de conformité sont écartés.
        $this->assertCount(3, $parsed['findings']);
        $this->assertSame(2, $parsed['skipped']);
        // Adresse du tag host-ip, nom du tag host-fqdn, sinon netbios-name.
        $this->assertSame(
            ['192.0.2.20' => 'pc-compta-02', '192.0.2.30' => 'srv-db01.example.test'],
            $parsed['hosts']
        );
    }

    public function testFindingFields(): void
    {
        $finding = R::parseFile(self::example())['findings'][0];

        $this->assertSame('192.0.2.20', $finding['host']);
        $this->assertSame('443/tcp', $finding['port']);
        $this->assertSame('104743', $finding['test_id']);
        $this->assertSame('TLS Version 1.0 Protocol Detection', $finding['name']);
        $this->assertSame('Service detection', $finding['family']);
        $this->assertSame(6.5, $finding['severity']);
        $this->assertSame(R::SCORE_CVSS3, $finding['score_source']);
        $this->assertSame(['CVE-2011-3389'], $finding['cves']);
        $this->assertStringContainsString('TLS 1.2', $finding['solution']);
    }

    public function testToolLevelPrevails(): void
    {
        $findings = R::parseFile(self::example())['findings'];

        // severity 4 (critique) : le CVSS v3 8.1 (élevé) n'est pas de ce niveau, le CVSS v2 10.0 l'est.
        $this->assertSame(10.0, $findings[1]['severity']);
        $this->assertSame(R::SCORE_CVSS2, $findings[1]['score_source']);
        $this->assertSame(['CVE-2017-0143', 'CVE-2017-0144'], $findings[1]['cves']);
        $this->assertSame(R::SEVERITY_LOW, R::severityLevel($findings[2]['severity']));
    }

    public function testLevelWithoutConsistentScore(): void
    {
        $xml = '<NessusClientData_v2><Report name="r"><ReportHost name="host1.example.test"><HostProperties/>'
            . '<ReportItem port="80" protocol="tcp" severity="3" pluginID="1" pluginName="P" pluginFamily="F">'
            . '<cvss_base_score>2.0</cvss_base_score></ReportItem>'
            . '<ReportItem port="80" protocol="tcp" severity="7" pluginID="2" pluginName="Q" pluginFamily="F"/>'
            . '</ReportHost></Report></NessusClientData_v2>';
        $parsed = NessusReport::parseString($xml);

        $this->assertSame(['host1.example.test' => 'host1.example.test'], $parsed['hosts']);
        $this->assertCount(1, $parsed['findings']);
        $this->assertSame(7.0, $parsed['findings'][0]['severity']);
        $this->assertSame(R::SCORE_TOOL, $parsed['findings'][0]['score_source']);
        // Gravité hors de 0 à 4 : écartée.
        $this->assertSame(1, $parsed['skipped']);
    }

    public function testDoctypeAndEntitiesAreRefused(): void
    {
        $xml = '<?xml version="1.0"?><!DOCTYPE NessusClientData_v2 [<!ENTITY x SYSTEM "file:///etc/passwd">]>'
            . '<NessusClientData_v2><Report name="&x;"/></NessusClientData_v2>';

        $this->assertSame(R::ERROR_DOCTYPE, NessusReport::parseString($xml)['error']);
        $path = tempnam(sys_get_temp_dir(), 'grc');
        file_put_contents($path, $xml);
        try {
            $this->assertSame(R::ERROR_DOCTYPE, R::parseFile($path)['error']);
        } finally {
            unlink($path);
        }
    }

    public function testOtherRootIsRejected(): void
    {
        $this->assertSame(R::ERROR_INVALID, NessusReport::parseString('<Report name="x"/>')['error']);
        $this->assertSame(R::ERROR_INVALID, NessusReport::parseString('not xml')['error']);
    }
}
