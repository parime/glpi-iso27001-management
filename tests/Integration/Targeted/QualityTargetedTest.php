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

namespace GlpiPlugin\Grcmanager\Tests\Integration\Targeted;

use GlpiPlugin\Grcmanager\CalibrationPlan;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Quality\CalibrationRules;
use GlpiPlugin\Grcmanager\Services\Quality\SupplierQualityRules;
use GlpiPlugin\Grcmanager\StandardRights;
use GlpiPlugin\Grcmanager\SupplierQualityEvaluation;
use GlpiPlugin\Grcmanager\Tests\Integration\GrcmanagerIntegrationTestCase;
use Peripheral;
use Supplier;

/**
 * Issue #1692 : objets qualité (ISO 9001) que le balayage des formulaires laisse de côté, parce
 * qu'ils s'enregistrent par une méthode dédiée et s'affichent dans un onglet d'un objet de GLPI :
 * plan d'étalonnage (savePlan) et évaluation qualité des fournisseurs. Pour chacun : un élément
 * valide, l'onglet qui l'affiche, puis une règle métier. Données fictives, dates fixes, aucun
 * libellé comparé.
 */
final class QualityTargetedTest extends GrcmanagerIntegrationTestCase
{
    use TargetedHelpers;

    private function grantQuality(): void
    {
        $_SESSION['glpiactiveprofile'] = [
            SectionRights::QUALITY     => ALLSTANDARDRIGHT,
            StandardRights::ISO9001    => READ,
            StandardRights::ISO27001   => READ,
            SectionRights::IMPROVEMENT => ALLSTANDARDRIGHT,
            Peripheral::$rightname     => ALLSTANDARDRIGHT,
            Supplier::$rightname       => ALLSTANDARDRIGHT,
            'document'                 => ALLSTANDARDRIGHT,
        ] + $_SESSION['glpiactiveprofile'];
    }

    /** Sortie de l'onglet d'un objet de GLPI. */
    private function tab(callable $display): string
    {
        ob_start();
        try {
            $this->assertTrue($display());
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }

    public function testCalibrationPlanSavedOnTheAssetThenBoundedAndRecordsNotInTheFuture(): void
    {
        $this->freezeClock((int) strtotime('2026-03-10 09:00:00'));
        $this->grantQuality();
        $entity = $this->createTestEntity(0, 'PHPUnit 1692 qualite ' . mt_rand());
        $asset = new Peripheral();
        $assetId = $this->create($asset, ['name' => 'PHPUnit 1692 balance', 'entities_id' => $entity]);

        // Élément valide : un plan par matériel, dans l'entité du matériel.
        $planId = CalibrationPlan::savePlan($asset, [
            'periodicity_months' => 6, 'alert_days' => 15, 'next_due_date' => '2026-09-01',
            'comment' => 'PHPUnit 1692 plan',
        ]);
        $this->assertGreaterThan(0, $planId);
        $plan = CalibrationPlan::forAsset(Peripheral::class, $assetId);
        $this->assertNotNull($plan);
        $this->assertSame($planId, (int) $plan->getID());
        $this->assertSame($entity, (int) $plan->fields['entities_id'], 'The plan follows the asset entity');
        $this->assertSame('2026-09-01', $plan->fields['next_due_date']);

        // Onglet du matériel : formulaire du plan, rattaché au matériel.
        $html = $this->tab(static fn () => CalibrationPlan::displayTabContentForItem($asset));
        $this->assertStringContainsString('<form', $html);
        $this->assertStringContainsString('name="items_id" value="' . $assetId . '"', $html);

        // Règle : un seul plan par matériel, périodicité et préavis bornés.
        $again = CalibrationPlan::savePlan($asset, ['periodicity_months' => 9999, 'alert_days' => 9999]);
        $this->assertSame($planId, $again, 'Saving again updates the same plan');
        $this->assertTrue($plan->getFromDB($planId));
        $this->assertSame(CalibrationRules::MAX_PERIODICITY, (int) $plan->fields['periodicity_months']);
        $this->assertSame(CalibrationRules::MAX_ALERT_DAYS, (int) $plan->fields['alert_days']);
        CalibrationPlan::savePlan($asset, ['periodicity_months' => 0, 'alert_days' => -5]);
        $this->assertTrue($plan->getFromDB($planId));
        $this->assertSame(CalibrationRules::DEFAULT_PERIODICITY, (int) $plan->fields['periodicity_months']);
        $this->assertSame(0, (int) $plan->fields['alert_days']);

        // Règle : un étalonnage daté du futur est refusé avec un message.
        $before = $this->errorCount();
        $this->assertSame(0, CalibrationPlan::addRecord($plan, ['calibration_date' => '2026-03-11']));
        $this->assertGreaterThan($before, $this->errorCount());
        $this->assertSame([], CalibrationPlan::records($planId));
        $this->assertGreaterThan(0, CalibrationPlan::addRecord($plan, [
            'calibration_date' => '2026-03-10', 'result' => CalibrationRules::RESULT_CONFORMING,
        ]));
        $this->assertCount(1, CalibrationPlan::records($planId));
    }

    public function testSupplierEvaluationShownOnTheSupplierAndJustifiedUnlessApproved(): void
    {
        $this->freezeClock((int) strtotime('2026-03-10 09:00:00'));
        $this->grantQuality();
        $supplier = new Supplier();
        $supplierId = $this->create($supplier, ['name' => 'PHPUnit 1692 fournisseur', 'entities_id' => 0]);

        // Élément valide : score calculé, réévaluation à un an par défaut.
        $id = SupplierQualityEvaluation::evaluate($supplier, [
            'evaluation_date' => '2026-03-01', 'kind' => SupplierQualityRules::KIND_SELECTION,
            'criteria' => ['conformity' => 4, 'delivery' => 4, 'quality_system' => 4],
            'decision' => SupplierQualityRules::DECISION_APPROVED,
        ]);
        $this->assertGreaterThan(0, $id);
        $evaluation = new SupplierQualityEvaluation();
        $this->assertTrue($evaluation->getFromDB($id));
        $this->assertSame($supplierId, (int) $evaluation->fields['suppliers_id']);
        $this->assertSame(100, (int) $evaluation->fields['score']);
        $this->assertSame('2027-03-01', $evaluation->fields['next_review_date']);

        // Onglet « Qualité » du fournisseur : l'évaluation et le formulaire de saisie.
        $html = $this->tab(static fn () => SupplierQualityEvaluation::displayTabContentForItem($supplier));
        $this->assertStringContainsString('<form', $html);
        $this->assertSame($id, (int) SupplierQualityEvaluation::tabData($supplier)['last']['id']);

        // Règle : une décision autre qu'« approuvé » exige ses conditions ou son motif.
        $before = $this->errorCount();
        $refused = SupplierQualityEvaluation::evaluate($supplier, [
            'evaluation_date' => '2026-03-05', 'criteria' => ['conformity' => 1],
            'decision' => SupplierQualityRules::DECISION_REJECTED, 'justification' => '  ',
        ]);
        $this->assertSame(0, $refused);
        $this->assertGreaterThan($before, $this->errorCount());

        // Règle : la réévaluation suit l'évaluation, et l'évaluation n'est pas datée du futur.
        $before = $this->errorCount();
        $this->assertSame(0, SupplierQualityEvaluation::evaluate($supplier, [
            'evaluation_date' => '2026-03-05', 'criteria' => ['conformity' => 3],
            'decision' => SupplierQualityRules::DECISION_APPROVED, 'next_review_date' => '2026-03-01',
        ]));
        $this->assertSame(0, SupplierQualityEvaluation::evaluate($supplier, [
            'evaluation_date' => '2026-04-01', 'criteria' => ['conformity' => 3],
            'decision' => SupplierQualityRules::DECISION_APPROVED,
        ]));
        $this->assertGreaterThanOrEqual($before + 2, $this->errorCount());
        $this->assertCount(1, SupplierQualityEvaluation::forSupplier($supplierId));
    }
}
