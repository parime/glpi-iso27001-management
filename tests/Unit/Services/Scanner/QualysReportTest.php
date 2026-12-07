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

use GlpiPlugin\Grcmanager\Services\Scanner\QualysReport;
use GlpiPlugin\Grcmanager\Services\Scanner\ScannerReports as R;
use PHPUnit\Framework\TestCase;

/**
 * Issue #841 : lecture du rapport de scan XML de Qualys (ASSET_DATA_REPORT) d'après la DTD publiée
 * par Qualys : exemple livré, glossaire relié en fin de lecture, détections écartées, DTD externe
 * admise sans être chargée, sous-ensemble interne et entités refusés.
 */
final class QualysReportTest extends TestCase
{
    private static function example(): string
    {
        return dirname(__DIR__, 4) . '/resources/qualys-example.xml';
    }

    public function testExampleIsRecognisedAndRead(): void
    {
        $parsed = R::parseFile(self::example());

        $this->assertSame('', $parsed['error']);
        $this->assertSame('qualys', $parsed['scanner']);
        $this->assertSame('Technical Report', $parsed['report']['task']);
        // Date de l'analyse : dernière détection la plus récente.
        $this->assertStringStartsWith('2026-03-02', $parsed['report']['scan_start']);
        // Trois détections gardées ; « Ig » et « Fixed » écartées.
        $this->assertCount(3, $parsed['findings']);
        $this->assertSame(2, $parsed['skipped']);
        $this->assertSame(
            ['192.0.2.20' => 'pc-compta-02.example.test', '192.0.2.40' => 'srv-file01.example.test'],
            $parsed['hosts']
        );
    }

    public function testFindingFieldsFromGlossary(): void
    {
        $findings = R::parseFile(self::example())['findings'];

        $this->assertSame('38628', $findings[0]['test_id']);
        $this->assertSame('443/tcp', $findings[0]['port']);
        $this->assertSame('SSL/TLS Server supports TLSv1.0', $findings[0]['name']);
        $this->assertSame('General remote services', $findings[0]['family']);
        $this->assertSame(['CVE-2011-3389'], $findings[0]['cves']);
        $this->assertSame(6.5, $findings[0]['severity']);
        // Balisage du texte de Qualys retiré.
        $this->assertStringNotContainsString('<b>', $findings[0]['solution']);
        $this->assertStringContainsString('TLSv1.2', $findings[0]['solution']);
        // Sans score CVSS : convention du plugin (moyenne).
        $this->assertSame(R::SCORE_UNKNOWN, $findings[1]['score_source']);
        $this->assertSame(R::SEVERITY_MEDIUM, R::severityLevel($findings[1]['severity']));
        // CVSS v3 du glossaire préféré au v2.
        $this->assertSame(9.8, $findings[2]['severity']);
        $this->assertSame(R::SCORE_CVSS3, $findings[2]['score_source']);
    }

    public function testMissingGlossaryKeepsTheQid(): void
    {
        $xml = '<ASSET_DATA_REPORT><HEADER><GENERATION_DATETIME>2026-04-01T10:00:00Z</GENERATION_DATETIME>'
            . '<TEMPLATE>T</TEMPLATE></HEADER><HOST_LIST><HOST><IP>192.0.2.7</IP><VULN_INFO_LIST><VULN_INFO>'
            . '<QID id="qid_1">1</QID><TYPE>Vuln</TYPE><CVSS_FINAL>7.5</CVSS_FINAL></VULN_INFO>'
            . '</VULN_INFO_LIST></HOST></HOST_LIST></ASSET_DATA_REPORT>';
        $parsed = QualysReport::parseString($xml);

        $this->assertSame('QID 1', $parsed['findings'][0]['name']);
        $this->assertSame(7.5, $parsed['findings'][0]['severity']);
        $this->assertSame(R::SCORE_CVSS2, $parsed['findings'][0]['score_source']);
        // Sans date de détection : date de génération du rapport.
        $this->assertStringStartsWith('2026-04-01', $parsed['report']['scan_start']);
    }

    public function testExternalDtdIsAllowedButInternalSubsetRefused(): void
    {
        $this->assertFalse(R::refusedDoctype(
            '<?xml version="1.0"?><!DOCTYPE ASSET_DATA_REPORT SYSTEM "https://qualysapi.qualys.com/asset_data_report.dtd">'
        ));
        foreach (
            [
                '<!DOCTYPE ASSET_DATA_REPORT SYSTEM "file:///etc/passwd">',
                '<!DOCTYPE ASSET_DATA_REPORT SYSTEM "https://qualysapi.qualys.com/asset_data_report.dtd" [<!ENTITY x "y">]>',
                '<!DOCTYPE ASSET_DATA_REPORT SYSTEM "https://qualysapi.qualys.com/asset_data_report.dtd">'
                    . '<!DOCTYPE x SYSTEM "https://example.test/x.dtd">',
                '<!DOCTYPE SCAN SYSTEM "https://qualysapi.qualys.com/scan-1.dtd">',
            ] as $head
        ) {
            $this->assertTrue(R::refusedDoctype($head), $head);
        }
        $xml = '<?xml version="1.0"?><!DOCTYPE ASSET_DATA_REPORT [<!ENTITY x SYSTEM "file:///etc/passwd">]>'
            . '<ASSET_DATA_REPORT><HEADER><TEMPLATE>&x;</TEMPLATE></HEADER></ASSET_DATA_REPORT>';
        $this->assertSame(R::ERROR_DOCTYPE, QualysReport::parseString($xml)['error']);
    }

    public function testErrorReportAndOtherRootsAreRejected(): void
    {
        $this->assertSame(
            R::ERROR_INVALID,
            QualysReport::parseString('<ASSET_DATA_REPORT><ERROR number="1">x</ERROR></ASSET_DATA_REPORT>')['error']
        );
        $this->assertSame(R::ERROR_INVALID, QualysReport::parseString('<SCAN/>')['error']);
    }
}
