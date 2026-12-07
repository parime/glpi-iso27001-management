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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Computer;
use GlpiPlugin\Grcmanager\EndpointVulnerability;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\ScannerImportTables as Tables;
use GlpiPlugin\Grcmanager\ScannerImport;
use GlpiPlugin\Grcmanager\Services\Cve\RemediationRules;
use GlpiPlugin\Grcmanager\Services\Scanner\ScannerTracking;

/**
 * Issue #841 : import des rapports Nessus, Qualys et InsightVM dans la page des scanners de #543 :
 * rattachement aux ordinateurs par nom, rapport rejoué sans doublon, suivi d'un import à l'autre
 * (apparus, persistants, corrigés), échéance de la politique de délais, doublons entre scanners et
 * avec les CVE déjà connues du parc, profil en lecture seule sans écriture. Rapports fictifs
 * (192.0.2.0/24, example.test). Assertions sur des nombres et des codes, jamais sur des textes.
 */
final class ScannerImportCommercialTest extends GrcmanagerIntegrationTestCase
{
    private int $computerId = 0;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        global $DB;
        $DB->delete(Tables::FINDINGS, ['id' => ['>', 0]]);
        $DB->delete(Tables::IMPORTS, ['id' => ['>', 0]]);
        $DB->delete(EndpointVulnerability::TABLE, ['id' => ['>', 0]]);
        $this->computerId = (int) (new Computer())->add([
            'name'        => 'grc841-srv-a',
            'entities_id' => 0,
        ]);
        \Config::setConfigurationValues('plugin:grcmanager', ['park_sla_enabled' => 0]);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    private function file(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'grc841');
        file_put_contents($path, $content);
        $this->files[] = $path;

        return $path;
    }

    /**
     * Rapport .nessus d'un hôte, constats donnés par (pluginID, severity, CVE).
     *
     * @param list<array{0: string, 1: int, 2: string}> $items
     */
    private static function nessus(string $start, array $items): string
    {
        $xml = '<?xml version="1.0" ?><NessusClientData_v2><Report name="Test 841">'
            . '<ReportHost name="192.0.2.201"><HostProperties>'
            . '<tag name="HOST_START">' . $start . '</tag><tag name="host-ip">192.0.2.201</tag>'
            . '<tag name="host-fqdn">grc841-srv-a.example.test</tag></HostProperties>';
        foreach ($items as [$plugin, $severity, $cve]) {
            $xml .= '<ReportItem port="443" svc_name="www" protocol="tcp" severity="' . $severity . '" pluginID="'
                . $plugin . '" pluginName="Plugin ' . $plugin . '" pluginFamily="General">'
                . ($cve !== '' ? '<cve>' . $cve . '</cve>' : '') . '<solution>Update.</solution></ReportItem>';
        }

        return $xml . '</ReportHost></Report></NessusClientData_v2>';
    }

    public function testNessusReportIsMatchedAndReplayedWithoutDuplicates(): void
    {
        $path = $this->file(self::nessus('Mon Mar 02 10:00:00 2026', [
            ['1001', 3, 'CVE-2011-3389'], ['1002', 0, ''],
        ]));

        $first = ScannerImport::importFile($path, 'scan.nessus');
        $this->assertSame('', $first['error']);
        $this->assertSame('nessus', $first['scanner']);
        $this->assertSame(1, $first['findings']);
        $this->assertSame(1, $first['new']);
        $this->assertSame(0, $first['unmatched']);
        $rows = ScannerImport::findings(['scanner' => 'nessus']);
        $this->assertCount(1, $rows);
        $this->assertSame($this->computerId, $rows[0]['computers_id']);
        $this->assertSame('high', $rows[0]['level']);
        $this->assertSame('tool', (string) $rows[0]['score_source']);

        $again = ScannerImport::importFile($path, 'scan.nessus');
        $this->assertTrue($again['replayed']);
        $this->assertSame($first['id'], $again['id']);
        $this->assertSame(1, $again['new']);
        $this->assertSame(1, countElementsInTable(Tables::FINDINGS));
        $this->assertSame(1, countElementsInTable(Tables::IMPORTS));
    }

    public function testFollowUpFromOneImportToTheNext(): void
    {
        ScannerImport::importFile($this->file(self::nessus('Mon Mar 02 10:00:00 2026', [
            ['2001', 4, 'CVE-2017-0144'], ['2002', 2, ''],
        ])), 'a.nessus');
        $second = ScannerImport::importFile($this->file(self::nessus('Mon Mar 09 10:00:00 2026', [
            ['2001', 4, 'CVE-2017-0144'], ['2003', 1, ''],
        ])), 'b.nessus');

        $this->assertSame(1, $second['new']);
        $this->assertSame(1, $second['persistent']);
        $this->assertSame(1, $second['resolved']);
        $import = ScannerImport::imports(['id' => $second['id']])[0];
        $this->assertSame(1, (int) $import['new_count']);
        $this->assertSame(1, (int) $import['persistent_count']);
        $this->assertSame(1, (int) $import['resolved_count']);

        $rows = ScannerImport::annotate(ScannerImport::findings(['scanner' => 'nessus']), '2026-03-10');
        $status = array_column(array_map(
            static fn (array $row): array => ['test' => $row['test_id'], 'status' => $row['tracking']['status']],
            $rows
        ), 'status', 'test');
        $this->assertSame(ScannerTracking::STATUS_PERSISTENT, $status['2001']);
        $this->assertSame(ScannerTracking::STATUS_NEW, $status['2003']);
        $this->assertSame(ScannerTracking::STATUS_FIXED, $status['2002']);
        // Politique de délais désactivée : pas d'échéance.
        $this->assertNull($rows[0]['remediation']);
    }

    public function testRemediationDeadlineFollowsThePolicy(): void
    {
        \Config::setConfigurationValues('plugin:grcmanager', ['park_sla_enabled' => 1, 'park_sla_days_critical' => 15]);
        ScannerImport::importFile($this->file(self::nessus('Mon Mar 02 10:00:00 2026', [
            ['3001', 4, ''],
        ])), 'c.nessus');

        $row = ScannerImport::annotate(ScannerImport::findings(['scanner' => 'nessus']), '2026-03-30')[0];
        $this->assertSame(RemediationRules::STATUS_OVERDUE, $row['remediation']['status']);
        $this->assertSame('2026-03-17', $row['remediation']['due']);
    }

    public function testSameCveFromAnotherScannerOrTheFleetIsCountedOnce(): void
    {
        global $DB;

        ScannerImport::importFile($this->file(self::nessus('Mon Mar 02 10:00:00 2026', [
            ['4001', 2, 'CVE-2011-3389'], ['4002', 4, 'CVE-2017-0144'], ['4003', 2, ''],
        ])), 'd.nessus');
        $csv = "Asset IP Address,Asset Names,Vulnerability ID,Vulnerability CVE IDs,Vulnerability CVSSv3 Score,"
            . "Vulnerability Test Date,Vulnerability Test Result Code\r\n"
            . "192.0.2.201,grc841-srv-a.example.test,tls-1_0,CVE-2011-3389,4.3,03/03/2026,vv\r\n";
        $import = ScannerImport::importFile($this->file($csv), 'e.csv');
        $this->assertSame('insightvm', $import['scanner']);
        // La CVE-2017-0144 est déjà suivie par l'EDR sur cet ordinateur.
        $DB->insert(EndpointVulnerability::TABLE, [
            'entities_id' => 0, 'computers_id' => $this->computerId, 'cve_id' => 'CVE-2017-0144',
            'sources' => 'sentinelone', 'level' => 'critical', 'date_first_seen' => '2026-03-01',
            'date_start' => '2026-03-01', 'date_last_seen' => '2026-03-01', 'date_level' => '2026-03-01',
        ]);

        $computer = new Computer();
        $this->assertTrue($computer->getFromDB($this->computerId));
        $this->assertCount(4, ScannerImport::getForItem($computer));
        $unique = ScannerImport::uniqueForItem($computer);
        $this->assertCount(2, $unique['findings']);
        $this->assertSame(1, $unique['known']);
        $this->assertSame(1, $unique['duplicates']);

        $rows = ScannerImport::annotate(ScannerImport::findings(['computers_id' => $this->computerId]));
        $byTest = array_column($rows, null, 'test_id');
        $this->assertSame(['CVE-2017-0144'], $byTest['4002']['park_cves']);
        $this->assertSame([], $byTest['4003']['park_cves']);
        $this->assertNotSame([], $byTest['4001']['other_scanners']);
        $this->assertSame([], $byTest['tls-1_0']['other_scanners']);
    }

    public function testQualysExampleWithItsExternalDtdIsImported(): void
    {
        $result = ScannerImport::importFile(
            dirname(__DIR__, 2) . '/resources/qualys-example.xml',
            'qualys-example.xml'
        );

        $this->assertSame('', $result['error']);
        $this->assertSame('qualys', $result['scanner']);
        $this->assertSame(3, $result['findings']);
        $this->assertSame(2, $result['hosts']);
    }

    public function testReadOnlyProfileWritesNothing(): void
    {
        $right = $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] ?? 0;
        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = READ;
        try {
            $path = $this->file(self::nessus('Mon Mar 02 10:00:00 2026', [['5001', 3, '']]));

            $this->assertSame('rights', ScannerImport::importFile($path, 'f.nessus')['error']);
            $this->assertFalse(ScannerImport::linkHost('192.0.2.201', $this->computerId));
            $this->assertSame(0, countElementsInTable(Tables::FINDINGS));
            $this->assertSame(0, countElementsInTable(Tables::IMPORTS));
            // La lecture reste possible.
            $this->assertTrue(ScannerImport::canView());
        } finally {
            $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = $right;
        }
    }
}
