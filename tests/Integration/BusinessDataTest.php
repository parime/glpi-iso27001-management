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

use GlpiPlugin\Grcmanager\AssetClassification;
use GlpiPlugin\Grcmanager\BusinessData;
use GlpiPlugin\Grcmanager\BusinessDataItem;
use GlpiPlugin\Grcmanager\BusinessDataProcess;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\Cartography;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\Cartography\DependencyWalker;
use GlpiPlugin\Grcmanager\Services\Cartography\Layers;
use GlpiPlugin\Grcmanager\Services\Continuity\BusinessDataRules as Rules;

/**
 * Issue #1329 : données métier fictives, distinctes des actifs : usage par les processus, éléments
 * qui les stockent, couche de la cartographie, actif support d'un risque, cloisonnement.
 */
final class BusinessDataTest extends GrcmanagerIntegrationTestCase
{
    private function data(array $input = []): BusinessData
    {
        $data = new BusinessData();
        $id = (int) $data->add($input + ['name' => 'Fichier clients DEMO', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $data->getFromDB($id);

        return $data;
    }

    private function process(array $input = []): BusinessProcess
    {
        $process = new BusinessProcess();
        $id = (int) $process->add($input + ['name' => 'Facturation DEMO', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $process->getFromDB($id);

        return $process;
    }

    public function testFieldsAreSanitizedAndNameRequired(): void
    {
        $this->assertFalse((new BusinessData())->add(['name' => '  ', 'entities_id' => 0]));
        $data = $this->data([
            'confidentiality' => 'high', 'integrity' => 'nonsense', 'rpo_hours' => 5, 'is_personal_data' => 'on',
        ]);
        $this->assertSame('high', $data->fields['confidentiality']);
        $this->assertSame('', $data->fields['integrity']);
        $this->assertSame(0, (int) $data->fields['rpo_hours'], 'Durée hors liste refusée.');
        $this->assertSame(1, (int) $data->fields['is_personal_data']);
    }

    public function testProcessUsageSetsTheRequiredRpo(): void
    {
        $data = $this->data(['rpo_hours' => 24]);
        $billing = $this->process(['rpo_hours' => 4]);
        $reporting = $this->process(['name' => 'Reporting DEMO', 'rpo_hours' => 1]);
        $link = new BusinessDataProcess();
        $this->assertGreaterThan(0, (int) $link->add([
            BusinessDataProcess::DATA_FIELD => $data->getID(), BusinessDataProcess::PROCESS_FIELD => $billing->getID(),
            'data_usage' => Rules::USAGE_UPDATE,
        ]));
        $this->assertGreaterThan(0, (int) $link->add([
            BusinessDataProcess::DATA_FIELD    => $data->getID(),
            BusinessDataProcess::PROCESS_FIELD => $reporting->getID(),
            'data_usage' => 'unknown',
        ]));
        // Doublon refusé.
        $this->assertFalse($link->add([
            BusinessDataProcess::DATA_FIELD => $data->getID(), BusinessDataProcess::PROCESS_FIELD => $billing->getID(),
        ]));

        $analysis = BusinessDataProcess::processesForData($data);
        $this->assertSame(
            [Rules::USAGE_UPDATE, Rules::USAGE_READ],
            array_column($analysis['processes'], 'usage'),
            'Usage inconnu ramené à la lecture ; tri par usage.'
        );
        // La lecture par le reporting (1 h) n'impose rien ; la facturation qui modifie impose 4 h.
        $this->assertSame(4, $analysis['required']['rpo']);
        $this->assertSame('Facturation DEMO', $analysis['required']['from']);

        // Même lien vu depuis le processus : la donnée tolère 24 h, le processus 4 h.
        $fromProcess = BusinessDataProcess::dataForProcess($billing);
        $this->assertSame(['Fichier clients DEMO'], array_column($fromProcess['data'], 'name'));
        $this->assertTrue($fromProcess['data'][0]['too_loose']);
    }

    public function testStorageItemMustMeetTheRpo(): void
    {
        global $DB;

        $data = $this->data(['rpo_hours' => 4]);
        $database = (int) (new \Computer())->add(['name' => 'SRV-DEMO-BDD', 'entities_id' => 0]);
        $app = (int) (new \Appliance())->add(['name' => 'APP-DEMO-CRM', 'entities_id' => 0]);
        $DB->insert(AssetClassification::getTable(), [
            'itemtype' => 'Computer', 'items_id' => $database, 'rpo_hours' => 24,
        ]);
        $link = new BusinessDataItem();
        $this->assertGreaterThan(0, (int) $link->add([
            BusinessDataItem::DATA_FIELD => $data->getID(), 'itemtype' => 'Computer', 'items_id' => $database,
            'role' => Rules::ROLE_STORAGE,
        ]));
        $this->assertGreaterThan(0, (int) $link->add([
            BusinessDataItem::DATA_FIELD => $data->getID(), 'itemtype' => 'Appliance', 'items_id' => $app,
            'role' => Rules::ROLE_PROCESSING,
        ]));
        $this->assertFalse($link->add([
            BusinessDataItem::DATA_FIELD => $data->getID(), 'itemtype' => 'User', 'items_id' => 2,
        ]), 'Type non liable refusé.');

        $analysis = BusinessDataItem::itemsForData($data, 0);
        $this->assertSame(4, $analysis['effective_rpo']);
        $late = array_column($analysis['items'], 'late', 'role');
        $this->assertTrue($late[Rules::ROLE_STORAGE], 'Sauvegarde toutes les 24 h pour un RPO de 4 h.');
        $this->assertFalse($late[Rules::ROLE_PROCESSING]);
        $this->assertSame(
            ['Fichier clients DEMO'],
            array_column(BusinessDataItem::dataForItem('Computer', $database), 'name')
        );

        // L'élément supprimé définitivement ne stocke plus rien.
        $computer = new \Computer();
        $computer->getFromDB($database);
        BusinessDataItem::forgetItem($computer);
        $this->assertSame([], BusinessDataItem::dataForItem('Computer', $database));
    }

    public function testDataHasItsOwnLayerInTheMap(): void
    {
        $data = $this->data();
        $process = $this->process();
        $server = (int) (new \Computer())->add(['name' => 'SRV-DEMO-FICHIERS', 'entities_id' => 0]);
        (new BusinessDataProcess())->add([
            BusinessDataProcess::DATA_FIELD => $data->getID(), BusinessDataProcess::PROCESS_FIELD => $process->getID(),
            'data_usage' => Rules::USAGE_CREATE,
        ]);
        (new BusinessDataItem())->add([
            BusinessDataItem::DATA_FIELD => $data->getID(), 'itemtype' => 'Computer', 'items_id' => $server,
        ]);

        $this->assertContains(BusinessData::class, Cartography::startItemtypes());
        $this->assertContains(BusinessData::class, Cartography::tabItemtypes());

        // Du processus vers le serveur, en passant par la donnée, chacun dans sa couche.
        $map = Cartography::map($process, DependencyWalker::DOWN);
        $byLayer = [];
        foreach ($map['layers'] as $layer) {
            $byLayer[$layer['layer']] = array_column($layer['nodes'], 'name');
        }
        $this->assertSame(['Fichier clients DEMO'], $byLayer[Layers::DATA]);
        $this->assertContains('SRV-DEMO-FICHIERS', $byLayer[Layers::INFRASTRUCTURE]);
        $this->assertNotContains('Fichier clients DEMO', $byLayer[Layers::INFRASTRUCTURE], 'Plus parmi les serveurs.');

        // La panne du serveur remonte à la donnée puis au processus.
        $computer = new \Computer();
        $computer->getFromDB($server);
        $up = Cartography::map($computer, DependencyWalker::UP);
        $this->assertSame(['Facturation DEMO'], array_column($up['processes'], 'name'));
    }

    public function testDataIsASupportingAssetOfARisk(): void
    {
        $data = $this->data(['confidentiality' => 'high']);
        $field = 'linked_items_' . str_replace('\\', '_', BusinessData::class);
        $risk = new Risk();
        $riskId = (int) $risk->add([
            'title' => 'PHPUnit vol du fichier clients 1329', 'entities_id' => 0, $field => [$data->getID()],
        ]);
        $this->assertGreaterThan(0, $riskId);
        $this->assertContains(BusinessData::class, Risk::getRiskLinkItemtypes());
        $this->assertNotContains(BusinessData::class, Risk::getLinkableItemtypes(), 'Pas un actif de la CMDB.');
        $this->assertSame(
            [BusinessData::class . ':' . $data->getID()],
            array_map(
                static fn (array $l): string => $l['itemtype'] . ':' . $l['items_id'],
                Risk::getLinkedAssets($riskId)
            )
        );
        $linked = Risk::getRisksLinkedToItem(BusinessData::class, (int) $data->getID());
        $this->assertSame([$riskId], array_column($linked, 'id'));
        $this->assertNotSame('', (new Risk())->getTabNameForItem($data), 'Onglet Risques sur la donnée.');

        // La donnée supprimée définitivement n'est plus liée à aucun risque ni processus.
        $this->assertTrue($data->delete(['id' => $data->getID()], true));
        $this->assertSame([], Risk::getLinkedAssets($riskId));
    }

    public function testOtherEntityIsNeitherNamedNorLinkable(): void
    {
        $other = $this->createTestEntity(0, 'Donnees DEMO B ' . random_int(1000, 9999));
        $dataB = $this->data(['name' => 'Donnee DEMO B', 'entities_id' => $other]);
        $processA = $this->process();
        $this->assertGreaterThan(0, (int) (new BusinessDataProcess())->add([
            BusinessDataProcess::DATA_FIELD    => $dataB->getID(),
            BusinessDataProcess::PROCESS_FIELD => $processA->getID(),
        ]));

        // La personne perd l'accès à l'entité B.
        $_SESSION['glpiactiveentities'] = array_values(array_diff($_SESSION['glpiactiveentities'], [$other]));
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($_SESSION['glpiactiveentities']);

        $analysis = BusinessDataProcess::dataForProcess($processA);
        $this->assertSame([], $analysis['data'], 'Donnée de B jamais nommée.');
        $this->assertSame(1, $analysis['hidden']);
        $this->assertFalse(BusinessDataProcess::canManage((int) $dataB->getID(), (int) $processA->getID()));
    }

    public function testTabsRequireTheContinuityRight(): void
    {
        $data = $this->data();
        $process = $this->process();
        $saved = $_SESSION['glpiactiveprofile'][Installer::CONTINUITY_RIGHT] ?? 0;
        $_SESSION['glpiactiveprofile'][Installer::CONTINUITY_RIGHT] = 0;
        try {
            $this->assertSame('', (new BusinessDataProcess())->getTabNameForItem($process));
            ob_start();
            $shown = BusinessDataProcess::displayTabContentForItem($process);
            $this->assertSame('', (string) ob_get_clean());
            $this->assertFalse($shown);
            $this->assertFalse(BusinessData::canView());
        } finally {
            $_SESSION['glpiactiveprofile'][Installer::CONTINUITY_RIGHT] = $saved;
        }

        ob_start();
        $this->assertTrue(BusinessDataProcess::displayTabContentForItem($process));
        $this->assertTrue(BusinessDataProcess::displayTabContentForItem($data));
        $this->assertTrue(BusinessDataItem::displayTabContentForItem($data));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('plugin_grcmanager_businessdatas_id', $html);
        $this->assertStringContainsString('_glpi_csrf_token', $html);
    }
}
