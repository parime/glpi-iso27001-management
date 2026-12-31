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
use GlpiPlugin\Grcmanager\EnvironmentalAspect;
use GlpiPlugin\Grcmanager\EnvironmentalIndicator;
use GlpiPlugin\Grcmanager\Feature\EnvironmentalIndicatorFeature;
use GlpiPlugin\Grcmanager\Install\EnvironmentalIndicatorTables;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Objective;
use GlpiPlugin\Grcmanager\ObjectiveMeasurement;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalAspectRules as AspectRules;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalIndicatorRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;
use Location;

/**
 * Issue #1506 (lot 3) : indicateurs de performance environnementale (ISO 14001, 6.2 et 9.1.1). Mêmes
 * droits que la rubrique ; prochaine mesure et cible atteinte calculées ; erreurs de saisie ; valeur
 * précédente gardée ; nouvelle valeur ajoutée aux mesures de l'objectif lié (seulement si l'objectif
 * est modifiable) ; liens oubliés à la suppression d'un aspect ou d'un objectif ; non-conformité
 * rattachée à ISO 14001 ; compteurs limités aux entités. Données fictives ; aucun libellé comparé.
 */
final class EnvironmentalIndicatorTest extends GrcmanagerIntegrationTestCase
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
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO14001]));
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
            SectionRights::ENVIRONMENT  => ALLSTANDARDRIGHT,
            SectionRights::IMPROVEMENT  => ALLSTANDARDRIGHT,
            SectionRights::ORGANISATION => ALLSTANDARDRIGHT,
            StandardRights::ISO14001    => READ,
            StandardRights::ISO27001    => READ,
            Installer::CONTINUITY_RIGHT => ALLSTANDARDRIGHT,
            Location::$rightname        => ALLSTANDARDRIGHT,
        ], $changes);
    }

    /** @param array<string, mixed> $input */
    private function indicator(array $input = []): EnvironmentalIndicator
    {
        $item = new EnvironmentalIndicator();
        $id = (int) $item->add(array_merge(['name' => 'Electricite fictive 1506', 'entities_id' => 0], $input));
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    private function objectiveId(int $entity = 0): int
    {
        $id = (int) (new Objective())->add([
            'title' => 'Objectif energie fictif 1506', 'entities_id' => $entity, 'is_recursive' => 0,
            'target_value' => 100,
        ]);
        $this->assertGreaterThan(0, $id);
        ItemStandard::set(Objective::class, $id, [StandardRules::ISO14001]);

        return $id;
    }

    public function testRightsFollowTheEnvironmentSection(): void
    {
        $this->indicator();
        $this->assertTrue(EnvironmentalIndicator::canView());
        $this->assertArrayHasKey(
            'grcmanager_environmental_measures_due',
            EnvironmentalIndicatorFeature::dashboardCards()
        );
        $this->assertArrayHasKey('environmentalindicator', EnvironmentalIndicatorFeature::pageHelp());
        $this->assertArrayHasKey(
            EnvironmentalIndicator::class,
            EnvironmentalIndicatorFeature::menuPages()[EnvironmentalAspect::class]
        );
        $this->assertGreaterThanOrEqual(1, EnvironmentalIndicator::measuresDueCard()['number']);

        $this->allow([SectionRights::ENVIRONMENT => 0]);
        $this->assertFalse(EnvironmentalIndicator::canView());
        $this->assertSame([], EnvironmentalIndicatorFeature::dashboardCards());
        $this->assertSame('', EnvironmentalIndicator::measuresDueCard()['url']);
        $this->assertSame(0, EnvironmentalIndicator::indicators()['total']);

        $this->allow([StandardRights::ISO14001 => 0]);
        $this->assertFalse(EnvironmentalIndicator::canCreate());

        $this->allow([]);
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertFalse(EnvironmentalIndicator::canView());
    }

    public function testMeasurementRulesOnSave(): void
    {
        $item = new EnvironmentalIndicator();
        $this->assertFalse($item->add(['name' => '  ', 'entities_id' => 0]));
        $this->assertFalse($item->add([
            'name' => 'Eau fictive', 'last_value' => '12', 'last_measure_date' => '2026-03-11',
        ]), 'Mesure dans le futur.');
        $this->assertFalse($item->add(['name' => 'Eau fictive', 'last_value' => '12']));
        $this->assertFalse($item->add(['name' => 'Eau fictive', 'last_measure_date' => '2026-02-01']));
        $this->assertFalse($item->add(['name' => 'Eau fictive', 'target_value' => '1e13']));

        $indicator = $this->indicator([
            'measure_months' => '40', 'area' => 'odd', 'direction' => 'odd', 'target_value' => '100,5',
        ]);
        $this->assertSame(Rules::MAX_MONTHS, (int) $indicator->fields['measure_months']);
        $this->assertSame(Rules::AREA_OTHER, $indicator->fields['area']);
        $this->assertSame(Rules::DIRECTION_DECREASE, $indicator->fields['direction']);
        $this->assertEqualsWithDelta(100.5, (float) $indicator->fields['target_value'], 0.001);
        $this->assertNull($indicator->fields['next_measure_date'], 'Jamais mesuré.');
        $this->assertNull($indicator->fields['target_reached']);
        $this->assertGreaterThan(0, (int) $indicator->fields['users_id']);

        $id = (int) $indicator->getID();
        $this->assertTrue($indicator->update([
            'id' => $id, 'measure_months' => 3, 'last_value' => '120', 'last_measure_date' => '2026-01-15',
            'next_measure_date' => '2030-01-01', 'target_reached' => 1, 'previous_value' => 5, 'users_id' => 999999,
        ]));
        $this->assertTrue($indicator->getFromDB($id));
        $this->assertSame('2026-04-15', $indicator->fields['next_measure_date'], 'Calculée, jamais saisie.');
        $this->assertSame(0, (int) $indicator->fields['target_reached'], 'Baisse attendue : 120 > 100,5.');
        $this->assertNull($indicator->fields['previous_value'], 'Pas de valeur avant la première mesure.');
        $this->assertNotSame(999999, (int) $indicator->fields['users_id']);

        $this->assertTrue($indicator->update(['id' => $id, 'last_value' => '90', 'last_measure_date' => '2026-03-01']));
        $this->assertTrue($indicator->getFromDB($id));
        $this->assertEqualsWithDelta(120.0, (float) $indicator->fields['previous_value'], 0.001);
        $this->assertSame(1, (int) $indicator->fields['target_reached']);
        $this->assertSame(Rules::TREND_BETTER, Rules::trend($indicator->fields));

        // Un autre champ modifié ne déplace pas la valeur précédente.
        $this->assertTrue($indicator->update(['id' => $id, 'unit' => 'MWh']));
        $this->assertTrue($indicator->getFromDB($id));
        $this->assertEqualsWithDelta(120.0, (float) $indicator->fields['previous_value'], 0.001);

        ob_start();
        $indicator->showForm($id);
        (new EnvironmentalIndicator())->showForm(-1);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('ti-trending-up', $html);
        $this->assertStringContainsString('MWh', $html);
    }

    public function testNewValuesAreAddedToTheLinkedObjective(): void
    {
        $objectiveId = $this->objectiveId();
        $indicator = $this->indicator([
            EnvironmentalIndicator::OBJECTIVE_FK => $objectiveId, 'last_value' => '110',
            'last_measure_date' => '2026-01-31',
        ]);
        $id = (int) $indicator->getID();
        $this->assertCount(1, ObjectiveMeasurement::getMeasurements($objectiveId));
        $this->assertArrayHasKey($objectiveId, EnvironmentalIndicator::objectiveChoices());
        $this->assertSame(
            'Objectif energie fictif 1506',
            EnvironmentalIndicator::linkedObjective($objectiveId)['name'] ?? ''
        );

        $this->assertTrue($indicator->update(['id' => $id, 'comment' => 'Sans nouvelle valeur']));
        $this->assertCount(1, ObjectiveMeasurement::getMeasurements($objectiveId));

        $this->assertTrue($indicator->update([
            'id' => $id, 'last_value' => '95.5', 'last_measure_date' => '2026-02-28',
        ]));
        $measurements = ObjectiveMeasurement::getMeasurements($objectiveId);
        $this->assertCount(2, $measurements);
        $this->assertEqualsWithDelta(95.5, (float) $measurements[1]['value'], 0.001);
        $this->assertSame('2026-02-28', $measurements[1]['measurement_date']);

        // Sans le droit de modifier l'objectif : la valeur est gardée, l'objectif n'est pas touché.
        $this->allow([SectionRights::IMPROVEMENT => READ]);
        $this->assertTrue($indicator->update(['id' => $id, 'last_value' => '80', 'last_measure_date' => '2026-03-05']));
        $this->assertCount(2, ObjectiveMeasurement::getMeasurements($objectiveId));
        $this->allow([]);

        // Objectif illisible : ni proposé ni accepté.
        $this->allow([SectionRights::IMPROVEMENT => 0]);
        $this->assertSame([0], array_keys(EnvironmentalIndicator::objectiveChoices()));
        $this->assertFalse($indicator->update([
            'id' => $id, EnvironmentalIndicator::OBJECTIVE_FK => $objectiveId + 999999,
        ]));
        $this->allow([]);

        // Objectif supprimé : l'indicateur ne le cite plus.
        $this->assertTrue((new Objective())->delete(['id' => $objectiveId], true));
        $this->assertTrue($indicator->getFromDB($id));
        $this->assertSame(0, (int) $indicator->fields[EnvironmentalIndicator::OBJECTIVE_FK]);
    }

    public function testAspectIsPresetAndForgotten(): void
    {
        $aspectId = (int) (new EnvironmentalAspect())->add([
            'name' => 'Electricite salle fictive 1506', 'activity' => 'Hebergement fictif', 'entities_id' => 0,
            'aspect_category' => AspectRules::CATEGORY_ENERGY, 'severity' => 3, 'frequency' => 4,
        ]);
        $this->assertGreaterThan(0, $aspectId);
        $this->assertSame(Rules::AREA_ENERGY, EnvironmentalIndicator::areaForCategory(AspectRules::CATEGORY_ENERGY));
        $this->assertSame(
            Rules::AREA_EMISSIONS,
            EnvironmentalIndicator::areaForCategory(AspectRules::CATEGORY_TRANSPORT)
        );

        // La fiche de l'aspect significatif propose de le suivre avec un indicateur.
        $aspect = new EnvironmentalAspect();
        $this->assertTrue($aspect->getFromDB($aspectId));
        $this->assertSame(1, (int) $aspect->fields['is_significant']);
        ob_start();
        $aspect->showForm($aspectId);
        $this->assertStringContainsString('environmentalindicator.form.php', (string) ob_get_clean());

        ob_start();
        (new EnvironmentalIndicator())->showForm(-1, [EnvironmentalIndicator::ASPECT_FK => $aspectId]);
        $this->assertStringContainsString('Electricite salle fictive 1506', (string) ob_get_clean());

        $indicator = $this->indicator([EnvironmentalIndicator::ASPECT_FK => $aspectId]);
        $this->assertTrue($aspect->delete(['id' => $aspectId], true));
        $this->assertTrue($indicator->getFromDB((int) $indicator->getID()));
        $this->assertSame(0, (int) $indicator->fields[EnvironmentalIndicator::ASPECT_FK]);
    }

    public function testNonconformityAndCounters(): void
    {
        $entityA = $this->createTestEntity(0, 'PHPUnit 1506 indicateurs A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1506 indicateurs B ' . bin2hex(random_bytes(3)));
        $covered = (int) (new EnvironmentalAspect())->add([
            'name' => 'Dechets fictifs 1506', 'activity' => 'Renouvellement fictif', 'entities_id' => $entityA,
            'severity' => 3, 'frequency' => 3,
        ]);
        (new EnvironmentalAspect())->add([
            'name' => 'Eau fictive 1506', 'activity' => 'Sanitaires fictifs', 'entities_id' => $entityA,
            'severity' => 3, 'frequency' => 4,
        ]);
        $missed = $this->indicator([
            'entities_id' => $entityA, EnvironmentalIndicator::ASPECT_FK => $covered, 'target_value' => '50',
            'last_value' => '70', 'last_measure_date' => '2026-03-01', 'unit' => 't',
        ]);
        $this->indicator(['entities_id' => $entityA, 'last_value' => '3', 'last_measure_date' => '2025-06-01']);
        $this->indicator(['entities_id' => $entityA]);
        $this->indicator(['entities_id' => $entityB]);

        $_SESSION['glpiactiveentities'] = [$entityA];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityA]);
        $_SESSION['glpiactive_entity'] = $entityA;
        $this->assertSame(
            ['total' => 3, 'never' => 1, 'overdue' => 1, 'off_target' => 1, 'no_objective' => 3, 'uncovered' => 1],
            EnvironmentalIndicator::indicators()
        );
        ob_start();
        EnvironmentalIndicator::showOverview();
        $this->assertStringContainsString('grc-environmental-indicators', (string) ob_get_clean());
        parse_str((string) parse_url(EnvironmentalIndicator::dueUrl(), PHP_URL_QUERY), $query);
        $this->assertCount(1, $query['criteria'], 'Un seul groupe de critères.');
        $this->assertCount(2, $query['criteria'][0]['criteria']);

        $ncId = $missed->createNonconformity();
        $this->assertGreaterThan(0, $ncId);
        $this->assertSame([StandardRules::ISO14001], ItemStandard::of(Nonconformity::class, $ncId));
        $nc = new Nonconformity();
        $this->assertTrue($nc->getFromDB($ncId));
        $this->assertSame(EnvironmentalIndicator::CLAUSE, $nc->fields['requirement_reference']);
        $this->assertStringContainsString('70', (string) $nc->fields['description']);
        $this->assertSame(0, $missed->createNonconformity(), 'Une seule non-conformité.');
    }

    public function testSearchOptionsAndInstall(): void
    {
        global $DB;

        $ids = array_column((new EnvironmentalIndicator())->rawSearchOptions(), 'id');
        foreach ([1, 2, 3, 4, 5, 6, 14, 15, 16, 17, 18, 80] as $option) {
            $this->assertContains($option, $ids);
        }
        $this->assertSame(count($ids), count(array_unique($ids)));
        $this->assertStringContainsString(
            'bg-red-subtle',
            EnvironmentalIndicator::getSpecificValueToDisplay('target_reached', ['target_reached' => 0])
        );
        $this->assertSame('', EnvironmentalIndicator::getSpecificValueToDisplay('target_reached', ''));
        $this->assertNotSame('', EnvironmentalIndicator::getSpecificValueToDisplay('area', 'water'));
        $this->assertCount(count(Rules::AREAS), EnvironmentalIndicator::areaLabels());
        $this->assertCount(5, EnvironmentalIndicator::stateLabels());
        $this->assertSame('1', EnvironmentalIndicator::formatNumber(1.0));

        $this->assertTrue($DB->tableExists(EnvironmentalIndicatorTables::TABLE));
        EnvironmentalIndicatorTables::install('unsigned', 'utf8mb4', 'utf8mb4_unicode_ci');
        $this->assertTrue($DB->fieldExists(EnvironmentalIndicatorTables::TABLE, 'target_reached'));
        $this->assertSame([EnvironmentalIndicator::class], EnvironmentalIndicatorTables::pluginClasses());
    }
}
