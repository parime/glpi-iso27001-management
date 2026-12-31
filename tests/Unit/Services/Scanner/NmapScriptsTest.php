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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Scanner;

use GlpiPlugin\Grcmanager\Services\Scanner\NmapReport;
use GlpiPlugin\Grcmanager\Services\Scanner\PentestReports;
use GlpiPlugin\Grcmanager\Services\Scanner\ScannerReports as R;
use PHPUnit\Framework\TestCase;

/**
 * Issue #2017 : vulnérabilités des scripts NSE de Nmap, d'après un fichier fictif écrit selon la documentation
 * de Nmap (adresses en tête du fichier).
 */
final class NmapScriptsTest extends TestCase
{
    private static function fixture(): string
    {
        return dirname(__DIR__, 3) . '/fixtures/nmap/nse-example.xml';
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function findings(): array
    {
        return array_column(R::parseFile(self::fixture())['findings'], null, 'test_id');
    }

    public function testVulnsLibrary(): void
    {
        $findings = self::findings();
        // Deux ports ouverts, deux CVE de vulners, quatre vulnérabilités de scripts « vuln ».
        $this->assertCount(7, $findings, 'Les deux ports ouverts ont le même identifiant de test.');

        $poodle = $findings['nse:ssl-poodle:CVE-2014-3566'];
        $this->assertSame('SSL POODLE information leak', $poodle['name']);
        $this->assertSame('443/tcp', $poodle['port']);
        $this->assertSame('ssl-poodle', $poodle['family']);
        $this->assertSame(['CVE-2014-3566'], $poodle['cves']);
        $this->assertSame(PentestReports::CONFIDENCE_CONFIRMED, $poodle['confidence']);
        $this->assertSame(R::SCORE_UNKNOWN, $poodle['score_source'], 'Aucune gravité donnée : rien n\'est inventé.');

        // Gravité du texte, sans score : script d'hôte, donc sans port.
        $smb = $findings['nse:smb-vuln-ms17-010:CVE-2017-0143'];
        $this->assertSame('', $smb['port']);
        $this->assertSame(R::SCORE_TOOL, $smb['score_source']);
        $this->assertSame('high', R::severityLevel($smb['severity']));

        // La gravité de la deuxième vulnérabilité n'est pas donnée à la première.
        $first = $findings['nse:http-vuln-fictive:1'];
        $this->assertSame(R::SCORE_UNKNOWN, $first['score_source']);
        $this->assertSame(PentestReports::CONFIDENCE_MEDIUM, $first['confidence']);
        $second = $findings['nse:http-vuln-fictive:2'];
        $this->assertSame([7.8, R::SCORE_CVSS3], [$second['severity'], $second['score_source']]);
        $this->assertArrayNotHasKey('nse:http-vuln-fictive:3', $findings);
    }

    public function testVulners(): void
    {
        $findings = self::findings();
        $cve = $findings['nse:vulners:CVE-2012-1667'];
        $this->assertSame([8.5, '', '53/tcp'], [$cve['severity'], $cve['score_source'], $cve['port']]);
        $this->assertSame('CVE-2012-1667 (cpe:/a:isc:bind:9.8.2rc1)', $cve['name']);
        $this->assertSame('', $cve['confidence']);
        $this->assertArrayHasKey('nse:vulners:CVE-2015-4620', $findings);
    }

    public function testClearedFindings(): void
    {
        $parsed = R::parseFile(self::fixture());
        $this->assertSame(2, $parsed['skipped'], 'Code d\'exploitation et état NOT VULNERABLE.');
        $this->assertSame([
            ['host' => '192.0.2.60', 'port' => '53/tcp', 'test_id' => 'nse:vulners:'],
            ['host' => '192.0.2.60', 'port' => '443/tcp', 'test_id' => 'nse:http-vuln-fictive:3'],
        ], $parsed['cleared']);

        // Score minimal demandé : une CVE absente n'est pas forcément corrigée.
        $xml = str_replace(
            '--script vuln',
            '--script vulners --script-args vulners.mincvss=7',
            (string) file_get_contents(self::fixture())
        );
        $this->assertSame(
            ['nse:http-vuln-fictive:3'],
            array_column(NmapReport::parseString($xml)['cleared'], 'test_id')
        );
    }

    public function testMalformedScriptsAreIgnored(): void
    {
        $parsed = NmapReport::parseString(
            '<nmaprun start="1772446500"><host><status state="up"/><address addr="192.0.2.61"/><ports>'
                . '<port protocol="udp" portid="161"><state state="open|filtered"/>'
                . '<script id="" output=""><table key="x"><elem key="title">T</elem>'
                . '<elem key="state">VULNERABLE</elem></table></script>'
                . '<script id="other" output=""><table key="x"><elem key="title">T</elem></table></script>'
                . '<script id="odd" output=""><table><elem key="title">No key</elem>'
                . '<elem key="state">VULNERABLE (DoS)</elem></table></script>'
                . '<script id="late" output=""><table key="k"><elem key="title">T</elem>'
                . '<elem key="state">UNKNOWN (unable to test)</elem></table></script>'
                . '</port></ports></host></nmaprun>'
        );
        $this->assertSame(['nse:odd:No key'], array_column($parsed['findings'], 'test_id'));
        $this->assertSame('161/udp', $parsed['findings'][0]['port']);
        $this->assertArrayNotHasKey('cleared', $parsed);
    }
}
