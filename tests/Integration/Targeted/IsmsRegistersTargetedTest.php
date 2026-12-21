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

use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\IsmsRequirement;
use GlpiPlugin\Grcmanager\ManagementReview;
use GlpiPlugin\Grcmanager\ManagementReviewAction;
use GlpiPlugin\Grcmanager\Objective;
use GlpiPlugin\Grcmanager\ObjectiveMeasurement;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\Services\Clause\IsmsClauseCatalog;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLifecycle;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules;
use GlpiPlugin\Grcmanager\Tests\Integration\GrcmanagerIntegrationTestCase;

/**
 * Issue #1685 : registres ISO 27001 que le balayage des formulaires laisse de côté (colonnes
 * obligatoires, lignes rattachées à un parent). Pour chacun : un élément valide, son formulaire
 * enregistré, et une règle métier (entité, champ obligatoire, parent exigé, statut). Données
 * fictives, dates fixes, aucun libellé comparé.
 */
final class IsmsRegistersTargetedTest extends GrcmanagerIntegrationTestCase
{
    use TargetedHelpers;

    public function testRiskEntityAndTreatmentPlanBeforeClosing(): void
    {
        $outside = $this->entityOutsideSession();
        $this->assertRefused(
            static fn () => (new Risk())->add([
                'title' => 'PHPUnit 1685 risque hors session', 'entities_id' => $outside,
            ]),
            'Risk outside the session entities'
        );

        $risk = new Risk();
        $riskId = $this->create($risk, [
            'title' => 'PHPUnit 1685 risque', 'entities_id' => 0, 'probability' => 3, 'impact' => 4,
            'treatment' => TreatmentPlanRules::TREATMENTS_REQUIRING_A_PLAN[0],
        ]);
        $this->assertSavedFormRenders($risk);
        $this->assertRefused(
            static fn () => $risk->update(['id' => $riskId, 'status' => 'closed']),
            'A mitigated risk is not closed without a treatment action'
        );

        // Action de traitement : un risque réel est exigé, l'action suit son entité.
        $this->assertRefused(
            static fn () => (new RiskTreatmentAction())->add(['description' => 'PHPUnit 1685 action orpheline']),
            'Treatment action without a risk'
        );
        $action = new RiskTreatmentAction();
        $actionId = $this->create($action, [
            'description' => 'PHPUnit 1685 action', 'plugin_grcmanager_risks_id' => $riskId,
            'status' => 'phpunit-unknown', 'due_date' => '2026-06-30',
        ]);
        $this->assertSame(TreatmentPlanRules::DEFAULT_STATUS, $action->fields['status'], 'Unknown status normalised');
        $this->assertSame((int) $risk->fields['entities_id'], (int) $action->fields['entities_id']);
        $this->assertTrue($action->update(['id' => $actionId, 'status' => TreatmentPlanRules::STATUS_DONE]));
        $this->assertTrue($action->getFromDB($actionId));
        $this->assertNotEmpty($action->fields['completion_date'], 'Completion date stamped when done');

        $this->assertTrue($risk->update(['id' => $riskId, 'status' => 'closed']), 'Closed once a plan exists');
    }

    public function testControlJustificationWhenNotApplicable(): void
    {
        global $DB;

        $row = $DB->request(['SELECT' => 'id', 'FROM' => Control::getTable(), 'LIMIT' => 1])->current();
        $this->assertNotNull($row, 'The Annex A catalogue is installed');
        $control = new Control();
        $this->assertTrue($control->getFromDB((int) $row['id']));
        $this->assertSavedFormRenders($control);

        $this->assertRefused(
            static fn () => $control->update([
                'id' => $control->getID(), 'applicability' => 'no', 'justification' => ' ',
            ]),
            'A control that does not apply needs a justification'
        );
        $this->assertTrue($control->update([
            'id' => $control->getID(), 'applicability' => 'no', 'justification' => 'PHPUnit 1685 hors périmètre',
        ]));
        $code = (string) $control->fields['code'];
        $control->update(['id' => $control->getID(), 'code' => 'PHPU.1685']);
        $this->assertTrue($control->getFromDB((int) $row['id']));
        $this->assertSame($code, (string) $control->fields['code'], 'The code of a control never changes');
    }

    public function testPolicyApprovalNeedsADate(): void
    {
        $policy = new Policy();
        $this->assertRefused(
            static fn () => (new Policy())->add([
                'title' => 'PHPUnit 1685 politique', 'status' => PolicyLifecycle::STATUS_APPROVED,
            ]),
            'An approved policy needs its approval date'
        );
        $id = $this->create($policy, [
            'title' => 'PHPUnit 1685 politique', 'status' => PolicyLifecycle::STATUS_DRAFT, 'entities_id' => 5,
        ]);
        $this->assertSame(0, (int) $policy->fields['entities_id'], 'A policy always belongs to the root entity');
        $this->assertSavedFormRenders($policy);
        $this->assertTrue($policy->update([
            'id' => $id, 'status' => PolicyLifecycle::STATUS_APPROVED, 'approval_date' => '2026-03-02',
        ]));
        $this->assertTrue($policy->getFromDB($id));
        $this->assertSame(PolicyLifecycle::STATUS_APPROVED, $policy->fields['status']);
    }

    public function testObjectiveMeasurementsFollowTheTarget(): void
    {
        $outside = $this->entityOutsideSession();
        $this->assertRefused(
            static fn () => (new Objective())->add(['title' => 'PHPUnit 1685 hors session', 'entities_id' => $outside]),
            'Objective outside the session entities'
        );
        $objective = new Objective();
        $objectiveId = $this->create($objective, [
            'title' => 'PHPUnit 1685 objectif', 'entities_id' => 0, 'target_value' => 95,
        ]);
        $this->assertSavedFormRenders($objective);

        $this->assertRefused(
            static fn () => (new ObjectiveMeasurement())->add(['plugin_grcmanager_objectives_id' => 0, 'value' => 1]),
            'Measurement without an objective'
        );
        $this->assertRefused(
            static fn () => (new ObjectiveMeasurement())->add([
                'plugin_grcmanager_objectives_id' => $objectiveId, 'comment' => 'PHPUnit 1685 sans valeur',
            ]),
            'A quantitative objective needs a numeric value'
        );
        $measurement = new ObjectiveMeasurement();
        $this->create($measurement, [
            'plugin_grcmanager_objectives_id' => $objectiveId, 'value' => '97.5', 'measurement_date' => '2026-03-31',
        ]);
        $this->assertSame(97.5, (float) $measurement->fields['value']);
        $this->assertSame('2026-03-31', substr((string) $measurement->fields['measurement_date'], 0, 10));
    }

    public function testManagementReviewActionNeedsAReviewAndADescription(): void
    {
        $review = new ManagementReview();
        $reviewId = $this->create($review, ['title' => 'PHPUnit 1685 revue', 'review_date' => '2026-02-10']);
        $this->assertSavedFormRenders($review);

        $this->assertRefused(
            static fn () => (new ManagementReviewAction())->add(['description' => 'PHPUnit 1685 action']),
            'Action without a management review'
        );
        $this->assertRefused(
            static fn () => (new ManagementReviewAction())->add([
                'plugin_grcmanager_managementreviews_id' => $reviewId, 'description' => '  ',
            ]),
            'Action without a description'
        );
        $action = new ManagementReviewAction();
        $actionId = $this->create($action, [
            'plugin_grcmanager_managementreviews_id' => $reviewId, 'description' => 'PHPUnit 1685 action',
            'due_date' => '',
        ]);
        $this->assertNull($action->fields['due_date'], 'An empty due date is stored as NULL');
        $this->assertTrue($action->update(['id' => $actionId, 'status' => TreatmentPlanRules::STATUS_DONE]));
        $this->assertTrue($action->getFromDB($actionId));
        $this->assertNotEmpty($action->fields['completion_date']);
    }

    public function testComplianceObligationStaysInTheSessionEntities(): void
    {
        $outside = $this->entityOutsideSession();
        $this->assertRefused(
            static fn () => (new ComplianceObligation())->add([
                'title' => 'PHPUnit 1685 obligation', 'entities_id' => $outside,
            ]),
            'Obligation outside the session entities'
        );
        $obligation = new ComplianceObligation();
        $this->create($obligation, ['title' => 'PHPUnit 1685 obligation', 'entities_id' => 0]);
        $this->assertSavedFormRenders($obligation);
    }

    public function testIsmsRequirementCatalogueIsFixed(): void
    {
        global $DB;

        $this->assertFalse(IsmsRequirement::canCreate(), 'The 30 sub-clauses are a fixed catalogue');
        $this->assertFalse(IsmsRequirement::canPurge());
        $row = $DB->request(['FROM' => IsmsRequirement::getTable(), 'WHERE' => ['code' => '4.3']])->current();
        $this->assertNotNull($row);
        $requirement = new IsmsRequirement();
        $this->assertTrue($requirement->getFromDB((int) $row['id']));
        $this->assertSavedFormRenders($requirement);

        $this->assertRefused(
            static fn () => $requirement->update(['id' => $row['id'], 'status' => 'phpunit-unknown']),
            'Unknown status'
        );
        $this->assertTrue($requirement->update([
            'id' => $row['id'], 'status' => IsmsClauseCatalog::STATUS_IN_PROGRESS, 'code' => '9.9',
        ]));
        $this->assertTrue($requirement->getFromDB((int) $row['id']));
        $this->assertSame('4.3', $requirement->fields['code'], 'The number of a sub-clause never changes');
        $this->assertSame(IsmsClauseCatalog::STATUS_IN_PROGRESS, $requirement->fields['status']);
    }
}
