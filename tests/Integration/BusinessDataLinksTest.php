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

use GlpiPlugin\Grcmanager\BusinessData;
use GlpiPlugin\Grcmanager\BusinessDataEbiosValue;
use GlpiPlugin\Grcmanager\EbiosStudy;
use GlpiPlugin\Grcmanager\EbiosValue;
use GlpiPlugin\Grcmanager\ProcessingActivity;

/**
 * Issue #1372 : données métier fictives citées par une valeur métier EBIOS RM (atelier 1) et par
 * un traitement du registre RGPD : liens des deux côtés, cloisonnement, nettoyage, droits.
 */
final class BusinessDataLinksTest extends GrcmanagerIntegrationTestCase
{
    private function data(array $input = []): BusinessData
    {
        $data = new BusinessData();
        $id = (int) $data->add($input + ['name' => 'Fichier clients DEMO', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $data->getFromDB($id);

        return $data;
    }

    /**
     * @return array{0: int, 1: int} étude et valeur métier
     */
    private function studyWithValue(): array
    {
        $studyId = (int) (new EbiosStudy())->add(['name' => 'Etude DEMO', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $studyId);
        $valueId = (int) (new EbiosValue())->add([
            'plugin_grcmanager_ebiosstudies_id' => $studyId, 'name' => 'Prise de commande DEMO',
        ]);
        $this->assertGreaterThan(0, $valueId);

        return [$studyId, $valueId];
    }

    private function link(int $dataId, int $valueId): int|false
    {
        $id = (new BusinessDataEbiosValue())->add([
            BusinessDataEbiosValue::DATA_FIELD  => $dataId,
            BusinessDataEbiosValue::VALUE_FIELD => $valueId,
        ]);

        return $id === false ? false : (int) $id;
    }

    public function testBusinessValueCitesDataAndTheDataListsTheStudy(): void
    {
        $data = $this->data();
        [$studyId, $valueId] = $this->studyWithValue();
        $this->assertGreaterThan(0, $this->link((int) $data->getID(), $valueId));
        $this->assertFalse($this->link((int) $data->getID(), $valueId), 'Doublon refusé.');
        $this->assertFalse($this->link((int) $data->getID(), 0), 'Valeur métier obligatoire.');

        $byValue = BusinessDataEbiosValue::dataForValues([$valueId]);
        $this->assertSame(['Fichier clients DEMO'], array_column($byValue[$valueId]['data'], 'name'));
        $this->assertSame([(int) $data->getID()], $byValue[$valueId]['used']);

        $fromData = BusinessDataEbiosValue::valuesForData($data);
        $this->assertSame(['Etude DEMO'], array_column($fromData['values'], 'study'));
        $this->assertSame(['Prise de commande DEMO'], array_column($fromData['values'], 'value'));
        $this->assertStringContainsString('forcetab=', $fromData['values'][0]['url'], 'Ouvre l\'atelier 1.');
        $this->assertSame(0, $fromData['hidden']);
        $this->assertNotSame('', (new BusinessDataEbiosValue())->getTabNameForItem($data));

        // Les deux fiches gardent la trace du lien.
        $this->assertGreaterThan(0, countElementsInTable('glpi_logs', [
            'itemtype' => BusinessData::class, 'items_id' => $data->getID(),
            'itemtype_link' => BusinessDataEbiosValue::class,
        ]));
        $this->assertGreaterThan(0, countElementsInTable('glpi_logs', [
            'itemtype' => EbiosStudy::class, 'items_id' => $studyId,
            'itemtype_link' => BusinessDataEbiosValue::class,
        ]));

        // L'atelier 1 montre la donnée et propose les autres.
        ob_start();
        $this->assertTrue(EbiosStudy::displayTabContentForItem($this->study($studyId), 1));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Fichier clients DEMO', $html);
        $this->assertStringContainsString('plugin_grcmanager_ebiosvalues_id', $html);
    }

    private function study(int $id): EbiosStudy
    {
        $study = new EbiosStudy();
        $this->assertTrue($study->getFromDB($id));

        return $study;
    }

    public function testRemovingTheValueTheStudyOrTheDataRemovesTheLink(): void
    {
        $data = $this->data();
        [$studyId, $valueId] = $this->studyWithValue();
        $this->link((int) $data->getID(), $valueId);
        $this->assertTrue((new EbiosValue())->delete(['id' => $valueId], true));
        $this->assertSame(0, countElementsInTable(BusinessDataEbiosValue::getTable(), [
            BusinessDataEbiosValue::DATA_FIELD => $data->getID(),
        ]));

        [, $otherValue] = $this->studyWithValue();
        $this->link((int) $data->getID(), $otherValue);
        $this->assertTrue($data->delete(['id' => $data->getID()], true));
        $this->assertSame(0, countElementsInTable(BusinessDataEbiosValue::getTable(), [
            BusinessDataEbiosValue::VALUE_FIELD => $otherValue,
        ]));
        $this->assertTrue((new EbiosStudy())->getFromDB($studyId), 'L\'étude reste.');
    }

    public function testOtherEntityDataIsNeitherNamedNorLinkable(): void
    {
        $other = $this->createTestEntity(0, 'Donnees DEMO B ' . random_int(1000, 9999));
        $dataB = $this->data(['name' => 'Donnee DEMO B', 'entities_id' => $other]);
        [, $valueId] = $this->studyWithValue();
        $this->assertGreaterThan(0, $this->link((int) $dataB->getID(), $valueId));

        $_SESSION['glpiactiveentities'] = array_values(array_diff($_SESSION['glpiactiveentities'], [$other]));
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($_SESSION['glpiactiveentities']);

        $byValue = BusinessDataEbiosValue::dataForValues([$valueId]);
        $this->assertSame([], $byValue[$valueId]['data'], 'Donnée de B jamais nommée.');
        $this->assertSame(1, $byValue[$valueId]['hidden']);
        $this->assertNotContains('Donnee DEMO B', BusinessDataEbiosValue::dataChoices());
        $this->assertFalse(BusinessDataEbiosValue::canManage((int) $dataB->getID(), $valueId));
    }

    public function testEbiosTabRequiresBothRights(): void
    {
        $data = $this->data();
        foreach ([EbiosStudy::RIGHTNAME, BusinessData::RIGHTNAME] as $right) {
            $saved = $_SESSION['glpiactiveprofile'][$right] ?? 0;
            $_SESSION['glpiactiveprofile'][$right] = 0;
            try {
                $this->assertSame('', (new BusinessDataEbiosValue())->getTabNameForItem($data), $right);
                ob_start();
                $shown = BusinessDataEbiosValue::displayTabContentForItem($data);
                $this->assertSame('', (string) ob_get_clean());
                $this->assertFalse($shown);
            } finally {
                $_SESSION['glpiactiveprofile'][$right] = $saved;
            }
        }
    }

    public function testProcessingActivityLinksFromBothSidesAndSuggestsPersonalData(): void
    {
        $data = $this->data();
        $activityId = (int) (new ProcessingActivity())->add(['name' => 'Paie DEMO', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $activityId);
        $this->assertContains(BusinessData::class, ProcessingActivity::getLinkableItemtypes());

        // Depuis la donnée.
        $dataId = (int) $data->getID();
        $this->assertTrue(ProcessingActivity::setItemLink($activityId, BusinessData::class, $dataId, true));
        $this->assertSame([$activityId], array_column(ProcessingActivity::getForItem($data), 'id'));
        // Visible depuis le traitement.
        $visible = ProcessingActivity::getVisibleLinks($activityId)['visible'];
        $this->assertSame([BusinessData::class], array_column($visible, 'itemtype'));
        $this->assertFalse(
            ProcessingActivity::setItemLink($activityId, 'Computer', 1, true),
            'Type hors de la liste fermée refusé.'
        );

        // Donnée non marquée « données personnelles » : l'onglet propose de la marquer.
        ob_start();
        $this->assertTrue(ProcessingActivity::displayTabContentForItem($data));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('name="is_personal_data"', $html);
        $this->assertStringContainsString('name="unlink_item"', $html);
        // Sans le droit de modifier la donnée : le constat reste, sans le bouton.
        $saved = $_SESSION['glpiactiveprofile'][BusinessData::RIGHTNAME];
        $_SESSION['glpiactiveprofile'][BusinessData::RIGHTNAME] = READ;
        try {
            ob_start();
            ProcessingActivity::displayTabContentForItem($data);
            $this->assertStringNotContainsString('name="is_personal_data"', (string) ob_get_clean());
        } finally {
            $_SESSION['glpiactiveprofile'][BusinessData::RIGHTNAME] = $saved;
        }
        $this->assertTrue($data->update(['id' => $data->getID(), 'is_personal_data' => 1]));
        $data->getFromDB((int) $data->getID());
        ob_start();
        ProcessingActivity::displayTabContentForItem($data);
        $this->assertStringNotContainsString('name="is_personal_data"', (string) ob_get_clean());

        // Depuis le traitement, la même fiche liste la donnée parmi ses éléments à choisir.
        $this->assertTrue(ProcessingActivity::setItemLink($activityId, BusinessData::class, $dataId, false));
        $this->assertSame([], ProcessingActivity::getForItem($data));
        $activity = new ProcessingActivity();
        $activity->getFromDB($activityId);
        $field = ProcessingActivity::linkedFieldName(BusinessData::class);
        $this->assertTrue($activity->update(['id' => $activityId, $field => [(int) $data->getID()]]));
        $this->assertSame([$activityId], array_column(ProcessingActivity::getForItem($data), 'id'));

        // Donnée supprimée définitivement : plus citée par le registre.
        $this->assertTrue($data->delete(['id' => $data->getID()], true));
        $this->assertSame([], ProcessingActivity::getLinks($activityId));
    }

    public function testDataOfAnotherEntityCannotBeLinkedToAProcessingActivity(): void
    {
        $other = $this->createTestEntity(0, 'Donnees DEMO RGPD ' . random_int(1000, 9999));
        $dataB = $this->data(['name' => 'Donnee DEMO RGPD B', 'entities_id' => $other]);
        $activityId = (int) (new ProcessingActivity())->add(['name' => 'Paie DEMO A', 'entities_id' => 0]);

        $_SESSION['glpiactiveentities'] = array_values(array_diff($_SESSION['glpiactiveentities'], [$other]));
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($_SESSION['glpiactiveentities']);

        $this->assertFalse(
            ProcessingActivity::setItemLink($activityId, BusinessData::class, (int) $dataB->getID(), true)
        );
        $this->assertSame([], ProcessingActivity::getLinks($activityId));
    }
}
