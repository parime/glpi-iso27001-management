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

use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\SubProcessor;
use GlpiPlugin\Grcmanager\TransferAssessment;
use Supplier;

/**
 * Issue #1513 (couverture) : évaluations des transferts hors de l'Union (TIA, mesure A.5.34).
 * Évaluation née dans l'entité de son traitement, préremplissage depuis un sous-traitant ultérieur
 * (pays de stockage hors EEE), fiche liée invisible jamais nommée, onglets et choix limités aux
 * entités de la session, valeurs de recherche échappées. Aucune assertion sur un libellé traduit.
 */
final class TransferAssessmentScreensTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        EntityPerimeter::reset();
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        EntityPerimeter::reset();
        unset($_SESSION['MESSAGE_AFTER_REDIRECT']);
        parent::tearDown();
    }

    private function restrictTo(int $entityId): void
    {
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityId]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
    }

    private function activity(int $entityId, string $name): ProcessingActivity
    {
        $activity = new ProcessingActivity();
        $id = (int) $activity->add([
            'name' => $name, 'entities_id' => $entityId, 'transfers_outside_eu' => 1,
            'transfer_safeguards' => 'scc', 'transfer_countries' => 'IN',
        ]);
        $this->assertGreaterThan(0, $id);
        $activity->getFromDB($id);

        return $activity;
    }

    public function testAnAssessmentIsBornInTheEntityOfItsActivity(): void
    {
        $north = $this->createTestEntity(0, 'PHPU-1513-TIA-NORTH');
        EntityPerimeter::reset();
        $activity = $this->activity($north, 'PHPU-1513-TIA-ACT-N');

        $id = (int) (new TransferAssessment())->add([
            'name' => 'PHPU-1513-TIA-01', 'destination_country' => 'IN',
            TransferAssessment::ACTIVITY_FK => $activity->getID(),
        ]);
        $this->assertGreaterThan(0, $id);
        $tia = TransferAssessment::getById($id);
        $this->assertSame($north, (int) $tia->fields['entities_id']);
        $this->assertSame((int) \Session::getLoginUserID(), (int) $tia->fields['users_id']);

        // L'évaluateur ne se change pas par le formulaire.
        $this->assertTrue($tia->update(['id' => $id, 'users_id' => 999]));
        $this->assertSame((int) \Session::getLoginUserID(), (int) TransferAssessment::getById($id)->fields['users_id']);
    }

    public function testThePresetFromASubProcessorTakesTheThirdCountryOfStorage(): void
    {
        $supplierId = (int) (new Supplier())->add(['name' => 'PHPU-1513-TIA-SUP', 'entities_id' => 0]);
        $subId = (int) (new SubProcessor())->add([
            'name' => 'PHPU-1513-TIA-SUB', 'suppliers_id' => $supplierId, 'entities_id' => 0,
            'processing_country' => 'FR', 'storage_country' => 'IN',
        ]);
        $this->assertGreaterThan(0, $subId);
        $activity = $this->activity(0, 'PHPU-1513-TIA-ACT-0');

        $preset = TransferAssessment::preset([
            TransferAssessment::SUBPROCESSOR_FK => $subId,
            TransferAssessment::ACTIVITY_FK     => $activity->getID(),
        ]);
        $this->assertSame($subId, $preset[TransferAssessment::SUBPROCESSOR_FK]);
        $this->assertSame($supplierId, $preset['suppliers_id']);
        $this->assertSame('IN', $preset['destination_country']);
        $this->assertSame($activity->getID(), $preset[TransferAssessment::ACTIVITY_FK]);
        $this->assertStringContainsString('PHPU-1513-TIA-SUB', $preset['name']);

        // Fiches inexistantes : rien n'est prérempli.
        $this->assertSame([], TransferAssessment::preset([
            TransferAssessment::SUBPROCESSOR_FK => 99999999, TransferAssessment::ACTIVITY_FK => 99999999,
            'suppliers_id' => 99999999,
        ]));
        $this->assertArrayHasKey($subId, TransferAssessment::subProcessorChoices());
        $this->assertArrayHasKey($activity->getID(), TransferAssessment::activityChoices());

        // Formulaire de création prérempli.
        ob_start();
        (new TransferAssessment())->showForm(0, [TransferAssessment::SUBPROCESSOR_FK => $subId]);
        $this->assertStringContainsString('PHPU-1513-TIA-SUB', (string) ob_get_clean());
    }

    public function testChoicesAndTabsStayWithinTheSessionEntitiesAndHiddenLinksAreNotNamed(): void
    {
        $north = $this->createTestEntity(0, 'PHPU-1513-TIA-N2');
        $south = $this->createTestEntity(0, 'PHPU-1513-TIA-S2');
        EntityPerimeter::reset();
        $northActivity = $this->activity($north, 'PHPU-1513-TIA-HIDDEN');
        $southActivity = $this->activity($south, 'PHPU-1513-TIA-SEEN');
        $tiaId = (int) (new TransferAssessment())->add([
            'name' => 'PHPU-1513-TIA-S', 'destination_country' => 'IN', 'entities_id' => $south,
            TransferAssessment::ACTIVITY_FK => $southActivity->getID(),
        ]);
        $this->assertGreaterThan(0, $tiaId);

        $this->restrictTo($south);
        $choices = TransferAssessment::activityChoices();
        $this->assertArrayHasKey($southActivity->getID(), $choices);
        $this->assertArrayNotHasKey($northActivity->getID(), $choices);
        $this->assertSame([], TransferAssessment::preset([TransferAssessment::ACTIVITY_FK => $northActivity->getID()]));

        // Évaluation liée (en base) à un traitement que la session ne voit plus : lien gardé, nom tu.
        global $DB;
        $DB->update(TransferAssessment::getTable(), [TransferAssessment::ACTIVITY_FK => $northActivity->getID()], [
            'id' => $tiaId,
        ]);
        ob_start();
        (new TransferAssessment())->showForm($tiaId);
        $form = (string) ob_get_clean();
        $this->assertStringNotContainsString('PHPU-1513-TIA-HIDDEN', $form);
        $this->assertStringContainsString('PHPU-1513-TIA-S', $form);
        $report = TransferAssessment::getById($tiaId)->renderReport();
        $this->assertStringNotContainsString('PHPU-1513-TIA-HIDDEN', $report);

        // Onglet du traitement : visible avec le droit, fermé sans.
        $this->assertNotSame('', (new TransferAssessment())->getTabNameForItem($southActivity));
        ob_start();
        $this->assertTrue(TransferAssessment::displayTabContentForItem($southActivity));
        ob_end_clean();
        $this->assertSame('', (new TransferAssessment())->getTabNameForItem(new Supplier()));
        $_SESSION['glpiactiveprofile'][TransferAssessment::$rightname] = 0;
        $this->assertSame('', (new TransferAssessment())->getTabNameForItem($southActivity));
        $this->assertFalse(TransferAssessment::displayTabContentForItem($southActivity));
        $this->assertNull(TransferAssessment::evidence('A.5.34'));
    }

    public function testSearchValuesAndTheOverviewPage(): void
    {
        $this->activity(0, 'PHPU-1513-TIA-FLAG');
        $this->assertSame(
            '',
            TransferAssessment::getSpecificValueToDisplay('transfer_tool', ['transfer_tool' => 'zz'])
        );
        $this->assertSame(
            htmlescape(TransferAssessment::getTools()['scc']),
            TransferAssessment::getSpecificValueToDisplay('transfer_tool', ['transfer_tool' => 'scc'])
        );
        $this->assertSame(
            htmlescape(TransferAssessment::countryName('IN')),
            TransferAssessment::getSpecificValueToDisplay('destination_country', ['destination_country' => 'IN'])
        );
        $this->assertNotSame(
            '',
            TransferAssessment::getSpecificValueToDisplay('conclusion', ['conclusion' => 'bogus'])
        );
        foreach (['destination_country', 'transfer_tool', 'conclusion', 'access_risk'] as $field) {
            $this->assertStringContainsString('<select', TransferAssessment::getSpecificValueToSelect($field, 'x'));
        }

        ob_start();
        TransferAssessment::showOverview();
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('PHPU-1513-TIA-FLAG', $html, 'traitement hors UE sans évaluation signalé');
    }
}
