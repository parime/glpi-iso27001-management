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

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Feature\WorkIncidentFeature;
use GlpiPlugin\Grcmanager\Install\WorkIncidentTables;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Navigation\Section\HseSection;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\OccupationalRisk;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Hse\WorkIncidentRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;
use GlpiPlugin\Grcmanager\WorkIncident;
use Location;

/**
 * Issue #1508 (lot 2) : accidents du travail, incidents et presque-accidents (ISO 45001, 10.2).
 * Droit de la rubrique, accès à ISO 45001 et norme active exigés ensemble ; page de la rubrique ;
 * règles à l'enregistrement (date, statut, jours d'arrêt) ; risque et non-conformité liés et lisibles ;
 * risque purgé ; indicateurs, taux de fréquence et de gravité limités aux entités et à la période.
 * Données fictives ; aucun libellé comparé.
 */
final class WorkIncidentTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        ActiveStandards::reset();
        Sections::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO45001]));
        $this->grant([]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
        ActiveStandards::reset();
        ItemStandard::reset();
        Sections::reset();
    }

    /** @param array<string, int> $override */
    private function grant(array $override): void
    {
        $_SESSION['glpiactiveprofile'] = $override + [
            SectionRights::HSE         => ALLSTANDARDRIGHT,
            StandardRights::ISO45001   => READ,
            StandardRights::ISO27001   => READ,
            SectionRights::IMPROVEMENT => ALLSTANDARDRIGHT,
            Location::$rightname       => ALLSTANDARDRIGHT,
        ] + $_SESSION['glpiactiveprofile'];
    }

    /** Session limitée à l'entité $entityId. */
    private function onlyEntity(int $entityId): void
    {
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityId]);
        $_SESSION['glpiactive_entity'] = $entityId;
    }

    /** @param array<string, mixed> $input */
    private function newEvent(array $input = []): WorkIncident
    {
        $item = new WorkIncident();
        $id = (int) $item->add($input + ['name' => 'Evenement fictif 1508', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    public function testSectionRightStandardAccessAndActiveStandardAreAllRequired(): void
    {
        $this->newEvent();
        $this->assertTrue(WorkIncident::canView());
        $this->assertArrayHasKey('grcmanager_work_incidents_to_analyse', WorkIncidentFeature::dashboardCards());
        $this->assertGreaterThanOrEqual(1, WorkIncident::toAnalyseCard()['number']);
        $this->assertArrayHasKey('workincident', WorkIncidentFeature::pageHelp());
        $this->assertArrayHasKey(WorkIncident::class, WorkIncidentFeature::menuPages()[OccupationalRisk::class]);
        $this->assertTrue(HseSection::hub());
        $this->assertNotSame('', HseSection::description());
        $menu = OccupationalRisk::getMenuContent();
        $this->assertIsArray($menu);
        $this->assertArrayHasKey(WorkIncident::class, $menu['options']);
        ActiveStandards::checkFor(WorkIncident::class);

        $this->grant([SectionRights::HSE => 0]);
        $this->assertFalse(WorkIncident::canView());
        $this->assertSame([], WorkIncidentFeature::dashboardCards());
        $this->assertSame(0, WorkIncident::toAnalyseCard()['number']);
        $this->assertSame('', WorkIncident::toAnalyseCard()['url']);
        $this->assertSame(0, WorkIncident::indicators(12, 0)['to_analyse']);

        $this->grant([StandardRights::ISO45001 => 0]);
        $this->assertFalse(WorkIncident::canView());
        $this->assertFalse(WorkIncident::canCreate());
        try {
            ActiveStandards::checkFor(WorkIncident::class);
            $this->fail('Sans accès à la norme, la page doit être refusée.');
        } catch (AccessDeniedHttpException $exception) {
            $this->assertNotEmpty($exception->getMessageToDisplay());
        }

        $this->grant([]);
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertFalse(WorkIncident::canView());
        $this->assertSame([], WorkIncidentFeature::dashboardCards());
        $this->expectException(AccessDeniedHttpException::class);
        ActiveStandards::checkFor(WorkIncident::class);
    }

    public function testRulesAreEnforcedOnSave(): void
    {
        $this->freezeClock((int) strtotime('2026-03-10 09:00:00'));
        $item = new WorkIncident();
        $this->assertFalse($item->add(['name' => ' ', 'entities_id' => 0]), 'Objet obligatoire.');
        $this->assertFalse($item->add(['name' => 'Futur', 'event_date' => '2026-03-11']));
        $this->assertFalse($item->add(['name' => 'Analyse', 'status' => Rules::STATUS_ANALYSED]));

        $event = $this->newEvent([
            'event_type' => 'meteor', 'status' => 'bogus', 'event_date' => '', 'lost_days' => 7,
            'declaration_reference' => '  DAT-FICTIVE-1  ',
        ]);
        $this->assertSame(Rules::TYPE_NEAR_MISS, $event->fields['event_type']);
        $this->assertSame(Rules::STATUS_REPORTED, $event->fields['status']);
        $this->assertSame('2026-03-10', $event->fields['event_date'], 'Date du jour par défaut.');
        $this->assertSame(0, (int) $event->fields['lost_days'], 'Pas de jours d\'arrêt sans arrêt.');
        $this->assertSame('DAT-FICTIVE-1', $event->fields['declaration_reference']);
        $this->assertGreaterThan(0, (int) $event->fields['users_id']);

        $id = (int) $event->getID();
        $this->assertTrue($event->update(['id' => $id, 'event_type' => Rules::TYPE_LOST_TIME, 'lost_days' => 7]));
        $this->assertTrue($event->getFromDB($id));
        $this->assertSame(7, (int) $event->fields['lost_days']);
        $this->assertTrue($event->update(['id' => $id, 'event_type' => Rules::TYPE_NO_LOST_TIME]));
        $this->assertTrue($event->getFromDB($id));
        $this->assertSame(0, (int) $event->fields['lost_days']);

        $this->assertFalse($event->update(['id' => $id, 'status' => Rules::STATUS_CLOSED, 'analysis' => 'Sol']));
        $this->assertTrue($event->update([
            'id' => $id, 'status' => Rules::STATUS_CLOSED, 'analysis' => 'Sol mouille fictif',
            'actions' => 'Tapis fictif', 'users_id' => 999999,
        ]));
        $this->assertTrue($event->getFromDB($id));
        $this->assertNotSame(999999, (int) $event->fields['users_id']);

        ob_start();
        $event->showForm($id);
        (new WorkIncident())->showForm(-1);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('declaration_reference', $html);
        $this->assertStringContainsString('Tapis fictif', $html);
    }

    public function testRiskAndNonconformityAreLinkedAndChecked(): void
    {
        $risk = new OccupationalRisk();
        $riskId = (int) $risk->add(['name' => 'Risque fictif l2', 'work_unit' => 'Atelier fictif', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $riskId);
        $event = $this->newEvent([
            WorkIncident::RISK_FK => $riskId, 'description' => 'Glissade fictive', 'analysis' => 'Cause fictive',
        ]);
        $this->assertSame($riskId, (int) $event->fields[WorkIncident::RISK_FK]);
        $this->assertArrayHasKey($riskId, WorkIncident::riskChoices());
        $this->assertNotNull(WorkIncident::linkedRisk($riskId));

        $ncId = $event->createNonconformity();
        $this->assertGreaterThan(0, $ncId);
        $this->assertSame([StandardRules::ISO45001], ItemStandard::of(Nonconformity::class, $ncId));
        $nc = new Nonconformity();
        $this->assertTrue($nc->getFromDB($ncId));
        $this->assertSame(WorkIncident::CLAUSE, $nc->fields['requirement_reference']);
        $this->assertStringContainsString('Cause fictive', (string) $nc->fields['description']);
        $this->assertSame(0, $event->createNonconformity(), 'Une seule non-conformité.');

        // Risque inexistant ou illisible : refusé.
        $this->assertFalse($event->update(['id' => (int) $event->getID(), WorkIncident::RISK_FK => $riskId + 99999]));

        // Risque purgé : l'événement reste, sans lien.
        $this->assertTrue($risk->delete(['id' => $riskId], true));
        $this->assertTrue($event->getFromDB((int) $event->getID()));
        $this->assertSame(0, (int) $event->fields[WorkIncident::RISK_FK]);
        $this->assertNull(WorkIncident::linkedRisk($riskId));
    }

    public function testIndicatorsAndRatesAreLimitedToTheEntitiesAndThePeriod(): void
    {
        $this->freezeClock((int) strtotime('2026-03-10 09:00:00'));
        $entityA = $this->createTestEntity(0, 'PHPUnit 1508 l2 A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1508 l2 B ' . bin2hex(random_bytes(3)));
        $this->newEvent([
            'entities_id' => $entityA, 'event_type' => Rules::TYPE_LOST_TIME, 'lost_days' => 30,
            'event_date' => '2026-02-01',
        ]);
        $this->newEvent([
            'entities_id' => $entityA, 'event_type' => Rules::TYPE_LOST_TIME, 'lost_days' => 15,
            'event_date' => '2026-01-10',
        ]);
        $this->newEvent([
            'entities_id' => $entityA, 'event_type' => Rules::TYPE_NEAR_MISS, 'event_date' => '2026-03-01',
        ]);
        // Hors de la période de 3 mois, dans celle de 12 mois.
        $this->newEvent([
            'entities_id' => $entityA, 'event_type' => Rules::TYPE_LOST_TIME, 'lost_days' => 10,
            'event_date' => '2025-06-01',
        ]);
        $this->newEvent(['entities_id' => $entityB, 'event_type' => Rules::TYPE_LOST_TIME, 'lost_days' => 90]);

        $this->onlyEntity($entityA);
        $three = WorkIncident::indicators(3, 80000);
        $this->assertSame(2, $three['types'][Rules::TYPE_LOST_TIME]);
        $this->assertSame(1, $three['types'][Rules::TYPE_NEAR_MISS]);
        $this->assertSame(2, $three['lost_time']);
        $this->assertSame(45, $three['lost_days']);
        $this->assertSame(25.0, $three['frequency']);
        $this->assertSame(0.56, $three['severity']);
        $this->assertSame(4, $three['to_analyse']);
        $twelve = WorkIncident::indicators(12, 0);
        $this->assertSame(3, $twelve['lost_time']);
        $this->assertSame(55, $twelve['lost_days']);
        $this->assertNull($twelve['frequency']);

        ob_start();
        WorkIncident::showOverview('3', '80 000');
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-work-incidents', $html);
        $this->assertStringContainsString('value="80000"', $html);
    }

    public function testSearchOptionsAndDisplayValues(): void
    {
        $ids = array_column((new WorkIncident())->rawSearchOptions(), 'id');
        foreach ([1, 2, WorkIncident::SEARCH_TYPE, WorkIncident::SEARCH_STATUS, 5, 7, 11, 80] as $option) {
            $this->assertContains($option, $ids);
        }
        $this->assertStringContainsString(
            'bg-red-subtle',
            WorkIncident::getSpecificValueToDisplay('event_type', ['event_type' => Rules::TYPE_LOST_TIME])
        );
        $this->assertStringContainsString(
            'text-green-emphasis',
            WorkIncident::getSpecificValueToDisplay('status', ['status' => Rules::STATUS_CLOSED])
        );
        $select = WorkIncident::getSpecificValueToSelect('event_type', 'criteria[0][value]', 'near_miss');
        $this->assertStringContainsString('criteria[0][value]', $select);
        $this->assertSame(count(Rules::TYPES), count(WorkIncident::typeLabels()));
        $this->assertSame(count(Rules::STATUSES), count(WorkIncident::statusLabels()));
        $this->assertNotSame('', WorkIncident::getMenuName());
    }

    public function testInstallIsReplayable(): void
    {
        global $DB;

        $this->assertTrue($DB->tableExists(WorkIncidentTables::TABLE));
        WorkIncidentTables::install('unsigned', 'utf8mb4', 'utf8mb4_unicode_ci');
        $this->assertTrue($DB->fieldExists(WorkIncidentTables::TABLE, WorkIncident::RISK_FK));
        $this->assertFalse($DB->fieldExists(WorkIncidentTables::TABLE, 'victim'), 'Aucune donnée de santé.');
        $this->assertSame([WorkIncident::class], WorkIncidentTables::pluginClasses());
    }
}
