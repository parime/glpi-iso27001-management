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

use GlpiPlugin\Grcmanager\Install\ParkCveSourcesTables;
use GlpiPlugin\Grcmanager\ParkVulnerability;
use GlpiPlugin\Grcmanager\Services\Cve\ParkCveSources;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;

/**
 * Issue #1620 : une CVE qui ne vise que Linux (critère CPE au `target_sw` linux, structure de
 * l'API CVE 2.0 de NVD, https://nvd.nist.gov/developers/vulnerabilities) n'est pas rattachée aux
 * postes Windows ; elle l'est aux postes Linux et à ceux dont le système est inconnu. Données
 * fictives, sans appel réseau.
 */
final class ParkCvePlatformTest extends GrcmanagerIntegrationTestCase
{
    use ForcesEnglishLanguage;

    private string $name;

    private string $prefix;

    private string $cve;

    protected function setUp(): void
    {
        parent::setUp();
        $suffix = (string) random_int(10000, 99999);
        $this->name = 'PhpUnitDemo PlatformClient ' . $suffix;
        $this->prefix = 'cpe:2.3:a:phpunitdemo:platform_client_' . $suffix;
        $this->cve = 'CVE-2099-6' . $suffix;
    }

    /**
     * Ordinateur avec le logiciel du test en 7.2.7 et le système donné ('' : aucun système).
     */
    private function computer(string $osName): \Computer
    {
        $software = new \Software();
        $softwareId = $software->getFromDBByCrit(['name' => $this->name, 'entities_id' => 0])
            ? (int) $software->getID()
            : (int) $software->add(['name' => $this->name, 'entities_id' => 0]);
        $version = new \SoftwareVersion();
        $versionId = $version->getFromDBByCrit(['name' => '7.2.7', 'softwares_id' => $softwareId])
            ? (int) $version->getID()
            : (int) $version->add(['name' => '7.2.7', 'softwares_id' => $softwareId, 'entities_id' => 0]);
        $computerId = (int) (new \Computer())->add(['name' => 'PC demo ' . random_int(1, 999999), 'entities_id' => 0]);
        (new \Item_SoftwareVersion())->add([
            'items_id'            => $computerId,
            'itemtype'            => \Computer::class,
            'softwareversions_id' => $versionId,
            'entities_id'         => 0,
        ]);
        if ($osName !== '') {
            $os = new \OperatingSystem();
            $osId = $os->getFromDBByCrit(['name' => $osName])
                ? (int) $os->getID()
                : (int) $os->add(['name' => $osName]);
            (new \Item_OperatingSystem())->add([
                'itemtype'            => \Computer::class,
                'items_id'            => $computerId,
                'operatingsystems_id' => $osId,
                'entities_id'         => 0,
            ]);
        }
        $computer = new \Computer();
        $computer->getFromDB($computerId);

        return $computer;
    }

    /**
     * CVE en cache : Windows touché de 7.2.0 à 7.2.7 exclue, Linux de 7.0.0 à 7.2.8 exclue (comme
     * CVE-2024-50570) ; la 7.2.7 n'est donc touchée que sous Linux.
     */
    private function cacheCve(): int
    {
        global $DB;

        $criterion = fn (string $target, string $from, string $to): array => [
            'cpe23_uri'               => $this->prefix . ':*:*:*:*:*:' . $target . ':*:*',
            'version_start_including' => $from,
            'version_start_excluding' => null,
            'version_end_including'   => null,
            'version_end_excluding'   => $to,
        ];
        $DB->insert('glpi_plugin_grcmanager_cveenrichments', [
            'cve_id'        => $this->cve,
            'cvss_score'    => 8.8,
            'severity'      => 'HIGH',
            'fetch_status'  => 'ok',
            'affected_cpes' => json_encode([
                $criterion('windows', '7.2.0', '7.2.7'),
                $criterion('linux', '7.0.0', '7.2.8'),
            ]),
        ]);

        return (int) ParkVulnerability::confirm($this->name, $this->prefix . ':7.2:*:*:*:*:*:*:*');
    }

    private function row(int $id): ?array
    {
        foreach (ParkVulnerability::getVulnerabilityRows(false, []) as $row) {
            if ($row['cve_id'] === $this->cve && $row['canonical_id'] === $id) {
                return $row;
            }
        }

        return null;
    }

    public function testMixedFleetOnlyLinuxAndUnknownMachinesReceiveTheCve(): void
    {
        global $DB;

        $windows = $this->computer('Microsoft Windows 11 Professionnel');
        $linux = $this->computer('Ubuntu 22.04.4 LTS');
        $unknown = $this->computer('');
        $id = $this->cacheCve();
        ParkVulnerabilitySync::replaceParkCves($id, '7.2.7', [$this->cve]);

        $stored = $DB->request([
            'FROM'  => ParkCveSourcesTables::PARK_CVES,
            'WHERE' => ['plugin_grcmanager_canonicalproducts_id' => $id, 'cve_id' => $this->cve],
        ])->current();
        $this->assertSame('linux', (string) $stored['platforms']);

        $row = $this->row($id);
        $this->assertNotNull($row);
        $this->assertSame(2, $row['machines'], 'Poste Linux et poste sans système connu.');
        $this->assertSame(['linux'], $row['platforms']);

        $this->assertNotContains($this->cve, array_column(ParkVulnerability::getForItem($windows), 'cve_id'));
        $this->assertContains($this->cve, array_column(ParkVulnerability::getForItem($linux), 'cve_id'));
        $this->assertContains($this->cve, array_column(ParkVulnerability::getForItem($unknown), 'cve_id'));

        $machines = array_column(ParkVulnerabilitySync::machinesFor($id, ['7.2.7'], [], ['linux']), 'items_id');
        $this->assertEqualsCanonicalizing([$linux->getID(), $unknown->getID()], $machines);
        $this->assertCount(3, ParkVulnerabilitySync::machinesFor($id, ['7.2.7']), 'Sans restriction : toutes.');
    }

    public function testWindowsOnlyFleetSetsTheCveAsideWithItsReason(): void
    {
        $windows = $this->computer('Microsoft Windows 11 Professionnel');
        $this->computer('Microsoft Windows 10 Entreprise');
        $id = $this->cacheCve();
        ParkVulnerabilitySync::replaceParkCves($id, '7.2.7', [$this->cve]);

        $this->assertNull($this->row($id), 'Aucun poste Linux : CVE écartée.');
        $this->assertSame(0, countElementsInTable(ParkCveSourcesTables::PARK_CVES, ['cve_id' => $this->cve]));
        $this->assertNotContains($this->cve, array_column(ParkVulnerability::getForItem($windows), 'cve_id'));
        $dismissed = array_values(array_filter(
            ParkCveSources::dismissedRows([]),
            fn (array $row): bool => $row['cve_id'] === $this->cve
        ));
        $this->assertCount(1, $dismissed);
        $this->assertSame(2, $dismissed[0]['machines']);
        $this->assertSame(
            [['kind' => 'platform', 'label' => 'Linux', 'package' => '', 'fixed' => '']],
            $dismissed[0]['reasons']
        );

        // Un poste Linux arrive : au rapprochement suivant, la CVE revient pour lui seul.
        $linux = $this->computer('Debian GNU/Linux 12 (bookworm)');
        ParkCveSources::reconcile($id, '7.2.7');
        $row = $this->row($id);
        $this->assertNotNull($row);
        $this->assertSame(1, $row['machines']);
        $this->assertContains($this->cve, array_column(ParkVulnerability::getForItem($linux), 'cve_id'));
        $this->assertNotContains($this->cve, array_column(ParkVulnerability::getForItem($windows), 'cve_id'));
    }

    public function testExistingRowsWithoutPlatformsKeepTheFormerBehaviour(): void
    {
        global $DB;

        $windows = $this->computer('Microsoft Windows 11 Professionnel');
        $id = (int) ParkVulnerability::confirm($this->name, $this->prefix . ':7.2:*:*:*:*:*:*:*');
        // Ligne d'avant le correctif (colonne vide) et CVE sans données de configuration en cache.
        $DB->insert(ParkCveSourcesTables::PARK_CVES, [
            'plugin_grcmanager_canonicalproducts_id' => $id,
            'version'                                => '7.2.7',
            'cve_id'                                 => $this->cve,
            'origin'                                 => 'nvd',
        ]);
        $this->assertContains($this->cve, array_column(ParkVulnerability::getForItem($windows), 'cve_id'));
        $this->assertSame(1, $this->row($id)['machines'] ?? 0);
        ParkCveSources::reconcile($id, '7.2.7');
        $this->assertSame(1, $this->row($id)['machines'] ?? 0, 'Sans critère lisible : rattachée partout.');
    }
}
