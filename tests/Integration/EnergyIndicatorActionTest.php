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

use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\EnergyAction;
use GlpiPlugin\Grcmanager\EnergyIndicator;
use GlpiPlugin\Grcmanager\EnergyUse;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Objective;
use GlpiPlugin\Grcmanager\ObjectiveMeasurement;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyActionRules as ActionRules;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalIndicatorRules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;
use Location;

/**
 * Issue #1812 : indicateurs de performance énergétique (6.4, 6.5, 9.1.1) et plans d'action énergie
 * (6.2, 10.2). Mesures (prochaine mesure, cible atteinte, valeur précédente, objectif lié), période de
 * référence vérifiée, usage prérempli depuis l'adresse, statut et date de réalisation des actions,
 * gains vérifiés, compteurs, non-conformités rattachées à ISO 50001, objectif supprimé oublié. Données
 * fictives ; aucun libellé comparé.
 */
final class EnergyIndicatorActionTest extends GrcmanagerIntegrationTestCase
{
    private const NOW = '2026-03-10 09:00:00';

    /** @var array<string, mixed> */
    private array $before = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->before = $_SESSION;
        ActiveStandards::reset();
        Sections::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO50001]));
        $this->allow([]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $this->freezeClock((int) strtotime(self::NOW));
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->before;
        parent::tearDown();
        ActiveStandards::reset();
        ItemStandard::reset();
        Sections::reset();
    }

    /** @param array<string, int> $changes */
    private function allow(array $changes): void
    {
        $_SESSION['glpiactiveprofile'] = array_merge($_SESSION['glpiactiveprofile'], [
            SectionRights::ENERGY       => ALLSTANDARDRIGHT,
            SectionRights::IMPROVEMENT  => ALLSTANDARDRIGHT,
            StandardRights::ISO50001    => READ,
            StandardRights::ISO27001    => READ,
            Location::$rightname        => ALLSTANDARDRIGHT,
        ], $changes);
    }

    /** @param array<string, mixed> $input */
    private function indicator(array $input = []): EnergyIndicator
    {
        $item = new EnergyIndicator();
        $id = (int) $item->add(array_merge(['name' => 'Electricite salle fictive 1812', 'entities_id' => 0], $input));
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    /** @param array<string, mixed> $input */
    private function action(array $input = []): EnergyAction
    {
        $item = new EnergyAction();
        $id = (int) $item->add(array_merge(['name' => 'Allee froide fictive 1812', 'entities_id' => 0], $input));
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    public function testIndicatorMeasurementRules(): void
    {
        $item = new EnergyIndicator();
        $this->assertFalse($item->add(['name' => ' ', 'entities_id' => 0]));
        $this->assertFalse($item->add(['name' => 'IPE fictif', 'last_value' => '12']));
        $this->assertFalse($item->add([
            'name' => 'IPE fictif', 'baseline_start' => '2025-12-31', 'baseline_end' => '2025-01-01',
        ]));
        $this->assertFalse($item->add(['name' => 'IPE fictif', 'baseline_end' => '2026-12-31']));
        $this->assertFalse($item->add(['name' => 'IPE fictif', EnergyUse::FK => 99999999]));

        $indicator = $this->indicator([
            'measure_months' => '40', 'direction' => 'odd', 'baseline_value' => '1000',
            'baseline_start' => '2025-01-01', 'baseline_end' => '2025-12-31', 'target_value' => '900',
            'target_date' => '2026-12-31', 'unit' => 'MWh',
        ]);
        $id = (int) $indicator->getID();
        $this->assertSame(Rules::MAX_MONTHS, (int) $indicator->fields['measure_months']);
        $this->assertSame(Rules::DIRECTION_DECREASE, $indicator->fields['direction']);
        $this->assertNull($indicator->fields['next_measure_date']);

        $this->assertTrue($indicator->update([
            'id' => $id, 'measure_months' => 3, 'last_value' => '950', 'last_measure_date' => '2026-01-15',
            'target_reached' => 1, 'next_measure_date' => '2030-01-01', 'previous_value' => 1,
        ]));
        $this->assertTrue($indicator->getFromDB($id));
        $this->assertSame('2026-04-15', $indicator->fields['next_measure_date']);
        $this->assertSame(0, (int) $indicator->fields['target_reached']);
        $this->assertNull($indicator->fields['previous_value']);

        $this->assertTrue($indicator->update([
            'id' => $id, 'last_value' => '880', 'last_measure_date' => '2026-03-01',
        ]));
        $this->assertTrue($indicator->getFromDB($id));
        $this->assertEqualsWithDelta(950.0, (float) $indicator->fields['previous_value'], 0.001);
        $this->assertSame(1, (int) $indicator->fields['target_reached']);

        ob_start();
        $indicator->showForm($id);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('-12 %', $html, 'Écart à la référence : 880 pour 1 000.');
        $this->assertStringContainsString('bg-green-subtle', $html);
        $this->assertStringContainsString('energyaction.form.php', $html);
    }

    public function testIndicatorFeedsTheObjectiveAndUseIsPreset(): void
    {
        $use = new EnergyUse();
        $useId = (int) $use->add(['name' => 'Chauffage fictif 1812', 'entities_id' => 0, 'locations_id' => 0]);
        $this->assertGreaterThan(0, $useId);
        ob_start();
        (new EnergyIndicator())->showForm(-1, [EnergyUse::FK => $useId]);
        $this->assertStringContainsString('Chauffage fictif 1812', (string) ob_get_clean());

        $objectiveId = (int) (new Objective())->add([
            'title' => 'Objectif energie fictif 1812', 'entities_id' => 0, 'is_recursive' => 0, 'target_value' => 900,
        ]);
        ItemStandard::set(Objective::class, $objectiveId, [StandardRules::ISO50001]);
        $indicator = $this->indicator([
            EnergyIndicator::OBJECTIVE_FK => $objectiveId, 'last_value' => '990', 'last_measure_date' => '2026-01-31',
        ]);
        $this->assertCount(1, ObjectiveMeasurement::getMeasurements($objectiveId));
        $action = $this->action([EnergyAction::OBJECTIVE_FK => $objectiveId]);

        $this->assertTrue((new Objective())->delete(['id' => $objectiveId], true));
        $this->assertTrue($indicator->getFromDB((int) $indicator->getID()));
        $this->assertSame(0, (int) $indicator->fields[EnergyIndicator::OBJECTIVE_FK]);
        $this->assertTrue($action->getFromDB((int) $action->getID()));
        $this->assertSame(0, (int) $action->fields[EnergyAction::OBJECTIVE_FK]);
    }

    public function testActionStatusDoneDateAndSavings(): void
    {
        $this->assertFalse((new EnergyAction())->add(['name' => '', 'entities_id' => 0]));
        $this->assertFalse((new EnergyAction())->add(['name' => 'Action fictive', 'expected_savings' => '-3']));

        $action = $this->action(['status' => 'odd', 'due_date' => '2026-03-01', 'expected_savings' => '12 000']);
        $id = (int) $action->getID();
        $this->assertSame(TreatmentPlanRules::STATUS_PLANNED, $action->fields['status']);
        $this->assertNull($action->fields['done_date']);
        $this->assertSame(ActionRules::STATE_OVERDUE, ActionRules::state($action->fields, '2026-03-10'));

        $this->assertTrue($action->update(['id' => $id, 'status' => TreatmentPlanRules::STATUS_DONE]));
        $this->assertTrue($action->getFromDB($id));
        $this->assertSame('2026-03-10', $action->fields['done_date'], 'Date de réalisation posée.');
        $this->assertSame(ActionRules::STATE_DONE_TO_VERIFY, ActionRules::state($action->fields, '2026-03-10'));

        $this->assertTrue($action->update(['id' => $id, 'verified_savings' => '10 500']));
        $this->assertTrue($action->getFromDB($id));
        $this->assertSame('2026-03-10', $action->fields['done_date'], 'Gardée tant que l\'action est faite.');
        $this->assertSame(ActionRules::STATE_VERIFIED, ActionRules::state($action->fields, '2026-03-10'));

        $this->assertTrue($action->update(['id' => $id, 'status' => TreatmentPlanRules::STATUS_IN_PROGRESS]));
        $this->assertTrue($action->getFromDB($id));
        $this->assertNull($action->fields['done_date']);

        // Prérempli depuis un indicateur : l'usage de l'indicateur suit.
        $useId = (int) (new EnergyUse())->add(['name' => 'Eclairage fictif 1812', 'entities_id' => 0]);
        $indicator = $this->indicator([EnergyUse::FK => $useId]);
        ob_start();
        (new EnergyAction())->showForm(-1, [EnergyIndicator::FK => (int) $indicator->getID()]);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Eclairage fictif 1812', $html);
        $this->assertStringContainsString('Electricite salle fictive 1812', $html);
    }

    public function testCountersAndNonconformities(): void
    {
        $entityA = $this->createTestEntity(0, 'PHPUnit 1812 IPE A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1812 IPE B ' . bin2hex(random_bytes(3)));
        $missed = $this->indicator([
            'entities_id' => $entityA, 'target_value' => '50', 'baseline_value' => '60',
            'last_value' => '70', 'last_measure_date' => '2026-03-01', 'unit' => 'MWh',
        ]);
        $this->indicator(['entities_id' => $entityA, 'last_value' => '3', 'last_measure_date' => '2025-06-01']);
        $this->indicator(['entities_id' => $entityA]);
        $this->indicator(['entities_id' => $entityB]);
        $late = $this->action(['entities_id' => $entityA, 'due_date' => '2026-01-01', 'expected_savings' => 100]);
        $this->action(['entities_id' => $entityA, 'status' => 'done', 'verified_savings' => 40]);
        $this->action(['entities_id' => $entityA, 'status' => 'done']);
        $this->action(['entities_id' => $entityB, 'due_date' => '2026-01-01']);

        $_SESSION['glpiactiveentities'] = [$entityA];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityA]);
        $_SESSION['glpiactive_entity'] = $entityA;
        $this->assertSame(
            ['total' => 3, 'never' => 1, 'overdue' => 1, 'off_target' => 1, 'no_baseline' => 2],
            EnergyIndicator::indicators()
        );
        $this->assertSame(
            ['open' => 1, 'overdue' => 1, 'to_verify' => 1, 'expected_kwh' => 100.0, 'verified_kwh' => 40.0],
            EnergyAction::indicators()
        );
        $this->assertSame(1, EnergyAction::overdueCard()['number']);
        $this->assertSame(2, EnergyIndicator::measuresDueCard()['number']);
        ob_start();
        EnergyIndicator::showOverview();
        EnergyAction::showOverview();
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-energy-indicators', $html);
        $this->assertStringContainsString('grc-energy-actions', $html);

        foreach ([[$missed, EnergyIndicator::CLAUSE], [$late, EnergyAction::CLAUSE]] as [$item, $clause]) {
            $ncId = $item->createNonconformity();
            $this->assertGreaterThan(0, $ncId);
            $this->assertSame([StandardRules::ISO50001], ItemStandard::of(Nonconformity::class, $ncId));
            $nc = new Nonconformity();
            $this->assertTrue($nc->getFromDB($ncId));
            $this->assertSame($clause, $nc->fields['requirement_reference']);
            $this->assertSame(0, $item->createNonconformity());
        }
    }

    public function testSearchOptions(): void
    {
        foreach ([new EnergyIndicator(), new EnergyAction()] as $item) {
            $ids = array_column($item->rawSearchOptions(), 'id');
            $this->assertSame(count($ids), count(array_unique($ids)), $item::class);
            $this->assertContains(80, $ids);
        }
        $this->assertStringContainsString(
            'bg-red-subtle',
            EnergyIndicator::getSpecificValueToDisplay('target_reached', ['target_reached' => 0])
        );
        $this->assertSame('', EnergyIndicator::getSpecificValueToDisplay('target_reached', ''));
        $this->assertStringContainsString('bg-green-subtle', EnergyAction::getSpecificValueToDisplay('status', 'done'));
        $this->assertCount(3, EnergyAction::statusLabels());
    }
}
