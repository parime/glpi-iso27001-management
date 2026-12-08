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
use GlpiPlugin\Grcmanager\Install\NetworkFlowDetailTables;
use GlpiPlugin\Grcmanager\NetworkFlow;
use GlpiPlugin\Grcmanager\NetworkFlowDetail;
use GlpiPlugin\Grcmanager\Services\Network\NetworkFlowDetailRules as Rules;
use GlpiPlugin\Grcmanager\Services\Network\NetworkFlowMatrix;
use Location;

/**
 * Issue #832, lot 2 : protocole applicatif et chiffrement enregistrés avec le flux, contrôles,
 * sites (saisis ou déduits du lieu de l'actif), vue par site et import CSV.
 */
final class NetworkFlowDetailTest extends GrcmanagerIntegrationTestCase
{
    protected function tearDown(): void
    {
        // Les contrôles lisent les réseaux IP de GLPI une fois : les tests suivants en ajoutent.
        NetworkFlow::resetInternalNetworks();
        parent::tearDown();
    }

    public function testDetailIsSavedCheckedAndPurgedWithTheFlow(): void
    {
        $flow = new NetworkFlow();
        $id = (int) $flow->add([
            'flow_type' => 'internal', 'source_label' => 'PHPUnit admins', 'destination_label' => 'PHPUnit switches',
            'protocol' => 'tcp', 'ports' => '23', 'justification' => 'Legacy', 'users_id' => 2,
            '_detail' => ['app_protocol' => '', 'is_encrypted' => ''],
        ]);
        $this->assertGreaterThan(0, $id);
        $flow->getFromDB($id);
        $this->assertContains(Rules::CHECK_CLEARTEXT_ADMIN, $flow->getChecks(), 'Telnet déduit du port 23.');

        $this->assertTrue($flow->update(['id' => $id, '_detail' => ['app_protocol' => 'ssh', 'is_encrypted' => '']]));
        $flow->getFromDB($id);
        $this->assertSame([], array_intersect($flow->getChecks(), Rules::CHECKS), 'SSH déclaré : chiffré.');

        ob_start();
        $flow->showForm($id);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('_detail[app_protocol]', $html);
        $this->assertStringContainsString('_detail[source_locations_id]', $html);

        $detailRow = ['plugin_grcmanager_networkflows_id' => $id];
        $this->assertSame(1, countElementsInTable(NetworkFlowDetailTables::DETAILS, $detailRow));
        $this->assertTrue($flow->delete(['id' => $id], true));
        $this->assertSame(0, countElementsInTable(NetworkFlowDetailTables::DETAILS, $detailRow));
    }

    public function testSitesComeFromTheAssetAndGiveTheSiteView(): void
    {
        $paris = (int) (new Location())->add(['name' => 'PHPUnit Paris 832', 'entities_id' => 0]);
        $lyon = (int) (new Location())->add(['name' => 'PHPUnit Lyon 832', 'entities_id' => 0]);
        $lyonDc = (int) (new Location())->add([
            'name' => 'PHPUnit Lyon DC 832', 'entities_id' => 0, 'locations_id' => $lyon,
        ]);
        $computer = (int) (new Computer())->add(['name' => 'PHPUnit srv 832', 'entities_id' => 0,
            'locations_id' => $lyonDc]);

        $flow = new NetworkFlow();
        $id = (int) $flow->add([
            'flow_type' => 'internal', 'source_label' => 'PHPUnit bureau 832', 'destination_label' => 'PHPUnit srv',
            'destination_itemtype' => Computer::class, 'destination_items_id' => $computer,
            'protocol' => 'tcp', 'ports' => '443', 'justification' => 'Intranet', 'users_id' => 2,
            '_detail' => ['source_locations_id' => $paris],
        ]);
        $flow->getFromDB($id);
        $this->assertSame(['source' => $paris, 'destination' => $lyonDc], NetworkFlowDetail::sites($flow->fields));

        $data = NetworkFlow::matrixData(NetworkFlowMatrix::GROUP_SITE, 'PHPUnit Paris 832', null, $lyon);
        $this->assertContains('PHPUnit Paris 832', $data['sources'], 'Filtre sur Lyon : sous-lieu compris.');
        $this->assertNotContains('PHPUnit bureau 832', $data['sources'], 'Regroupé par lieu, pas par zone.');
        $destination = $data['destinations'][array_search(true, array_map(
            static fn (string $name): bool => str_contains($name, 'Lyon DC 832'),
            $data['destinations']
        ), true)];
        $cell = NetworkFlow::matrixData(NetworkFlowMatrix::GROUP_SITE, 'PHPUnit Paris 832', $destination, $lyon);
        $this->assertTrue($cell['selected'][0]['inter_site']);

        $other = (int) (new Location())->add(['name' => 'PHPUnit Lille 832', 'entities_id' => 0]);
        $this->assertSame(0, NetworkFlow::matrixData(NetworkFlowMatrix::GROUP_SITE, null, null, $other)['total']);

        $this->assertTrue($flow->delete(['id' => $id], true));
    }

    public function testCsvImportReadsTheOptionalColumns(): void
    {
        $site = (int) (new Location())->add(['name' => 'PHPUnit Nantes 832', 'entities_id' => 0]);
        $csv = "Source;Destination;Ports;Protocole applicatif;Chiffré;Site source;Site destination\n"
            . "PHPUnit csv A 832;PHPUnit csv B 832;8080;;non;PHPUnit Nantes 832;PHPUnit inconnu 832\n";
        $result = NetworkFlow::importCsv($csv, false);
        $this->assertSame(1, $result['created']);
        $this->assertCount(1, $result['errors'], 'Site inconnu signalé.');

        $flow = new NetworkFlow();
        $this->assertTrue($flow->getFromDBByCrit(['source_label' => 'PHPUnit csv A 832']));
        $detail = NetworkFlowDetail::forFlow((int) $flow->getID());
        $this->assertSame('no', $detail['is_encrypted']);
        $this->assertSame($site, $detail['source_locations_id']);
        $this->assertSame(0, $detail['destination_locations_id']);
        $this->assertTrue($flow->delete(['id' => $flow->getID()], true));
    }
}
