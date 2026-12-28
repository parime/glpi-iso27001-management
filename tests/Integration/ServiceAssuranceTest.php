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

use Appliance;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\ServiceAssuranceTables as Tables;
use GlpiPlugin\Grcmanager\ServiceAssurance;
use GlpiPlugin\Grcmanager\ServiceAssuranceActions as Actions;
use GlpiPlugin\Grcmanager\ServiceAssuranceReport as Report;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Itsm\Iso20000GlpiEvidence;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAvailabilityRules as Availability;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceCapacityRules as Capacity;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;
use Ticket;

/**
 * Issue #1900 : disponibilité et capacité d'une application, sur une vraie instance. Horloge de session
 * figée au 15 juin 2026 à midi ; exemples fictifs ; aucun texte traduit n'est comparé.
 */
final class ServiceAssuranceTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];
    private int $entity = 0;
    private int $other = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $keys = [
            'glpiactiveentities', 'glpiactiveentities_string', 'glpiactive_entity', 'glpiparententities',
            'glpiactiveprofile',
        ];
        foreach ($keys as $key) {
            $this->savedSession[$key] = $_SESSION[$key] ?? null;
        }
        $this->freezeClock((int) strtotime('2026-06-15 12:00:00'));
        $this->entity = $this->createTestEntity(0, 'PHPUnit Services Nord');
        $this->other = $this->createTestEntity(0, 'PHPUnit Services Sud');
        $this->limitTo([$this->entity]);
        FrameworkConfig::setEnabled(FrameworkSelection::ISO20000, true);
        FrameworkConfig::reset();
    }

    protected function tearDown(): void
    {
        foreach ($this->savedSession as $key => $value) {
            if ($value === null) {
                unset($_SESSION[$key]);
            } else {
                $_SESSION[$key] = $value;
            }
        }
        EntityPerimeter::reset();
        Report::reset();
        parent::tearDown();
        FrameworkConfig::reset();
    }

    /** @param list<int> $entities */
    private function limitTo(array $entities): void
    {
        $_SESSION['glpiactive_entity'] = $entities[0];
        $_SESSION['glpiactiveentities'] = $entities;
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($entities);
        $_SESSION['glpiparententities'] = $entities[0] === 0 ? [] : [0];
        EntityPerimeter::reset();
        Report::reset();
    }

    private function appliance(int $entity, int $recursive = 0): Appliance
    {
        global $DB;

        $DB->insert('glpi_appliances', [
            'name' => 'Messagerie fictive ' . $entity, 'entities_id' => $entity, 'is_recursive' => $recursive,
        ]);
        $appliance = new Appliance();
        $this->assertTrue($appliance->getFromDB((int) $DB->insertId()));

        return $appliance;
    }

    /** @param array<string, mixed> $input */
    private function follow(Appliance $service, array $input = []): void
    {
        $this->assertNull(Actions::saveService($service, $input + ['target' => '99,5']));
    }

    private function ticket(Appliance $service, int $entity): int
    {
        global $DB;

        $DB->insert('glpi_tickets', [
            'name' => 'Panne fictive', 'content' => 'Test', 'entities_id' => $entity, 'status' => 5,
            'type' => Ticket::INCIDENT_TYPE, 'date' => '2026-05-04 08:00:00', 'solvedate' => '2026-05-04 12:00:00',
        ]);
        $id = (int) $DB->insertId();
        $DB->insert('glpi_items_tickets', [
            'itemtype' => Appliance::class, 'items_id' => $service->getID(), 'tickets_id' => $id,
        ]);

        return $id;
    }

    /** @return array<string, mixed> */
    private function month(Appliance $service, string $month): array
    {
        return array_column(ServiceAssurance::viewData($service)['months'], null, 'month')[$month];
    }

    /** @return array<string, mixed> dernière ligne de la table */
    private function last(string $table): array
    {
        $rows = ServiceAssurance::rows($table, []);

        return $rows[count($rows) - 1];
    }

    public function testAMonthIsUnknownUntilConfirmedThenFrozen(): void
    {
        $service = $this->appliance($this->entity);
        $this->follow($service);
        $may = $this->month($service, '2026-05');
        $this->assertSame([Availability::STATE_UNKNOWN, '', ''], [$may['state'], $may['rate'], $may['at_most']]);
        $this->assertSame(Availability::STATE_IN_PROGRESS, $this->month($service, '2026-06')['state']);

        // Mois en cours, à venir ou trop ancien : non confirmables.
        foreach (['2026-06', '2026-07', '2023-01', 'x', null] as $month) {
            $this->assertNotNull(Actions::confirmMonth($service, $month));
        }
        $this->assertNull(Actions::confirmMonth($service, '2026-05'));
        $row = $this->last(Tables::MONTHS);
        $this->assertSame(['100.000', '99.500'], [$row['rate'], $row['target']]);
        $this->assertSame(744 * 3600, (int) $row['service_seconds']);
        $this->assertSame((int) $_SESSION['glpiID'], (int) $row['users_id']);
        $this->assertSame(Availability::STATE_ON_TARGET, $this->month($service, '2026-05')['state']);

        // Un arrêt ajouté ensuite rouvre le mois ; reconfirmer donne le nouveau taux.
        $outage = ['date_begin' => '2026-05-10T08:00', 'date_end' => '2026-05-10T20:00'];
        $this->assertNull(Actions::saveOutage($service, $outage));
        $may = $this->month($service, '2026-05');
        $this->assertSame([Availability::STATE_RECONFIRM, ''], [$may['state'], $may['rate']]);
        $this->assertNotSame('', $may['at_most']);
        $this->assertNull(Actions::confirmMonth($service, '2026-05'));
        $this->assertSame('98.387', $this->last(Tables::MONTHS)['rate']);
        $this->assertSame(1, countElementsInTable(Tables::MONTHS, ['appliances_id' => $service->getID()]));
        $this->assertSame(Availability::STATE_OFF_TARGET, $this->month($service, '2026-05')['state']);

        // Changer l'objectif ne réécrit pas un mois confirmé.
        $this->follow($service, ['target' => '90']);
        $this->assertSame(Availability::STATE_OFF_TARGET, $this->month($service, '2026-05')['state']);
    }

    public function testCalendarAndPlannedOutages(): void
    {
        global $DB;

        $DB->insert('glpi_calendars', ['name' => 'Horaires fictifs', 'entities_id' => 0, 'is_recursive' => 1]);
        $calendar = (int) $DB->insertId();
        foreach (range(1, 5) as $day) {
            $DB->insert('glpi_calendarsegments', [
                'calendars_id' => $calendar, 'entities_id' => 0, 'is_recursive' => 1, 'day' => $day,
                'begin' => '08:00:00', 'end' => '18:00:00',
            ]);
        }
        $DB->insert('glpi_holidays', [
            'name' => 'Pont fictif', 'entities_id' => 0, 'is_recursive' => 1, 'is_perpetual' => 0,
            'begin_date' => '2026-05-14', 'end_date' => '2026-05-15',
        ]);
        $DB->insert('glpi_calendars_holidays', ['calendars_id' => $calendar, 'holidays_id' => (int) $DB->insertId()]);
        $service = $this->appliance($this->entity);
        $this->follow($service, ['calendars_id' => $calendar]);
        $this->assertNull(Actions::saveOutage($service, [
            'date_begin' => '2026-05-05T08:00', 'date_end' => '2026-05-05T18:00', 'is_planned' => '1',
        ]));
        $this->assertNull(Actions::saveOutage($service, [
            'date_begin' => '2026-05-05T17:00', 'date_end' => '2026-05-06T09:00',
        ]));
        $this->assertNull(Actions::confirmMonth($service, '2026-05'));
        $row = $this->last(Tables::MONTHS);
        // 21 jours ouvrés moins deux jours de fermeture ; la panne ne compte qu'une heure de service.
        $this->assertSame(
            [190 * 3600, 10 * 3600, 3600],
            [(int) $row['service_seconds'], (int) $row['planned_seconds'], (int) $row['down_seconds']]
        );

        // Calendrier d'une autre entité : refusé.
        $DB->insert('glpi_calendars', ['name' => 'Ailleurs', 'entities_id' => $this->other, 'is_recursive' => 0]);
        $this->assertNotNull(Actions::saveService($service, ['calendars_id' => (int) $DB->insertId()]));
    }

    public function testEnteredRateNeedsItsSourceAndDoesNotDependOnOutages(): void
    {
        $service = $this->appliance($this->entity);
        $this->follow($service);
        $input = ['month' => '2026-04', 'rate' => '99,95', 'source' => 'Supervision fictive, rapport d’avril'];
        $this->assertNotNull(Actions::enterRate($service, ['source' => ' '] + $input));
        $this->assertNotNull(Actions::enterRate($service, ['rate' => '101'] + $input));
        $this->assertNull(Actions::enterRate($service, $input));
        $this->assertNull(Actions::saveOutage($service, [
            'date_begin' => '2026-04-10T08:00', 'date_end' => '2026-04-10T20:00',
        ]));
        $april = $this->month($service, '2026-04');
        $this->assertSame([Availability::STATE_ON_TARGET, true], [$april['state'], $april['entered']]);
    }

    public function testOutageDatesComeFromAReadableLinkedTicketOnly(): void
    {
        $service = $this->appliance($this->entity);
        $this->follow($service);
        $this->assertNotNull(Actions::saveOutage($service, []));
        $this->assertNotNull(Actions::saveOutage($service, ['date_begin' => '2026-07-01T08:00']));

        $elsewhere = $this->ticket($service, $this->other);
        $this->assertNotNull(Actions::saveOutage($service, ['tickets_id' => $elsewhere]), 'ticket non lisible');
        $unrelated = $this->ticket($this->appliance($this->entity), $this->entity);
        $this->assertNotNull(Actions::saveOutage($service, ['tickets_id' => $unrelated]), 'autre application');

        $ticket = $this->ticket($service, $this->entity);
        $this->assertNull(Actions::saveOutage($service, ['tickets_id' => $ticket]));
        $row = $this->last(Tables::OUTAGES);
        $this->assertSame(['2026-05-04 08:00:00', '2026-05-04 12:00:00'], [$row['date_begin'], $row['date_end']]);

        // Un ticket devenu illisible n'est plus nommé, et le lien survit à une modification.
        global $DB;
        $DB->update('glpi_tickets', ['entities_id' => $this->other], ['id' => $ticket]);
        $link = ServiceAssurance::viewData($service)['outages'][0]['ticket'];
        $this->assertSame([true, '', ''], [$link['hidden'], $link['name'], $link['url']]);
        $this->assertNull(Actions::saveOutage($service, [
            'id' => $row['id'], 'date_begin' => '2026-05-04T08:00', 'date_end' => '2026-05-04T09:00',
        ]));
        $this->assertSame($ticket, (int) $this->last(Tables::OUTAGES)['tickets_id']);
    }

    public function testRightsFollowTheSectionTheEntityAndTheFramework(): void
    {
        $mine = $this->appliance($this->entity);
        $inherited = $this->appliance(0, 1);
        $foreign = $this->appliance($this->other);
        $this->assertTrue(ServiceAssurance::canWrite($mine));
        $this->assertFalse(ServiceAssurance::canWrite($inherited), 'application d’une entité parente');
        $this->assertNotNull(ServiceAssurance::readable(Appliance::class, $inherited->getID()));
        $this->assertNull(ServiceAssurance::readable(Appliance::class, $foreign->getID()));
        $this->follow($foreign);
        $this->follow($mine);
        $this->assertSame([$mine->getID()], array_column(Report::services(), 'id'));

        $_SESSION['glpiactiveprofile'][ServiceAssurance::RIGHTNAME] = READ;
        $this->assertTrue(ServiceAssurance::canView());
        $this->assertFalse(ServiceAssurance::canWrite($mine));
        $_SESSION['glpiactiveprofile'][ServiceAssurance::RIGHTNAME] = 0;
        $this->assertFalse(ServiceAssurance::canView());
        $this->assertFalse(ServiceAssurance::displayTabContentForItem($mine));

        $_SESSION['glpiactiveprofile'][ServiceAssurance::RIGHTNAME] = ALLSTANDARDRIGHT;
        FrameworkConfig::setEnabled(FrameworkSelection::ISO20000, false);
        FrameworkConfig::reset();
        $this->assertFalse(ServiceAssurance::canView());
        $this->assertSame('', (new ServiceAssurance())->getTabNameForItem($mine));
    }

    public function testCapacityPlanMeasuresForecastAndLicense(): void
    {
        global $DB;

        $service = $this->appliance($this->entity);
        $this->follow($service);
        $this->assertNotNull(Actions::saveCapacity($service, ['name' => 'Stockage', 'capacity' => '0']));
        $this->assertNull(Actions::saveCapacity($service, [
            'name' => 'Stockage', 'kind' => 'storage', 'unit' => 'Go', 'capacity' => '100', 'threshold' => '80',
        ]));
        $id = (int) $this->last(Tables::CAPACITIES)['id'];
        $this->assertNotNull(Actions::addMeasure($service, ['id' => $id, 'date_measure' => '2026-06-16', 'used' => 1]));
        foreach (['2026-04-16' => '15', '2026-05-16' => '45', '2026-06-15' => '70'] as $date => $used) {
            $this->assertNull(Actions::addMeasure($service, ['id' => $id, 'date_measure' => $date, 'used' => $used]));
        }
        // Le même jour : la nouvelle saisie corrige la précédente.
        $this->assertNull(Actions::addMeasure($service, ['id' => $id, 'date_measure' => '2026-06-15', 'used' => '75']));
        $this->assertSame(3, countElementsInTable(Tables::MEASURES, [Tables::CAPACITY_FK => $id]));
        $resource = ServiceAssurance::viewData($service)['resources'][0];
        $this->assertSame(Capacity::STATE_OK, $resource['state']);
        $this->assertSame('2026-07-10', $resource['forecast']['date']);
        $this->assertTrue($resource['needs_action']);

        // Licence GLPI : le nombre de postes et les affectations du jour.
        $DB->insert('glpi_softwarelicenses', [
            'name' => 'Licence fictive', 'entities_id' => $this->entity, 'number' => 5,
        ]);
        $license = (int) $DB->insertId();
        $DB->insert('glpi_items_softwarelicenses', [
            'itemtype' => 'Computer', 'items_id' => 1, 'softwarelicenses_id' => $license,
        ]);
        $this->assertNull(Actions::saveCapacity($service, [
            'name' => 'Postes', 'kind' => 'licenses', 'softwarelicenses_id' => $license,
        ]));
        $row = $this->last(Tables::CAPACITIES);
        $this->assertSame('5.000', $row['capacity']);
        $this->assertNull(Actions::readLicense($service, (int) $row['id']));
        $measure = $this->last(Tables::MEASURES);
        $this->assertSame(['1.000', 1], [$measure['used'], (int) $measure['is_automatic']]);
        $this->assertNotNull(Actions::readLicense($service, $id), 'ressource sans licence');
    }

    public function testRowsOfAnotherServiceAreOutOfReach(): void
    {
        $first = $this->appliance($this->entity);
        $second = $this->appliance($this->entity);
        $this->follow($first);
        $this->follow($second);
        Actions::saveOutage($first, ['date_begin' => '2026-05-10T08:00', 'date_end' => '2026-05-10T09:00']);
        Actions::saveCapacity($first, ['name' => 'Réseau', 'capacity' => '10']);
        $outage = (int) $this->last(Tables::OUTAGES)['id'];
        $capacity = (int) $this->last(Tables::CAPACITIES)['id'];
        Actions::addMeasure($first, ['id' => $capacity, 'date_measure' => '2026-06-01', 'used' => '1']);
        $measure = (int) $this->last(Tables::MEASURES)['id'];

        $this->assertNotNull(Actions::deleteOutage($second, $outage));
        $this->assertNotNull(Actions::deleteCapacity($second, $capacity));
        $this->assertNotNull(Actions::deleteMeasure($second, $measure));
        $this->assertNotNull(Actions::saveOutage($second, ['id' => $outage, 'date_begin' => '2026-05-01T00:00']));
        $this->assertNotNull(Actions::saveCapacity($second, ['id' => $capacity, 'name' => 'x', 'capacity' => '1']));
        $this->assertSame(1, countElementsInTable(Tables::MEASURES, ['id' => $measure]));

        // La purge de l'application emporte tout ce qui est à elle, et rien d'autre.
        ServiceAssurance::forgetItem($first);
        foreach ([Tables::SERVICES, Tables::OUTAGES, Tables::CAPACITIES] as $table) {
            $this->assertSame(0, countElementsInTable($table, ['appliances_id' => $first->getID()]), $table);
        }
        $this->assertSame(0, countElementsInTable(Tables::MEASURES, ['id' => $measure]));
        $this->assertNotNull(ServiceAssurance::getService($second->getID()));
    }

    public function testEvidenceCardsAndReviews(): void
    {
        $me = (int) $_SESSION['glpiID'];
        $this->assertNull(Report::evidence('A.8.14'), 'aucun service suivi');
        $late = $this->appliance($this->entity);
        $this->follow($late, ['users_id' => $me]);
        Actions::saveOutage($late, ['date_begin' => '2026-05-10T08:00', 'date_end' => '2026-05-12T08:00']);
        Actions::confirmMonth($late, '2026-05');
        Actions::saveCapacity($late, ['name' => 'Équipe', 'kind' => 'people', 'capacity' => '4']);
        Actions::addMeasure($late, [
            'id' => $this->last(Tables::CAPACITIES)['id'], 'date_measure' => '2026-06-15', 'used' => '4',
        ]);
        $this->follow($this->appliance($this->entity));

        $totals = Report::totals();
        $this->assertSame([2, 0, 1, 1], [
            $totals['total'], $totals['on_target'], $totals['off_target'], $totals['unknown'],
        ]);
        $this->assertSame([1, 1, 1], [$totals['resources'], $totals['to_plan'], $totals['reviews_due']]);
        $this->assertSame(1, Report::offTargetCard()['number']);
        $this->assertSame(1, Report::capacityCard()['number']);
        $this->assertSame('availability', Report::evidence('A.8.14')['topic']);
        $this->assertSame('capacity', Report::evidence('A.8.6')['topic']);
        $this->assertNull(Report::evidence('A.5.9'));
        $rows = array_column(Iso20000GlpiEvidence::compute(12), null, 'key');
        $this->assertSame('2', $rows['availability']['lines'][0]['value']);
        $this->assertSame('1', $rows['capacity']['lines'][1]['value']);
        $this->assertSame([['8.7.1'], ['8.4.3']], [$rows['availability']['clauses'], $rows['capacity']['clauses']]);

        $sources = static fn (): array => array_column(MySpaceProvider::items($me, '2026-06-15'), 'source');
        $this->assertContains('capacity_review', $sources());
        $this->assertNotNull(Actions::recordReview($late, ['review_comment' => ' ']));
        $this->assertNull(Actions::recordReview($late, ['review_comment' => 'Un renfort est prévu.']));
        $this->assertSame('2026-06-15', ServiceAssurance::getService($late->getID())['date_review']);
        $this->assertSame(0, Report::totals()['reviews_due']);
    }

    public function testTheTabIsDisplayed(): void
    {
        $service = $this->appliance($this->entity);
        $this->follow($service);
        Actions::saveOutage($service, ['date_begin' => '2026-06-10T08:00', 'comment' => 'Cause <b>fictive</b>']);
        Actions::saveCapacity($service, ['name' => 'Stockage fictif', 'capacity' => '10']);
        ob_start();
        $shown = ServiceAssurance::displayTabContentForItem($service);
        $html = (string) ob_get_clean();
        $this->assertTrue($shown);
        $this->assertStringContainsString('id="grc-service-formula"', $html);
        $this->assertStringContainsString('data-grc-month="2026-05"', $html);
        $this->assertStringContainsString('Cause &lt;b&gt;fictive&lt;/b&gt;', $html);
        $this->assertStringContainsString('Stockage fictif', $html);
    }
}
