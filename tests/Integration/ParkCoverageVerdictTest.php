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

use GlpiPlugin\Grcmanager\ParkVulnerability;
use GlpiPlugin\Grcmanager\Pdf\ParkVulnerabilityReport;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;

/**
 * Issue #1492, point 2 : l'onglet « Vulnérabilités » d'un poste ne conclut à « aucune vulnérabilité
 * connue » (en vert) que si toutes les versions surveillées installées ont été vérifiées. Sans appel
 * réseau : les vérifications sont posées comme les écrirait la synchronisation. Les assertions
 * portent sur les attributs data-grc-verdict, jamais sur un libellé traduit.
 */
final class ParkCoverageVerdictTest extends GrcmanagerIntegrationTestCase
{
    use ForcesEnglishLanguage;

    private const CPE = 'cpe:2.3:a:phpunitdemo:coverage:1.0:*:*:*:*:*:*:*';

    private function addVersion(int $softwareId, string $version, int $computerId): void
    {
        $versionId = (int) (new \SoftwareVersion())->add([
            'name'         => $version,
            'softwares_id' => $softwareId,
            'entities_id'  => 0,
        ]);
        (new \Item_SoftwareVersion())->add([
            'items_id'            => $computerId,
            'itemtype'            => \Computer::class,
            'softwareversions_id' => $versionId,
            'entities_id'         => 0,
        ]);
    }

    private function markChecked(int $canonicalId, string $version): void
    {
        global $DB;

        $DB->insert(ParkVulnerabilitySync::CHECKS_TABLE, [
            'plugin_grcmanager_canonicalproducts_id' => $canonicalId,
            'version'                                => $version,
            'status'                                 => 'ok',
            'cve_count'                              => 0,
            'checked_at'                             => date('Y-m-d H:i:s'),
        ]);
    }

    private function tab(\Computer $computer): string
    {
        ob_start();
        try {
            ParkVulnerability::displayTabContentForItem($computer);
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }

    public function testComputerTabConcludesOnlyWhenEveryWatchedVersionWasChecked(): void
    {
        $name = 'PhpUnitDemo Coverage ' . random_int(1000, 9999);
        $computer = new \Computer();
        $computer->getFromDB((int) $computer->add(['name' => 'PC demo couverture', 'entities_id' => 0]));
        $softwareId = (int) (new \Software())->add(['name' => $name, 'entities_id' => 0]);
        $this->addVersion($softwareId, '1.0', $computer->getID());

        // Logiciel installé mais pas surveillé : aucune conclusion.
        $this->assertSame(['watched' => 0, 'checked' => 0], ParkVulnerability::coverageForItem($computer));
        $html = $this->tab($computer);
        $this->assertStringContainsString('data-grc-verdict="unwatched"', $html);
        $this->assertStringNotContainsString('text-green', $html);

        // Surveillé, jamais vérifié : orange, pas de coche verte.
        $id = (int) ParkVulnerability::confirm($name, self::CPE);
        $this->assertGreaterThan(0, $id);
        $this->assertSame(['watched' => 1, 'checked' => 0], ParkVulnerability::coverageForItem($computer));
        $html = $this->tab($computer);
        $this->assertStringContainsString('data-grc-verdict="unchecked"', $html);
        $this->assertStringNotContainsString('text-green', $html);
        $this->assertStringContainsString('ti-info-circle', $html, 'Rappel « 0 CVE ne veut pas dire sûr ».');

        // Vérifié : la conclusion verte est permise.
        $this->markChecked($id, '1.0');
        $this->assertSame(['watched' => 1, 'checked' => 1], ParkVulnerability::coverageForItem($computer));
        $html = $this->tab($computer);
        $this->assertStringContainsString('data-grc-verdict="clear"', $html);
        $this->assertStringContainsString('text-green', $html);

        // Une seconde version, pas encore vérifiée : vérification partielle signalée.
        $this->addVersion($softwareId, '1.1', $computer->getID());
        $this->assertSame(['watched' => 2, 'checked' => 1], ParkVulnerability::coverageForItem($computer));
        $this->assertStringContainsString('data-grc-verdict="partial"', $this->tab($computer));

        // Une vérification en erreur ne compte pas ; celle d'un autre produit non plus.
        global $DB;
        $DB->insert(ParkVulnerabilitySync::CHECKS_TABLE, [
            'plugin_grcmanager_canonicalproducts_id' => $id,
            'version'                                => '1.1',
            'status'                                 => 'error',
            'cve_count'                              => 0,
            'checked_at'                             => date('Y-m-d H:i:s'),
        ]);
        $this->assertSame(1, ParkVulnerability::coverageForItem($computer)['checked']);
    }

    public function testComputerTabWithVulnerabilitiesKeepsTheList(): void
    {
        $name = 'PhpUnitDemo Coverage ' . random_int(1000, 9999);
        $computer = new \Computer();
        $computer->getFromDB((int) $computer->add(['name' => 'PC demo couverture', 'entities_id' => 0]));
        $softwareId = (int) (new \Software())->add(['name' => $name, 'entities_id' => 0]);
        $this->addVersion($softwareId, '1.0', $computer->getID());
        $id = (int) ParkVulnerability::confirm($name, self::CPE);
        $cve = 'CVE-2099-7' . random_int(10000, 99999);
        ParkVulnerabilitySync::replaceParkCves($id, '1.0', [$cve]);
        $this->markChecked($id, '1.0');

        $html = $this->tab($computer);
        $this->assertStringContainsString($cve, $html);
        $this->assertStringNotContainsString('data-grc-verdict', $html, 'Liste complète : pas de réserve.');
    }

    public function testSummaryAndReportGiveTheVerdict(): void
    {
        $summary = ParkVulnerability::getSummary();
        $this->assertContains($summary['verdict'], ['unwatched', 'unchecked', 'partial', 'clear']);
        $this->assertNotSame('', ParkVulnerabilityReport::renderHtml());
    }
}
