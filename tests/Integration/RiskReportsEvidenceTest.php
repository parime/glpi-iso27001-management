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

use Document;
use Document_Item;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\GapStockReport;
use GlpiPlugin\Grcmanager\Install\RiskCommitteeTables;
use GlpiPlugin\Grcmanager\IsmsRequirement;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskCommitteeReport;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\Services\Risk\OverdueTreatmentActionService;
use GlpiPlugin\Grcmanager\Services\Risk\ReviewReminderService;
use GlpiPlugin\Grcmanager\Services\Risk\RiskCommitteeRules;

/**
 * Issue #1513 : rapports et rappels qui servent de preuves devant un auditeur ISO/IEC 27001 :
 * instantané trimestriel du comité des risques (un par entité et par trimestre, comparé au trimestre
 * précédent, rapport PDF), archivage du PDF du stock d'écarts comme preuve des exigences 10.1 et
 * 10.2 (refusé sans droit de modification), rappels des revues de risques et des actions de
 * traitement en retard (risques clos et actions terminées exclus). Données fictives.
 */
final class RiskReportsEvidenceTest extends GrcmanagerIntegrationTestCase
{
    /** @var list<int> */
    private array $documents = [];

    protected function tearDown(): void
    {
        // Fichiers des PDF archivés : la transaction annule les lignes, pas les fichiers.
        foreach ($this->documents as $id) {
            $document = new Document();
            if ($document->getFromDB($id) && (string) $document->fields['filepath'] !== '') {
                $path = GLPI_DOC_DIR . '/' . $document->fields['filepath'];
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        parent::tearDown();
    }

    private function risk(int $entity, string $title, array $extra = []): int
    {
        $id = (int) (new Risk())->add($extra + [
            'title' => $title, 'entities_id' => $entity, 'probability' => 'probable', 'impact' => 'critical',
            'status' => 'identified',
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    public function testQuarterlySnapshotIsKeptOncePerEntityAndComparedWithThePreviousQuarter(): void
    {
        $entity = $this->createTestEntity(0, 'PHPUnit comité des risques');
        $today = date('Y-m-d');
        $quarter = RiskCommitteeRules::quarterOf($today);
        $previousQuarter = RiskCommitteeRules::previousQuarter($quarter);
        $previousDate = (string) RiskCommitteeRules::bounds($previousQuarter)['end'];

        $this->risk($entity, 'PHPUnit risque du trimestre précédent');
        RiskCommitteeReport::snapshot($entity, $previousDate);
        $this->risk($entity, 'PHPUnit risque du trimestre');
        $this->risk($entity, 'PHPUnit risque clos', ['treatment' => 'accept', 'status' => 'closed']);
        RiskCommitteeReport::snapshot($entity, $today);
        RiskCommitteeReport::snapshot($entity, $today);

        $this->assertSame(1, countElementsInTable(
            RiskCommitteeTables::SNAPSHOTS,
            ['entities_id' => $entity, 'quarter' => $quarter]
        ), 'instantané remplacé, jamais dupliqué');
        $stored = RiskCommitteeReport::storedSnapshot($entity, $quarter);
        $this->assertNotNull($stored);
        $this->assertSame($today, $stored['date']);
        $this->assertSame(2, $stored['data']['risks']['open'], 'risque clos exclu');
        $this->assertSame(2, $stored['data']['risks']['by_level']['critical']);
        $previous = RiskCommitteeReport::storedSnapshot($entity, $previousQuarter);
        $this->assertSame(1, $previous['data']['risks']['open']);
        $this->assertNull(RiskCommitteeReport::storedSnapshot($entity, '1999-Q1'));
        $this->assertSame([$quarter, $previousQuarter], array_keys(RiskCommitteeReport::quarters($entity, $today)));

        $report = RiskCommitteeReport::report($entity, $quarter, $today);
        $this->assertTrue($report['is_live']);
        $this->assertTrue($report['has_previous']);
        $this->assertSame(2, $report['risks']['open']['value']);
        $this->assertEqualsWithDelta(1.0, (float) $report['risks']['open']['delta'], 0.001);
        $this->assertSame('up', $report['risks']['open']['trend']);
        // Rapport d'un trimestre passé : l'instantané enregistré, pas les données du jour.
        $past = RiskCommitteeReport::report($entity, $previousQuarter, $today);
        $this->assertFalse($past['is_live']);
        $this->assertTrue($past['has_current']);
        $this->assertFalse($past['links']);

        $pdf = RiskCommitteeReport::renderPdf($report);
        $this->assertStringStartsWith('%PDF', $pdf);

        // La tâche planifiée met à jour toutes les entités qui ont des risques, celle-ci comprise.
        $this->assertGreaterThanOrEqual(1, RiskCommitteeReport::snapshotAll($today));
        $this->assertSame(2, RiskCommitteeReport::storedSnapshot($entity, $quarter)['data']['risks']['open']);
    }

    public function testGapBacklogPdfIsArchivedAsRestrictedEvidenceOnlyWithTheUpdateRight(): void
    {
        $this->assertGreaterThan(0, (int) (new Nonconformity())->add([
            'title' => 'PHPUNIT-1513-ECART', 'finding_type' => 'nonconformity', 'severity' => 'major',
            'status' => 'open', 'entities_id' => 0,
        ]));
        $filters = GapStockReport::filters([]);
        $documentsBefore = countElementsInTable(Document::getTable());

        $saved = $_SESSION['glpiactiveprofile'][GapStockReport::RIGHTNAME];
        $_SESSION['glpiactiveprofile'][GapStockReport::RIGHTNAME] = READ;
        try {
            $this->assertFalse(GapStockReport::canArchive());
            $this->assertSame(0, GapStockReport::archive($filters));
        } finally {
            $_SESSION['glpiactiveprofile'][GapStockReport::RIGHTNAME] = $saved;
        }
        $this->assertSame($documentsBefore, countElementsInTable(Document::getTable()));

        $_SESSION['MESSAGE_AFTER_REDIRECT'] = ['phpunit' => ['message gardé']];
        $documentId = GapStockReport::archive($filters);
        $this->assertGreaterThan(0, $documentId);
        $this->documents[] = $documentId;
        $this->assertSame(['phpunit' => ['message gardé']], $_SESSION['MESSAGE_AFTER_REDIRECT']);

        $document = Document::getById($documentId);
        $this->assertSame('application/pdf', (string) $document->fields['mime']);
        $this->assertSame(0, (int) $document->fields['is_recursive']);
        $linked = [];
        foreach (
            (new Document_Item())->find(['documents_id' => $documentId, 'itemtype' => IsmsRequirement::class]) as $row
        ) {
            $requirement = IsmsRequirement::getById((int) $row['items_id']);
            $linked[] = (string) $requirement->fields['code'];
        }
        sort($linked);
        $this->assertSame(['10.1', '10.2'], $linked);
        $this->assertSame(1, countElementsInTable(AuditLog::getTable(), [
            'action' => 'export', 'itemtype' => GapStockReport::class, 'items_id' => $documentId,
        ]));
    }

    public function testReviewRemindersSkipClosedRisksAndFarReviewDates(): void
    {
        $baseline = (new ReviewReminderService())->notify()->getDue();
        $this->risk(0, 'PHPUnit revue proche', ['review_date' => date('Y-m-d', strtotime('+10 days'))]);
        $this->risk(0, 'PHPUnit revue dépassée', ['review_date' => date('Y-m-d', strtotime('-3 days'))]);
        $this->risk(0, 'PHPUnit revue lointaine', ['review_date' => date('Y-m-d', strtotime('+90 days'))]);
        $this->risk(0, 'PHPUnit revue d\'un risque clos', [
            'review_date' => date('Y-m-d', strtotime('-3 days')), 'treatment' => 'accept', 'status' => 'closed',
        ]);
        $this->risk(0, 'PHPUnit sans revue');

        $result = (new ReviewReminderService())->notify();
        $this->assertSame($baseline + 2, $result->getDue());
        $this->assertLessThanOrEqual($result->getDue(), $result->getNotified());
    }

    public function testOverdueTreatmentActionsSkipDoneAndFutureActions(): void
    {
        $baseline = (new OverdueTreatmentActionService())->notify()->getDue();
        $riskId = $this->risk(0, 'PHPUnit plan en retard', ['treatment' => 'mitigate']);
        $actions = [
            ['PHPUnit action en retard', '-5 days', 'planned'],
            ['PHPUnit action en cours en retard', '-1 day', 'in_progress'],
            ['PHPUnit action terminée', '-5 days', 'done'],
            ['PHPUnit action à venir', '+5 days', 'planned'],
        ];
        foreach ($actions as [$description, $offset, $status]) {
            $this->assertGreaterThan(0, (int) (new RiskTreatmentAction())->add([
                'plugin_grcmanager_risks_id' => $riskId, 'description' => $description,
                'due_date' => date('Y-m-d', strtotime($offset)), 'status' => $status,
            ]));
        }

        $result = (new OverdueTreatmentActionService())->notify();
        $this->assertSame($baseline + 2, $result->getDue());
        $this->assertLessThanOrEqual($result->getDue(), $result->getNotified());
    }
}
