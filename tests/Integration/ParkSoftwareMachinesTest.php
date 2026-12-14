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

use GlpiPlugin\Grcmanager\ParkSoftwareMachines;
use GlpiPlugin\Grcmanager\ParkVulnerability;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;

/**
 * Issue #1493 : postes d'un logiciel surveillé, avec l'architecture, l'adresse IP de l'agent et le
 * dernier inventaire. Seulement les postes des entités actives ; l'adresse IP seulement avec le droit
 * de lecture des ordinateurs. Aucune assertion sur un libellé traduit.
 */
final class ParkSoftwareMachinesTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $sessionState = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['glpiactiveentities', 'glpiactiveentities_string', 'glpiactive_entity'] as $key) {
            $this->sessionState[$key] = $_SESSION[$key] ?? null;
        }
        $this->sessionState['computer'] = $_SESSION['glpiactiveprofile']['computer'] ?? null;
    }

    protected function tearDown(): void
    {
        foreach ($this->sessionState as $key => $value) {
            if ($key === 'computer') {
                $_SESSION['glpiactiveprofile']['computer'] = $value;
            } elseif ($value === null) {
                unset($_SESSION[$key]);
            } else {
                $_SESSION[$key] = $value;
            }
        }
        parent::tearDown();
    }

    /**
     * @return array{product: int, visible: int, hidden: int, other: int}
     */
    private function park(): array
    {
        global $DB;

        $suffix = (string) random_int(1000, 9999);
        $entityA = $this->createTestEntity(0, 'PHPUnit postes A ' . $suffix);
        $entityB = $this->createTestEntity(0, 'PHPUnit postes B ' . $suffix);
        $name = 'PhpUnitMachines Gamma ' . $suffix;
        $softwareId = (int) (new \Software())->add(['name' => $name, 'entities_id' => 0, 'is_recursive' => 1]);
        $v1 = (int) (new \SoftwareVersion())->add(['name' => '1.0', 'softwares_id' => $softwareId, 'entities_id' => 0]);
        $v2 = (int) (new \SoftwareVersion())->add(['name' => '2.0', 'softwares_id' => $softwareId, 'entities_id' => 0]);
        $DB->update('glpi_softwareversions', ['arch' => 'x86_64'], ['id' => $v1]);
        $computer = function (string $label, int $entity, int $versionId): int {
            $id = (int) (new \Computer())->add([
                'name'                  => $label,
                'entities_id'           => $entity,
                'last_inventory_update' => '2026-12-01 08:30:00',
            ]);
            (new \Item_SoftwareVersion())->add([
                'items_id'            => $id,
                'itemtype'            => \Computer::class,
                'softwareversions_id' => $versionId,
                'entities_id'         => $entity,
            ]);

            return $id;
        };
        $visible = $computer('PC gamma A1 ' . $suffix, $entityA, $v1);
        $other = $computer('PC gamma A2 ' . $suffix, $entityA, $v2);
        $hidden = $computer('PC gamma B ' . $suffix, $entityB, $v1);
        foreach (['10.0.0.1' => '2026-11-01 00:00:00', '10.0.0.9' => '2026-12-01 00:00:00'] as $ip => $contact) {
            $DB->insert('glpi_agents', [
                'deviceid' => 'phpunit-' . $suffix . '-' . $ip, 'name' => 'agent', 'agenttypes_id' => 1,
                'itemtype' => \Computer::class, 'items_id' => $visible, 'entities_id' => $entityA,
                'remote_addr' => $ip, 'last_contact' => $contact,
            ]);
        }
        $product = (int) ParkVulnerability::confirm($name, 'cpe:2.3:a:phpunitmachines:gamma' . $suffix);
        $_SESSION['glpiactiveentities'] = [$entityA];
        $_SESSION['glpiactiveentities_string'] = (string) $entityA;
        $_SESSION['glpiactive_entity'] = $entityA;

        return ['product' => $product, 'visible' => $visible, 'hidden' => $hidden, 'other' => $other];
    }

    public function testMachinesOfTheVisibleEntitiesWithArchitectureIpAndInventory(): void
    {
        $ids = $this->park();
        $rows = ParkSoftwareMachines::rows($ids['product'], [], true);

        $this->assertSame([$ids['visible'], $ids['other']], array_column($rows, 'computers_id'), 'Pas le poste de B.');
        $this->assertSame(['1.0', '2.0'], array_column($rows, 'version'));
        $this->assertSame(['x86_64', ''], array_column($rows, 'arch'));
        $this->assertSame(['10.0.0.9', ''], array_column($rows, 'ip'), 'Adresse du dernier contact.');
        $this->assertSame('2026-12-01 08:30:00', $rows[0]['last_inventory']);
        $this->assertNotSame('', $rows[0]['entity']);
        $this->assertStringContainsString('id=' . $ids['visible'], $rows[0]['url']);

        $onlyTwo = ParkSoftwareMachines::rows($ids['product'], ['2.0'], true);
        $this->assertSame([$ids['other']], array_column($onlyTwo, 'computers_id'));
        $this->assertSame(['', ''], array_column(ParkSoftwareMachines::rows($ids['product'], [], false), 'ip'));
        $this->assertSame([], ParkSoftwareMachines::rows(999999999));
        $this->assertNull(ParkSoftwareMachines::productLabel(999999999));
        $this->assertNotNull(ParkSoftwareMachines::productLabel($ids['product']));
    }

    public function testIpNeedsTheRightToReadComputers(): void
    {
        $ids = $this->park();
        $_SESSION['glpiactiveprofile']['computer'] = 0;
        $this->assertFalse(ParkSoftwareMachines::canSeeIp());
        $this->assertSame(['', ''], array_column(ParkSoftwareMachines::rows($ids['product']), 'ip'));
        $csv = ParkSoftwareMachines::csvRows(ParkSoftwareMachines::rows($ids['product']), false);
        $this->assertCount(5, $csv[0], 'Pas de colonne IP sans le droit.');
        $html = ParkSoftwareMachines::renderPdfHtml($ids['product']);
        $this->assertStringNotContainsString('10.0.0.9', $html);

        $_SESSION['glpiactiveprofile']['computer'] = READ;
        $this->assertTrue(ParkSoftwareMachines::canSeeIp());
        $csv = ParkSoftwareMachines::csvRows(ParkSoftwareMachines::rows($ids['product']), true);
        $this->assertCount(6, $csv[0]);
        $this->assertCount(3, $csv);
        $this->assertSame('10.0.0.9', $csv[1][4]);
        $this->assertSame('x86_64', $csv[1][3]);
        $this->assertNotSame('', $csv[1][5]);
        $html = ParkSoftwareMachines::renderPdfHtml($ids['product'], ['1.0']);
        $this->assertStringContainsString('10.0.0.9', $html);
        $this->assertStringContainsString('x86_64', $html);
        $this->assertStringNotContainsString('PC gamma B', $html, 'Jamais le poste d\'une autre entité.');
        $this->assertStringStartsWith('%PDF', PdfRenderer::renderHtmlToPdf($html, 'landscape'));
    }

    public function testHelpers(): void
    {
        $this->assertSame([], ParkSoftwareMachines::architectures([]));
        $this->assertSame([], ParkSoftwareMachines::agentAddresses([]));
        $this->assertSame('postes-logiciel-7-2026-12-14.csv', ParkSoftwareMachines::filename(7, 'csv', '2026-12-14'));
        $this->assertStringEndsWith('.pdf', ParkSoftwareMachines::filename(7, 'pdf'));
        $url = ParkSoftwareMachines::getURL(7, ['1.0'], 'csv');
        $this->assertStringContainsString('parksoftwaremachines.php?id=7', $url);
        $this->assertStringContainsString('export=csv', $url);
        $this->assertStringEndsWith('parksoftwaremachines.php?id=7', ParkSoftwareMachines::getURL(7));
    }
}
