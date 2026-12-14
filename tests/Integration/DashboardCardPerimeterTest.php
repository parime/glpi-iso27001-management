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
use GlpiPlugin\Grcmanager\Services\Dashboard\DashboardCardService as Cards;

/**
 * Issue #1513 (couverture) : cartes du tableau de bord GLPI (formations, politiques, revues de
 * direction, obligations, preuves à renouveler, objectifs). Chaque chiffre est exact et ne compte
 * que les éléments des entités de la session : une filiale ne voit pas les chiffres d'une autre.
 * Les taux de formation et les cartes des politiques comptaient toutes les entités (corrigé ici).
 * Aucune assertion sur un libellé traduit : seuls les nombres et les clés de répartition comptent.
 */
final class DashboardCardPerimeterTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    private int $north = 0;

    private int $south = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $this->north = $this->createTestEntity(0, 'PHPU-1513-NORTH-01');
        $this->south = $this->createTestEntity(0, 'PHPU-1513-SOUTH-01');
        // Profil limité à la filiale Nord.
        $_SESSION['glpiactive_entity'] = $this->north;
        $_SESSION['glpiactiveentities'] = [$this->north];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->north]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
        // Éléments déjà présents à la racine et visibles des sous-entités (instance de test, CI) :
        // rendus locaux à la racine le temps du test (transaction annulée) pour des chiffres exacts.
        global $DB;
        $tables = ['trainings', 'policies', 'complianceobligations', 'managementreviews', 'objectives', 'evidences'];
        foreach ($tables as $t) {
            if ($DB->fieldExists('glpi_plugin_grcmanager_' . $t, 'is_recursive')) {
                $DB->update('glpi_plugin_grcmanager_' . $t, ['is_recursive' => 0], ['entities_id' => 0]);
            }
        }
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        EntityPerimeter::reset();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function insert(string $table, array $fields): int
    {
        global $DB;

        $DB->insert('glpi_plugin_grcmanager_' . $table, $fields);

        return (int) $DB->insertId();
    }

    /**
     * @param list<array{0: string, 1: string}> $participations [completion, assessment]
     */
    private function training(int $entityId, array $participations): void
    {
        $trainingId = $this->insert('trainings', [
            'title' => 'PHPU-1513-TRN-' . $entityId, 'entities_id' => $entityId, 'is_recursive' => 0,
        ]);
        foreach ($participations as $index => [$completion, $assessment]) {
            $this->insert('trainings_users', [
                'plugin_grcmanager_trainings_id' => $trainingId,
                'users_id'                       => 100000 + $index,
                'completion_status'              => $completion,
                'assessment_result'              => $assessment,
            ]);
        }
    }

    /**
     * @param array<string, mixed> $card
     * @return array<string, int>
     */
    private static function split(array $card): array
    {
        return array_column($card['data'], 'number', 'label');
    }

    public function testTrainingRatesOnlyCountTheTrainingsOfTheSession(): void
    {
        // Nord : 3 participations retenues sur 4 (une dispense), 2 terminées -> 67 %.
        $this->training($this->north, [
            ['completed', 'passed'], ['completed', 'failed'], ['in_progress', 'not_applicable'],
            ['exempted', 'not_applicable'],
        ]);
        // Sud, hors session : uniquement des échecs, qui ne doivent pas peser sur le taux du Nord.
        $this->training($this->south, [
            ['in_progress', 'failed'], ['in_progress', 'failed'], ['in_progress', 'failed'],
        ]);

        $this->assertSame(67, Cards::trainingCompletionRate()['number']);
        $pass = Cards::trainingPassRate();
        $this->assertContains($pass['number'], [0, 50], 'taux réel ou masqué sous le seuil de répondants');
        $this->assertNotSame(20, $pass['number'], 'les échecs du Sud ne comptent pas');
        $this->assertSame('PHPU-1513-LABEL', Cards::trainingCompletionRate(['label' => 'PHPU-1513-LABEL'])['label']);

        // Aucune participation dans le périmètre : 0, sans division par zéro.
        $_SESSION['glpiactiveentities'] = [$this->south + 1000000];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->south + 1000000]);
        EntityPerimeter::reset();
        $this->assertSame(0, Cards::trainingCompletionRate()['number']);
        $this->assertSame(0, Cards::trainingPassRate()['number']);
    }

    public function testPolicyCardsOnlyCountThePoliciesOfTheSession(): void
    {
        $soon = date('Y-m-d', strtotime('+10 days'));
        $later = date('Y-m-d', strtotime('+90 days'));
        foreach (
            [
                [$this->north, 'approved', $soon], [$this->north, 'draft', $later],
                [$this->north, 'archived', $soon], [$this->south, 'approved', $soon],
                [$this->south, 'approved', $soon],
            ] as $i => [$entity, $status, $review]
        ) {
            $this->insert('policies', [
                'title' => 'PHPU-1513-POL-' . $i, 'entities_id' => $entity, 'is_recursive' => 0,
                'status' => $status, 'next_review_date' => $review,
            ]);
        }

        // Revue dans 30 jours, archivée exclue, Sud exclu.
        $this->assertSame(1, Cards::policiesPendingReviewCount()['number']);
        $this->assertSame(
            ['draft' => 1, 'approved' => 1, 'archived' => 1],
            self::split(Cards::policiesByStatus())
        );
    }

    public function testObligationAndReviewCardsOnlyCountTheSession(): void
    {
        $past = date('Y-m-d', strtotime('-3 days'));
        foreach (
            [
                [$this->north, 'legal', 'non_compliant', $past], [$this->north, 'contractual', 'compliant', null],
                [$this->north, 'legal', 'partially_compliant', $past], [$this->south, 'legal', 'non_compliant', $past],
            ] as $i => [$entity, $type, $status, $review]
        ) {
            $this->insert('complianceobligations', [
                'title' => 'PHPU-1513-OBL-' . $i, 'entities_id' => $entity, 'type' => $type,
                'compliance_status' => $status, 'review_date' => $review,
            ]);
        }
        foreach ([[$this->north, 'planned'], [$this->north, 'completed'], [$this->south, 'planned']] as $i => $row) {
            $this->insert('managementreviews', [
                'title' => 'PHPU-1513-MR-' . $i, 'entities_id' => $row[0], 'status' => $row[1],
            ]);
        }
        foreach ([[$this->north, 'at_risk'], [$this->north, 'achieved'], [$this->south, 'missed']] as $i => $row) {
            $this->insert('objectives', [
                'title' => 'PHPU-1513-OBJ-' . $i, 'entities_id' => $row[0], 'status' => $row[1],
            ]);
        }

        $this->assertSame(1, Cards::obligationsNonCompliantCount()['number']);
        $this->assertSame(2, Cards::obligationsPendingReviewCount()['number']);
        $this->assertSame(
            ['legal' => 2, 'regulatory' => 0, 'contractual' => 1],
            self::split(Cards::obligationsByType())
        );
        $this->assertSame(
            ['compliant' => 1, 'partially_compliant' => 1, 'non_compliant' => 1, 'not_assessed' => 0],
            self::split(Cards::obligationsByComplianceStatus())
        );
        $this->assertSame(['planned' => 1, 'completed' => 1], self::split(Cards::managementReviewsByStatus()));
        $objectives = self::split(Cards::objectivesByStatus());
        $this->assertSame(1, $objectives['at_risk']);
        $this->assertSame(1, $objectives['achieved']);
        $this->assertSame(0, $objectives['missed'], 'objectif du Sud non compté');
    }

    public function testEvidenceToRenewCountsExpiredAndSoonExpiringEvidenceOfTheSession(): void
    {
        foreach (
            [
                [$this->north, date('Y-m-d', strtotime('-1 day'))], [$this->north, date('Y-m-d', strtotime('+5 days'))],
                [$this->north, date('Y-m-d', strtotime('+400 days'))], [$this->north, null],
                [$this->south, date('Y-m-d', strtotime('-1 day'))],
            ] as $i => [$entity, $validUntil]
        ) {
            $this->insert('evidences', [
                'itemtype' => 'PHPU1513', 'items_id' => $i + 1, 'entities_id' => $entity, 'valid_until' => $validUntil,
            ]);
        }

        $card = Cards::evidencesToRenewCount();
        $this->assertSame(2, $card['number']);
        $this->assertStringEndsWith('/plugins/grcmanager/front/evidence.php', $card['url']);
    }
}
