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

use GlpiPlugin\Grcmanager\Services\Scanner\InsightVmReport;
use GlpiPlugin\Grcmanager\Services\Scanner\ScannerReports as R;
use PHPUnit\Framework\TestCase;

/**
 * Issue #841 : lecture stricte de l'export CSV de Rapid7 InsightVM d'après les attributs documentés
 * par Rapid7 : exemple livré, codes de résultat, colonnes indispensables, lignes mal formées.
 */
final class InsightVmReportTest extends TestCase
{
    private const HEADER = 'Asset IP Address,Asset Names,Vulnerability ID,Vulnerability Test Result Code,'
        . 'Vulnerability Test Date,Vulnerability Solution';

    private static function example(): string
    {
        return dirname(__DIR__, 4) . '/resources/insightvm-example.csv';
    }

    public function testExampleIsRecognisedAndRead(): void
    {
        $parsed = R::parseFile(self::example());

        $this->assertSame('', $parsed['error']);
        $this->assertSame('insightvm', $parsed['scanner']);
        $this->assertSame('scan-4711', $parsed['report']['uuid']);
        $this->assertSame('2026-03-04 00:00:00', $parsed['report']['scan_start']);
        // Trois tests positifs (vv, ve, vp) ; le test négatif (nv) est écarté mais son hôte est analysé.
        $this->assertCount(3, $parsed['findings']);
        $this->assertSame(1, $parsed['skipped']);
        $this->assertSame(
            ['192.0.2.20' => 'pc-compta-02.example.test', '192.0.2.50' => 'srv-app01.example.test'],
            $parsed['hosts']
        );
    }

    public function testFindingFields(): void
    {
        $findings = R::parseFile(self::example())['findings'];

        $this->assertSame('tls-server-supports-tls-1_0', $findings[0]['test_id']);
        $this->assertSame('443/tcp', $findings[0]['port']);
        $this->assertSame(['CVE-2011-3389', 'CVE-2015-0204'], $findings[0]['cves']);
        $this->assertSame(6.5, $findings[0]['severity']);
        $this->assertSame(R::SCORE_CVSS3, $findings[0]['score_source']);
        $this->assertSame(R::SEVERITY_HIGH, R::severityLevel($findings[1]['severity']));
        // CVSS nul et sans v3 : gravité inconnue, traitée comme moyenne.
        $this->assertSame(R::SCORE_UNKNOWN, $findings[2]['score_source']);
    }

    public function testRequiredColumns(): void
    {
        $this->assertFalse(InsightVmReport::accepts("Asset IP Address,Vulnerability ID\n"));
        $this->assertTrue(InsightVmReport::accepts("\xEF\xBB\xBF" . self::HEADER . "\r\n"));
        $this->assertSame(
            R::ERROR_INVALID,
            InsightVmReport::parseString("Host,Vuln\n192.0.2.1,x\n")['error']
        );
    }

    public function testStrictRows(): void
    {
        // Colonne en trop : tout le fichier est refusé.
        $csv = self::HEADER . "\n192.0.2.1,a.example.test,v1,vv,03/04/2026,fix,extra\n";
        $this->assertSame(R::ERROR_INVALID, InsightVmReport::parseString($csv)['error']);
        // Octet nul.
        $csv = self::HEADER . "\n192.0.2.1,a.example.test,v1\0,vv,03/04/2026,fix\n";
        $this->assertSame(R::ERROR_INVALID, InsightVmReport::parseString($csv)['error']);
        // Date hors du format documenté mm/dd/YYYY : ignorée.
        $csv = self::HEADER . "\n192.0.2.1,a.example.test,v1,vv,2026-03-04,fix\n";
        $this->assertSame('', InsightVmReport::parseString($csv)['report']['scan_start']);
    }

    public function testFormulaIsKeptAsPlainText(): void
    {
        $csv = self::HEADER . "\n192.0.2.1,a.example.test,v1,VE,03/04/2026,"
            . "\"=HYPERLINK(\"\"https://example.test\"\")\"\n";
        $finding = InsightVmReport::parseString($csv)['findings'][0];

        // Gardé comme texte, jamais évalué ; affiché échappé par Twig, jamais réexporté en CSV.
        $this->assertSame('=HYPERLINK("https://example.test")', $finding['solution']);
        $this->assertSame('v1', $finding['name']);
        $this->assertSame('', $finding['port']);
    }
}
