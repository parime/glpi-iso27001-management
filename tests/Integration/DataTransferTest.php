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

use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\Services\Privacy\TransferRules;
use GlpiPlugin\Grcmanager\SubProcessor;
use GlpiPlugin\Grcmanager\SupplierSecurityTab;
use GlpiPlugin\Grcmanager\TransferAssessment;
use Supplier;

/**
 * Issue #615 : sous-traitants ultérieurs d'un fournisseur et évaluations des transferts hors EEE,
 * sur des données fictives. Indépendant de la langue : seuls les codes, les clés d'alerte et les
 * valeurs enregistrées sont comparés.
 */
final class DataTransferTest extends GrcmanagerIntegrationTestCase
{
    private function supplier(string $name): int
    {
        $id = (int) (new Supplier())->add(['name' => $name, 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function sub(array $fields): int
    {
        return (int) (new SubProcessor())->add($fields + ['entities_id' => 0]);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function assessment(array $fields): int
    {
        return (int) (new TransferAssessment())->add($fields + ['entities_id' => 0]);
    }

    /**
     * @return list<string>
     */
    private function flaggedActivities(): array
    {
        return array_column(TransferAssessment::overview('2026-06-01')['activities'], 'name');
    }

    public function testRefusesIncompleteInput(): void
    {
        $supplierId = $this->supplier('PHPUNIT-615-SUPPLIER-0');
        $this->assertSame(0, $this->sub(['name' => ' ', 'suppliers_id' => $supplierId]));
        $this->assertSame(0, $this->sub(['name' => 'PHPUNIT-615-SUB-0', 'suppliers_id' => 99999999]));
        $this->assertSame(0, $this->assessment(['name' => 'PHPUNIT-615-TIA-0', 'destination_country' => 'ZZ']));
        $this->assertSame(0, $this->assessment([
            'name' => 'PHPUNIT-615-TIA-0', 'destination_country' => 'IN',
            'plugin_grcmanager_processingactivities_id' => 99999999,
        ]));
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    public function testChainCountriesAndSubProcessorAlerts(): void
    {
        $supplierId = $this->supplier('PHPUNIT-615-SUPPLIER-1');
        $hostId = $this->sub([
            'name' => 'PHPUNIT-615-HOST', 'suppliers_id' => $supplierId, 'processing_country' => 'fr',
            'storage_country' => 'DE', 'decision' => 'accepted', 'authorization_type' => 'bogus',
        ]);
        $this->assertGreaterThan(0, $hostId);
        $supportId = $this->sub([
            'name' => 'PHPUNIT-615-SUPPORT', 'suppliers_id' => $supplierId, 'processing_country' => 'IN',
            'storage_country' => 'IN', 'decision' => 'accepted', 'notification_date' => '2026-01-15',
            'plugin_grcmanager_subprocessors_id' => $hostId,
        ]);
        $this->assertGreaterThan(0, $supportId);

        $host = new SubProcessor();
        $this->assertTrue($host->getFromDB($hostId));
        $this->assertSame('FR', $host->fields['processing_country']);
        $this->assertSame('general', $host->fields['authorization_type']);
        // Une boucle dans la chaîne est refusée : le rang supérieur retombe à 0.
        $this->assertTrue($host->update(['id' => $hostId, 'plugin_grcmanager_subprocessors_id' => $supportId]));
        $this->assertTrue($host->getFromDB($hostId));
        $this->assertSame(0, (int) $host->fields['plugin_grcmanager_subprocessors_id']);

        $rows = SubProcessor::viewRows($supplierId);
        $this->assertSame([$hostId, $supportId], array_column($rows, 'id'));
        $this->assertSame([1, 2], array_column($rows, 'tier'));
        $this->assertSame([], array_column($rows[0]['alerts'], 'key'));
        $this->assertSame([TransferRules::ALERT_SUBPROCESSOR_UNASSESSED], array_column($rows[1]['alerts'], 'key'));
        $this->assertSame(TransferRules::ZONE_THIRD, $rows[1]['storage']['zone']);
        $this->assertNotSame('', $rows[1]['assess_url']);

        // L'onglet Sécurité du fournisseur porte la section des sous-traitants ultérieurs.
        $this->assertTrue(SupplierSecurityTab::canView());

        // Une évaluation conclue lève l'alerte du sous-traitant ultérieur et reprend son fournisseur.
        $tiaId = $this->assessment([
            'name' => 'PHPUNIT-615-TIA-1', 'destination_country' => 'IN', 'transfer_tool' => 'scc',
            'scc_module' => 'p2p', 'assessment_date' => '2026-03-01', 'conclusion' => 'acceptable_with_measures',
            'plugin_grcmanager_subprocessors_id' => $supportId, 'users_id' => 999,
        ]);
        $this->assertGreaterThan(0, $tiaId);
        $tia = new TransferAssessment();
        $this->assertTrue($tia->getFromDB($tiaId));
        $this->assertSame($supplierId, (int) $tia->fields['suppliers_id']);
        $this->assertSame('2027-03-01', $tia->fields['next_review_date']);
        $this->assertSame(2, (int) $tia->fields['users_id']);
        $this->assertSame('p2p', $tia->fields['scc_module']);
        $this->assertSame([$supportId], TransferAssessment::assessedSubProcessors([$hostId, $supportId]));
        $this->assertSame([], SubProcessor::viewRows($supplierId)[1]['alerts']);

        // Un autre outil que les clauses types efface le module.
        $this->assertTrue($tia->update(['id' => $tiaId, 'transfer_tool' => 'bcr']));
        $this->assertTrue($tia->getFromDB($tiaId));
        $this->assertSame('', $tia->fields['scc_module']);

        // Le rapport PDF se construit (HTML), sans erreur.
        $this->assertStringContainsString('PHPUNIT-615-TIA-1', $tia->renderReport());
    }

    public function testActivityDeclaringATransferWithoutAssessmentIsFlagged(): void
    {
        $activityId = (int) (new ProcessingActivity())->add([
            'name' => 'PHPUNIT-615-ACTIVITY', 'entities_id' => 0, 'transfers_outside_eu' => 1,
            'transfer_safeguards' => 'scc', 'transfer_countries' => 'IN',
        ]);
        $this->assertGreaterThan(0, $activityId);
        $activity = new ProcessingActivity();
        $this->assertTrue($activity->getFromDB($activityId));

        $data = TransferAssessment::tabData($activity, '2026-06-01');
        $this->assertSame([TransferRules::ALERT_ACTIVITY_UNASSESSED], array_column($data['alerts'], 'key'));
        $this->assertContains('PHPUNIT-615-ACTIVITY', $this->flaggedActivities());

        $tiaId = $this->assessment([
            'name' => 'PHPUNIT-615-TIA-2', 'destination_country' => 'IN',
            'plugin_grcmanager_processingactivities_id' => $activityId, 'next_review_date' => '2026-01-01',
        ]);
        $this->assertGreaterThan(0, $tiaId);
        $data = TransferAssessment::tabData($activity, '2026-06-01');
        $this->assertSame([], $data['alerts']);
        $this->assertSame(
            [TransferRules::ALERT_NO_BASIS, TransferRules::ALERT_REVIEW_OVERDUE],
            array_column($data['assessments'][0]['alerts'], 'key')
        );
        $this->assertNotContains('PHPUNIT-615-ACTIVITY', $this->flaggedActivities());

        $evidence = TransferAssessment::evidence('A.5.34');
        $this->assertIsArray($evidence);
        $this->assertGreaterThanOrEqual(1, $evidence['assessments']);
        $this->assertNull(TransferAssessment::evidence('A.8.5'));
    }
}
