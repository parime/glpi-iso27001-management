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

use Glpi\DBAL\QueryExpression;
use GlpiPlugin\Grcmanager\Install\ParkCveSourcesTables;
use GlpiPlugin\Grcmanager\ParkVulnerability;
use GlpiPlugin\Grcmanager\Services\Cve\CveRecordRules;
use GlpiPlugin\Grcmanager\Services\Cve\DistroFixRules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkCveSources;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;

/**
 * Issues #1338 et #1339 : CVE écartées par les correctifs Debian et ajoutées par les enregistrements
 * CVE du CNA, sans appel réseau (les enregistrements fictifs, au format OSV et CVE JSON 5, sont
 * posés comme les écrirait la synchronisation).
 */
final class ParkCveSourcesTest extends GrcmanagerIntegrationTestCase
{
    use ForcesEnglishLanguage;

    private string $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->package = 'phpunitdemossl' . random_int(1000, 9999);
        ParkCveSources::saveSettings(['distro' => true, 'cna' => true]);
    }

    private function dropdown(string $class, string $name): int
    {
        $item = new $class();

        return $item->getFromDBByCrit(['name' => $name]) ? (int) $item->getID() : (int) $item->add(['name' => $name]);
    }

    /**
     * Ordinateur fictif portant cette version du logiciel, sous ce système (aucun si $osVersion vide).
     */
    private function machine(string $softwareName, string $version, string $osName, string $osVersion): int
    {
        $software = new \Software();
        $softwareId = $software->getFromDBByCrit(['name' => $softwareName, 'entities_id' => 0])
            ? (int) $software->getID()
            : (int) $software->add(['name' => $softwareName, 'entities_id' => 0]);
        $softwareVersion = new \SoftwareVersion();
        $versionId = $softwareVersion->getFromDBByCrit(['name' => $version, 'softwares_id' => $softwareId])
            ? (int) $softwareVersion->getID()
            : (int) $softwareVersion->add(['name' => $version, 'softwares_id' => $softwareId, 'entities_id' => 0]);
        $computerId = (int) (new \Computer())->add(['name' => 'PC demo ' . random_int(1, 999999), 'entities_id' => 0]);
        (new \Item_SoftwareVersion())->add([
            'items_id'            => $computerId,
            'itemtype'            => \Computer::class,
            'softwareversions_id' => $versionId,
            'entities_id'         => 0,
        ]);
        if ($osName !== '') {
            (new \Item_OperatingSystem())->add([
                'itemtype'                   => \Computer::class,
                'items_id'                   => $computerId,
                'operatingsystems_id'        => $this->dropdown(\OperatingSystem::class, $osName),
                'operatingsystemversions_id' => $this->dropdown(\OperatingSystemVersion::class, $osVersion),
                'entities_id'                => 0,
            ]);
        }

        return $computerId;
    }

    /**
     * @return list<string>
     */
    private function parkCves(int $productId, string $version): array
    {
        global $DB;

        $ids = [];
        foreach (
            $DB->request([
                'FROM'  => ParkVulnerabilitySync::PARK_CVES_TABLE,
                'WHERE' => ['plugin_grcmanager_canonicalproducts_id' => $productId, 'version' => $version],
                'ORDER' => 'cve_id',
            ]) as $row
        ) {
            $ids[] = $row['cve_id'] . ':' . $row['origin'];
        }

        return $ids;
    }

    public function testDebianFixSetsTheCveAsideOnlyWhenEveryMachineIsFixed(): void
    {
        $version = '3.0.15-1~deb12u1';
        $this->machine($this->package, $version, 'Debian GNU/Linux', '12');
        $this->machine($this->package, $version, 'Debian GNU/Linux', '12');
        $id = (int) ParkVulnerability::confirm($this->package, 'cpe:2.3:a:phpunitdemo:' . $this->package);
        $this->assertGreaterThan(0, $id);

        // Enregistrement OSV fictif (https://ossf.github.io/osv-schema/), comme DEBIAN-CVE-* d'OSV.dev.
        ParkCveSources::storeDistroEntries('CVE-2099-71111', DistroFixRules::DEBIAN, DistroFixRules::parseRecord([
            'id'       => 'DEBIAN-CVE-2099-71111',
            'upstream' => ['CVE-2099-71111'],
            'affected' => [[
                'package' => ['name' => $this->package, 'ecosystem' => 'Debian:12'],
                'ranges'  => [[
                    'type'   => 'ECOSYSTEM',
                    'events' => [['introduced' => '0'], ['fixed' => '3.0.15-1~deb12u1']],
                ]],
            ]],
        ], DistroFixRules::DEBIAN, 'CVE-2099-71111'));

        ParkVulnerabilitySync::replaceParkCves($id, $version, ['CVE-2099-71111', 'CVE-2099-72222']);
        $this->assertSame(['CVE-2099-72222:nvd'], $this->parkCves($id, $version));
        $dismissed = array_values(array_filter(
            ParkVulnerability::getDismissedRows(),
            static fn (array $row): bool => $row['cve_id'] === 'CVE-2099-71111'
        ));
        $this->assertCount(1, $dismissed);
        $this->assertSame(2, $dismissed[0]['machines']);
        $this->assertSame(
            [['kind' => 'distro', 'label' => 'Debian 12', 'package' => $this->package, 'fixed' => '3.0.15-1~deb12u1']],
            $dismissed[0]['reasons']
        );
        $this->assertNotContains('CVE-2099-71111', array_column(ParkVulnerability::getVulnerabilityRows(), 'cve_id'));

        // Une machine sans système connu porte aussi la version : la CVE revient.
        $this->machine($this->package, $version, '', '');
        ParkCveSources::reconcile($id, $version);
        $this->assertSame(['CVE-2099-71111:nvd', 'CVE-2099-72222:nvd'], $this->parkCves($id, $version));
        $this->assertSame(0, countElementsInTable(ParkCveSourcesTables::DISMISSALS, ['cve_id' => 'CVE-2099-71111']));
    }

    /**
     * Issue #2042 : le rapprochement de tout le parc lit ses données par lots et donne le même résultat qu'une
     * version à la fois, y compris pour deux écritures d'une même version (comparaison SQL sans casse).
     */
    public function testReconcilingTheWholeParkByBatchGivesTheSameResult(): void
    {
        global $DB;

        $fixed = '3.0.15-1~deb12u1';
        $this->machine($this->package, $fixed, 'Debian GNU/Linux', '12');
        $id = (int) ParkVulnerability::confirm($this->package, 'cpe:2.3:a:phpunitdemo:' . $this->package);
        ParkCveSources::storeDistroEntries('CVE-2099-71111', DistroFixRules::DEBIAN, [[
            'ecosystem' => 'Debian:12', 'package' => $this->package, 'fixed' => $fixed,
            'events'    => [[['introduced' => '0'], ['fixed' => $fixed]]], 'versions' => [], 'binaries' => [],
        ]]);
        $tables = [ParkVulnerabilitySync::PARK_CVES_TABLE, ParkCveSourcesTables::DISMISSALS];
        foreach ($tables as $table) {
            $DB->delete($table, [new QueryExpression('1')]);
        }
        $add = static function (string $table, string $version, string $cveId) use ($DB, $id): void {
            $DB->insert($table, [
                'plugin_grcmanager_canonicalproducts_id' => $id, 'version' => $version, 'cve_id' => $cveId,
                'origin'                                 => ParkCveSources::ORIGIN_NVD,
            ] + ($table === ParkCveSourcesTables::DISMISSALS ? ['reasons' => '[]'] : []));
        };
        $snapshot = static function () use ($DB, $tables): array {
            $rows = [];
            foreach ($tables as $table) {
                foreach ($DB->request(['FROM' => $table, 'ORDER' => ['version', 'cve_id']]) as $row) {
                    unset($row['id'], $row['date_creation']);
                    $rows[$table][] = $row;
                }
            }

            return $rows;
        };
        $fill = static function (int $filler) use ($DB, $tables, $add, $fixed): void {
            foreach ($tables as $table) {
                $DB->delete($table, [new QueryExpression('1')]);
            }
            $add($tables[0], $fixed, 'CVE-2099-71111');
            $add($tables[0], $fixed, 'CVE-2099-72222');
            $add($tables[0], '1.0A', 'CVE-2099-71111');
            $add($tables[1], '1.0a', 'CVE-2099-72222');
            $add($tables[1], '1.0é', 'CVE-2099-73333');
            $add($tables[1], '2.0 beta', 'CVE-2099-73333');
            for ($i = 0; $i < $filler; $i++) {
                $add($tables[0], "9.$i", 'CVE-2099-72222');
            }
        };
        $queries = static function () use ($DB): int {
            $read = static fn (): int
                => (int) $DB->doQuery("SHOW SESSION STATUS LIKE 'Questions'")->fetch_assoc()['Value'];
            $before = $read();
            ParkCveSources::reconcileAll();

            return $read() - $before;
        };

        $fill(60);
        foreach (array_keys(array_count_values(array_column($snapshot()[$tables[0]], 'version'))) as $version) {
            ParkCveSources::reconcile($id, (string) $version);
        }
        foreach (['1.0é', '2.0 beta'] as $version) {
            ParkCveSources::reconcile($id, $version);
        }
        $expected = $snapshot();
        $fill(60);
        ParkCveSources::reconcileAll();
        $this->assertSame($expected, $snapshot());
        $this->assertSame(['CVE-2099-72222:nvd'], $this->parkCves($id, $fixed));
        $this->assertSame(['CVE-2099-71111:nvd', 'CVE-2099-72222:nvd'], $this->parkCves($id, '1.0a'));
        $this->assertSame(
            ['CVE-2099-71111'],
            array_column($expected[ParkCveSourcesTables::DISMISSALS] ?? [], 'cve_id'),
            'Seule la CVE corrigée par la distribution reste écartée.'
        );

        $fill(10);
        ParkCveSources::reconcileAll();
        $few = $queries();
        $fill(40);
        ParkCveSources::reconcileAll();
        $this->assertSame($few, $queries());
    }

    public function testDistroFixesCanBeTurnedOff(): void
    {
        $version = '3.0.15-1~deb12u1';
        $this->machine($this->package, $version, 'Debian GNU/Linux', '12');
        $id = (int) ParkVulnerability::confirm($this->package, 'cpe:2.3:a:phpunitdemo:' . $this->package);
        ParkCveSources::storeDistroEntries('CVE-2099-71111', DistroFixRules::DEBIAN, [[
            'ecosystem' => 'Debian:12',
            'package'   => $this->package,
            'fixed'     => '3.0.15-1~deb12u1',
            'events'    => [[['introduced' => '0'], ['fixed' => '3.0.15-1~deb12u1']]],
            'versions'  => [],
            'binaries'  => [],
        ]]);
        ParkCveSources::saveSettings(['distro' => false, 'cna' => true]);
        ParkVulnerabilitySync::replaceParkCves($id, $version, ['CVE-2099-71111']);
        $this->assertSame(['CVE-2099-71111:nvd'], $this->parkCves($id, $version));

        ParkCveSources::saveSettings(['distro' => true, 'cna' => true]);
        ParkCveSources::reconcile($id, $version);
        $this->assertSame([], $this->parkCves($id, $version));
    }

    public function testCnaRecordReportsAVersionThatNvdDoesNotDescribe(): void
    {
        $name = 'PhpUnitDemo 7-Zip ' . random_int(1000, 9999);
        $this->machine($name, '24.08', '', '');
        $this->machine($name, '24.09', '', '');
        $id = (int) ParkVulnerability::confirm($name, 'cpe:2.3:a:7-zip:7-zip');
        $this->assertGreaterThan(0, $id);

        // Réponse NVD fictive : CVE sans configuration (en attente d'analyse).
        ParkCveSources::storeSearchResult('7zip', [
            'CVE-2099-73333' => ['id' => 'CVE-2099-73333', 'vulnStatus' => 'Awaiting Analysis', 'descriptions' => [
                ['lang' => 'en', 'value' => 'Fictitious vulnerability in a file archiver.'],
            ]],
        ]);
        // Enregistrement CVE JSON 5 fictif (https://github.com/CVEProject/cve-schema).
        $matches = CveRecordRules::matchingProducts([
            'cveMetadata' => ['cveId' => 'CVE-2099-73333', 'state' => 'PUBLISHED'],
            'containers'  => ['cna' => [
                'providerMetadata' => ['shortName' => 'democna'],
                'affected'         => [[
                    'vendor'   => '7-Zip',
                    'product'  => '7-Zip',
                    'versions' => [
                        ['version' => '0', 'lessThan' => '24.09', 'status' => 'affected', 'versionType' => 'custom'],
                    ],
                ]],
            ]],
        ], '7zip', 'CVE-2099-73333');
        ParkCveSources::storeCveRecord('CVE-2099-73333', '7zip', 'ok', (string) json_encode($matches));

        ParkCveSources::reconcileAll();
        $this->assertContains('CVE-2099-73333:cna', $this->parkCves($id, '24.08'));
        $this->assertNotContains('CVE-2099-73333:cna', $this->parkCves($id, '24.09'));
        $rows = array_values(array_filter(
            ParkVulnerability::getVulnerabilityRows(),
            static fn (array $row): bool => $row['cve_id'] === 'CVE-2099-73333'
        ));
        $this->assertCount(1, $rows);
        $this->assertTrue($rows[0]['cna']);
        $this->assertSame(['24.08'], $rows[0]['versions']);

        // NVD décrit ensuite la CVE : elle devient une CVE de NVD.
        ParkVulnerabilitySync::replaceParkCves($id, '24.08', ['CVE-2099-73333']);
        $this->assertContains('CVE-2099-73333:nvd', $this->parkCves($id, '24.08'));

        // NVD ne la donne plus et le réglage est désactivé : elle n'est plus signalée.
        ParkCveSources::saveSettings(['distro' => true, 'cna' => false]);
        ParkVulnerabilitySync::replaceParkCves($id, '24.08', []);
        $this->assertNotContains('CVE-2099-73333:cna', $this->parkCves($id, '24.08'));
        $this->assertNotContains('CVE-2099-73333:nvd', $this->parkCves($id, '24.08'));
    }
}
