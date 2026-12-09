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

    /**
     * Issue #1383 : l'onglet « Usages » montre la section EBIOS RM avec les deux droits (continuité et
     * registres sensibles), la section RGPD avec le droit RGPD, et disparaît sans aucune des deux.
     */
    public function testUsagesTabShowsEachSectionWithItsOwnRight(): void
    {
        $data = $this->data();
        $cases = [
            // droits retirés => onglet affiché, section EBIOS, section RGPD
            [[BusinessData::RIGHTNAME], false, false, false],
            [[EbiosStudy::RIGHTNAME], true, false, true],
            [[ProcessingActivity::RIGHTNAME], true, true, false],
            [[EbiosStudy::RIGHTNAME, ProcessingActivity::RIGHTNAME], false, false, false],
        ];
        foreach ($cases as [$rights, $tab, $ebios, $gdpr]) {
            $saved = [];
            foreach ($rights as $right) {
                $saved[$right] = $_SESSION['glpiactiveprofile'][$right] ?? 0;
                $_SESSION['glpiactiveprofile'][$right] = 0;
            }
            $label = implode(', ', $rights);
            try {
                $name = (new BusinessDataEbiosValue())->getTabNameForItem($data);
                $this->assertSame($tab, $name !== '', $label);
                ob_start();
                $shown = BusinessDataEbiosValue::displayTabContentForItem($data);
                $html = (string) ob_get_clean();
                $this->assertSame($tab, $shown, $label);
                $this->assertSame($ebios, str_contains($html, 'grc-usages-ebios'), $label);
                $this->assertSame($gdpr, str_contains($html, 'grc-usages-gdpr'), $label);
            } finally {
                foreach ($saved as $right => $value) {
                    $_SESSION['glpiactiveprofile'][$right] = $value;
                }
            }
        }
    }

    /**
     * Issue #1383 : 7 onglets au plus sur la fiche ; le registre des traitements n'a plus d'onglet à
     * lui, ses actions (relier, délier, marquer comme données personnelles) sont dans « Usages ».
     */
    public function testDataFormHasAtMostSevenTabsAndUsagesKeepsTheActions(): void
    {
        $data = $this->data();
        $tabs = $data->defineTabs();
        $this->assertLessThanOrEqual(7, count($tabs), implode(' | ', array_keys($tabs)));
        $this->assertArrayHasKey(BusinessDataEbiosValue::class . '$1', $tabs);
        $this->assertSame('', (new ProcessingActivity())->getTabNameForItem($data));

        $activityId = (int) (new ProcessingActivity())->add(['name' => 'Paie DEMO usages', 'entities_id' => 0]);
        $dataId = (int) $data->getID();
        $this->assertTrue(ProcessingActivity::setItemLink($activityId, BusinessData::class, $dataId, true));
        [, $valueId] = $this->studyWithValue();
        $this->link((int) $data->getID(), $valueId);

        ob_start();
        $this->assertTrue(BusinessDataEbiosValue::displayTabContentForItem($data));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Etude DEMO', $html);
        $this->assertStringContainsString('Paie DEMO usages', $html);
        $this->assertStringContainsString('name="unlink_item"', $html);
        $this->assertStringContainsString('name="is_personal_data"', $html);
        $this->assertStringContainsString('processingactivity.form.php', $html, 'Mêmes envois POST qu\'avant.');

        // L'ancien onglet reste servi (liens enregistrés) : même contenu RGPD.
        ob_start();
        $this->assertTrue(ProcessingActivity::displayTabContentForItem($data));
        $this->assertStringContainsString('Paie DEMO usages', (string) ob_get_clean());
    }

    /**
     * Issue #1383 : le rapport PDF de l'étude cite, pour chaque valeur métier, ses données métier
     * (nom, classification, données personnelles) ; sans droit de lecture sur la continuité, ou pour
     * une donnée d'une autre entité, la donnée est seulement comptée.
     */
    public function testStudyReportListsBusinessDataWithTheReaderRights(): void
    {
        $data = $this->data([
            'name' => 'Fichier paie DEMO PDF', 'confidentiality' => 'high', 'is_personal_data' => 1,
        ]);
        $other = $this->createTestEntity(0, 'Donnees DEMO PDF ' . random_int(1000, 9999));
        $dataB = $this->data(['name' => 'Donnee DEMO PDF B', 'entities_id' => $other]);
        [$studyId, $valueId] = $this->studyWithValue();
        $this->link((int) $data->getID(), $valueId);
        $this->link((int) $dataB->getID(), $valueId);

        $report = BusinessDataEbiosValue::reportDataForValues([$valueId]);
        $this->assertSame(
            ['Donnee DEMO PDF B', 'Fichier paie DEMO PDF'],
            array_column($report[$valueId]['data'], 'name')
        );
        $html = $this->study($studyId)->renderReport();
        $this->assertStringContainsString('Fichier paie DEMO PDF', $html);
        $this->assertStringContainsString('Prise de commande DEMO', $html);

        // Autre entité hors de la session : comptée, jamais nommée.
        $_SESSION['glpiactiveentities'] = array_values(array_diff($_SESSION['glpiactiveentities'], [$other]));
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($_SESSION['glpiactiveentities']);
        $report = BusinessDataEbiosValue::reportDataForValues([$valueId]);
        $this->assertSame(['Fichier paie DEMO PDF'], array_column($report[$valueId]['data'], 'name'));
        $this->assertTrue($report[$valueId]['data'][0]['personal']);
        $this->assertSame(1, $report[$valueId]['hidden']);
        $html = $this->study($studyId)->renderReport(1);
        $this->assertStringContainsString('Fichier paie DEMO PDF', $html);
        $this->assertStringNotContainsString('Donnee DEMO PDF B', $html);

        // Sans droit de lecture sur la continuité : rien n'est nommé, les deux sont comptées.
        $saved = $_SESSION['glpiactiveprofile'][BusinessData::RIGHTNAME];
        $_SESSION['glpiactiveprofile'][BusinessData::RIGHTNAME] = 0;
        try {
            $report = BusinessDataEbiosValue::reportDataForValues([$valueId]);
            $this->assertSame([], $report[$valueId]['data']);
            $this->assertSame(2, $report[$valueId]['hidden']);
            $html = $this->study($studyId)->renderReport();
            $this->assertStringNotContainsString('Fichier paie DEMO PDF', $html);
            $this->assertStringContainsString('Prise de commande DEMO', $html);
        } finally {
            $_SESSION['glpiactiveprofile'][BusinessData::RIGHTNAME] = $saved;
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
