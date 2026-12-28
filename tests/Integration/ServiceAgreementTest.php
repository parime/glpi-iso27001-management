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
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\ServiceAgreement;
use GlpiPlugin\Grcmanager\ServiceReport;
use GlpiPlugin\Grcmanager\ServiceReview;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Itsm\Iso20000GlpiEvidence;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAgreementRules as Rules;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceCustomerScope;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceReportBuilder;
use Session;
use SLA;
use SLM;
use Ticket;

/**
 * Issue #1901 : accords, rapports et revues de service, sur des clients fictifs. Indépendant de la langue :
 * seuls les codes, les nombres et les valeurs enregistrées sont comparés.
 */
final class ServiceAgreementTest extends GrcmanagerIntegrationTestCase
{
    /** @var list<string> */
    private array $savedFrameworks = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedFrameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::save(array_values(array_unique(
            array_merge($this->savedFrameworks, [FrameworkSelection::ISO20000])
        )));
    }

    protected function tearDown(): void
    {
        FrameworkConfig::save($this->savedFrameworks);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];

        parent::tearDown();
    }

    /** @param array<string, mixed> $fields */
    private function agreement(int $entity, array $fields = []): ServiceAgreement
    {
        $agreement = new ServiceAgreement();
        $id = (int) $agreement->add($fields + [
            'name' => 'PHPUNIT-ACCORD-' . $entity, 'entities_id' => $entity, 'status' => Rules::STATUS_ACTIVE,
            'start_date' => '2025-01-01', 'report_months' => 3, 'review_months' => 12,
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($agreement->getFromDB($id));

        return $agreement;
    }

    /**
     * Ticket fictif aux dates choisies (écrites en base : GLPI les recalculerait).
     *
     * @param array<string, mixed> $fields
     */
    private function ticket(int $entity, array $fields): int
    {
        global $DB;

        $id = (int) (new Ticket())->add([
            'name' => 'PHPUNIT-TICKET', 'content' => 'fictif', 'entities_id' => $entity,
        ]);
        $this->assertGreaterThan(0, $id);
        $DB->update('glpi_tickets', $fields + ['date' => '2025-02-10 09:00:00'], ['id' => $id]);

        return $id;
    }

    /** @param array<string, mixed> $fields */
    private function report(ServiceAgreement $agreement, array $fields = []): ServiceReport
    {
        $report = new ServiceReport();
        $id = (int) $report->add($fields + [
            ServiceAgreement::FK => (int) $agreement->getID(),
            'period_start' => '2025-01-01', 'period_end' => '2025-03-31',
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($report->getFromDB($id));

        return $report;
    }

    private function sla(int $type): int
    {
        $slmId = (int) (new SLM())->add(['name' => 'PHPUNIT-SLM', 'entities_id' => 0, 'is_recursive' => 1]);
        $id = (int) (new SLA())->add([
            'name' => 'PHPUNIT-SLA', 'slms_id' => $slmId, 'type' => $type, 'number_time' => 4,
            'definition_time' => 'hour', 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    public function testScreensFollowTheFramework(): void
    {
        $this->assertTrue(ServiceAgreement::canView());
        $this->assertIsArray(ServiceAgreement::getMenuContent());
        FrameworkConfig::save(array_values(array_diff(FrameworkConfig::enabled(), [FrameworkSelection::ISO20000])));
        foreach ([ServiceAgreement::class, ServiceReport::class, ServiceReview::class] as $class) {
            $this->assertFalse($class::canView(), $class);
            $this->assertFalse($class::getMenuContent(), $class);
        }
    }

    public function testCustomerIsFixedAndDatesAreComputed(): void
    {
        $a = $this->createTestEntity(0, 'PHPUNIT-CLIENT-A');
        $b = $this->createTestEntity(0, 'PHPUNIT-CLIENT-B');
        $agreement = $this->agreement($a);
        $this->assertSame('2025-04-01', $agreement->fields['next_report_date']);
        $this->assertSame('2026-01-01', $agreement->fields['next_review_date']);

        $id = (int) $agreement->getID();
        $agreement->update([
            'id' => $id, 'entities_id' => $b, 'is_recursive' => 1, 'customer_type' => Rules::CUSTOMER_SUPPLIER,
            'customer_items_id' => 1, 'next_report_date' => '2040-01-01', 'comment' => 'PHPUNIT',
        ]);
        $this->assertTrue($agreement->getFromDB($id));
        $this->assertSame($a, (int) $agreement->fields['entities_id']);
        $this->assertSame(0, (int) $agreement->fields['is_recursive']);
        $this->assertSame(Rules::CUSTOMER_ENTITY, $agreement->fields['customer_type']);
        $this->assertSame('2025-04-01', $agreement->fields['next_report_date']);
        $this->assertSame('PHPUNIT', $agreement->fields['comment']);

        // Un rapport prend l'entité et le client de son accord, quoi qu'envoie la saisie.
        $report = $this->report($agreement, ['entities_id' => $b, 'status' => Rules::REPORT_ISSUED, 'data' => '{}']);
        $this->assertSame($a, (int) $report->fields['entities_id']);
        $this->assertSame(Rules::REPORT_DRAFT, $report->fields['status']);
        $this->assertNull($report->fields['data']);
    }

    public function testItemsOfAnotherCustomerAreRefused(): void
    {
        $a = $this->createTestEntity(0, 'PHPUNIT-CLIENT-A');
        $b = $this->createTestEntity(0, 'PHPUNIT-CLIENT-B');
        $agreement = $this->agreement($a);
        $own = (int) (new Appliance())->add(['name' => 'PHPUNIT-SERVICE-A', 'entities_id' => $a]);
        $other = (int) (new Appliance())->add(['name' => 'PHPUNIT-SERVICE-B', 'entities_id' => $b]);
        $shared = (int) (new Appliance())->add([
            'name' => 'PHPUNIT-SERVICE-COMMUN', 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $this->assertTrue($agreement->addLinkedItem(Appliance::class, $own, ''));
        $this->assertTrue($agreement->addLinkedItem(Appliance::class, $shared, ''));
        $this->assertFalse($agreement->addLinkedItem(Appliance::class, $other, ''));
        $this->assertFalse($agreement->addLinkedItem(Appliance::class, $own, ''), 'Déjà dans l\'accord.');
        $this->assertFalse($agreement->addLinkedItem(Ticket::class, 1, ''));
        $this->assertCount(2, $agreement->linkedItems(Appliance::class));
    }

    public function testReportCountsOnlyTheCustomerAndNeverGuesses(): void
    {
        $a = $this->createTestEntity(0, 'PHPUNIT-CLIENT-A');
        $b = $this->createTestEntity($a, 'PHPUNIT-CLIENT-B');
        $child = $this->createTestEntity($a, 'PHPUNIT-CLIENT-A-SITE');
        $agreement = $this->agreement($a, ['with_children' => 1]);
        $this->agreement($b);
        $sla = $this->sla(SLM::TTR);
        $this->assertTrue($agreement->addLinkedItem(SLA::class, $sla, '50'));

        $base = ['slas_id_ttr' => $sla, 'type' => Ticket::INCIDENT_TYPE];
        $solved = $base + ['status' => Ticket::SOLVED, 'time_to_resolve' => '2025-02-11 09:00:00'];
        $this->ticket($a, $solved + ['solvedate' => '2025-02-10 12:00:00', 'priority' => 6]);
        $this->ticket($child, $solved + ['solvedate' => '2025-02-12 09:00:00']);
        // Pas d'échéance : issue inconnue. En attente : en cours, jamais « respecté ».
        $this->ticket($a, $base + ['status' => Ticket::SOLVED, 'solvedate' => '2025-02-10 12:00:00',
            'time_to_resolve' => null]);
        $this->ticket($a, $base + ['status' => Ticket::WAITING, 'solvedate' => null,
            'time_to_resolve' => '2025-02-11 09:00:00']);
        // Autre client, et hors période.
        $this->ticket($b, $solved + ['solvedate' => '2025-02-10 12:00:00']);
        $this->ticket($a, ['date' => '2025-04-01 00:00:00'] + $solved + ['solvedate' => '2025-04-01 01:00:00']);

        $data = ServiceReportBuilder::build($agreement, '2025-01-01', '2025-03-31');
        $this->assertSame(1, $data['excluded']);
        $this->assertSame(2, $data['entities']);
        $this->assertTrue($data['tickets']['known']);
        $this->assertSame(4, $data['tickets']['incidents']);
        $this->assertSame(1, $data['major']['total']);
        $row = $data['commitments'][0];
        $this->assertSame(
            ['total' => 4, 'met' => 1, 'missed' => 1, 'running' => 1, 'unknown' => 1],
            array_intersect_key($row, array_flip(['total', 'met', 'missed', 'running', 'unknown']))
        );
        // 1 sur 3 au pire, 2 sur 3 au mieux : l'objectif de 50 % ne peut pas être jugé.
        $this->assertSame(Rules::RESULT_UNKNOWN, $row['result']);
    }

    public function testFiguresAreUnknownWithoutTheRightsOrTheEntities(): void
    {
        $a = $this->createTestEntity(0, 'PHPUNIT-CLIENT-A');
        $child = $this->createTestEntity($a, 'PHPUNIT-CLIENT-A-SITE');
        $agreement = $this->agreement($a, ['with_children' => 1]);

        $entities = $_SESSION['glpiactiveentities'];
        try {
            $_SESSION['glpiactiveentities'] = array_diff($entities, [$child]);
            $this->assertFalse(Session::haveAccessToEntity($child));
            $data = ServiceReportBuilder::build($agreement, '2025-01-01', '2025-03-31');
            $this->assertFalse($data['tickets']['known']);
            $this->assertSame(ServiceReportBuilder::REASON_ENTITIES, $data['tickets']['reason']);
            $this->assertArrayNotHasKey('incidents', $data['tickets']);
        } finally {
            $_SESSION['glpiactiveentities'] = $entities;
        }

        $ticketRight = $_SESSION['glpiactiveprofile']['ticket'];
        try {
            $_SESSION['glpiactiveprofile']['ticket'] = Ticket::READMY;
            $data = ServiceReportBuilder::build($agreement, '2025-01-01', '2025-03-31');
            $this->assertSame(ServiceReportBuilder::REASON_RIGHT, $data['tickets']['reason']);
            $this->assertSame(ServiceReportBuilder::REASON_RIGHT, $data['major']['reason']);
        } finally {
            $_SESSION['glpiactiveprofile']['ticket'] = $ticketRight;
        }

        // Client qui n'est pas une entité : ses tickets ne se distinguent pas de ceux des autres.
        $supplier = (int) (new \Supplier())->add(['name' => 'PHPUNIT-SOCIETE', 'entities_id' => 0]);
        $company = $this->agreement(0, [
            'customer_type' => Rules::CUSTOMER_SUPPLIER, 'customer_supplier' => $supplier,
        ]);
        $data = ServiceReportBuilder::build($company, '2025-01-01', '2025-03-31');
        $this->assertSame(ServiceReportBuilder::REASON_CUSTOMER, $data['tickets']['reason']);
        $this->assertSame(ServiceReportBuilder::REASON_CUSTOMER, $data['feedback']['reason']);
    }

    public function testIssuedReportIsFrozen(): void
    {
        $a = $this->createTestEntity(0, 'PHPUNIT-CLIENT-A');
        $agreement = $this->agreement($a);
        $report = $this->report($agreement, ['comment' => 'PHPUNIT analyse']);
        $id = (int) $report->getID();
        // Une saisie ne peut ni changer le statut, ni imiter la mise à jour du plugin.
        $report->update(['id' => $id, 'status' => Rules::REPORT_ISSUED, 'internalUpdate' => 1]);
        $this->assertTrue($report->getFromDB($id));
        $this->assertFalse($report->isFrozen());

        $this->ticket($a, ['type' => Ticket::DEMAND_TYPE]);
        $this->assertTrue($report->issue());
        $this->assertTrue($report->getFromDB($id));
        $this->assertTrue($report->isFrozen());
        $this->assertNotNull($report->fields['date_issued']);
        $this->assertSame(1, $report->figures()['tickets']['requests']);

        // Un ticket arrivé ensuite ne change rien ; ni modification, ni suppression, ni seconde émission.
        $this->ticket($a, ['type' => Ticket::DEMAND_TYPE]);
        $this->assertSame(1, $report->figures()['tickets']['requests']);
        $this->assertFalse($report->can($id, UPDATE));
        $this->assertFalse($report->can($id, PURGE));
        $this->assertFalse($report->update(['id' => $id, 'comment' => 'autre']));
        $this->assertFalse($report->delete(['id' => $id], true));
        $this->assertFalse($report->issue());
        $this->assertTrue($report->getFromDB($id));
        $this->assertSame('PHPUNIT analyse', $report->fields['comment']);
        $this->assertStringStartsWith('%PDF', $report->renderPdf());

        // L'accord suit : échéance suivante, et il n'est plus supprimable.
        $this->assertTrue($agreement->getFromDB((int) $agreement->getID()));
        $this->assertSame('2025-06-30', $agreement->fields['next_report_date']);
        $this->assertFalse($agreement->delete(['id' => (int) $agreement->getID()], true));
        $this->assertTrue($agreement->getFromDB((int) $agreement->getID()));
    }

    public function testReportOfARunningPeriodIsNotIssued(): void
    {
        $agreement = $this->agreement($this->createTestEntity(0, 'PHPUNIT-CLIENT-A'));
        $report = $this->report($agreement, ['period_start' => date('Y-m-d'), 'period_end' => '2099-12-31']);
        $this->assertFalse($report->issue());
        $this->assertSame(0, (int) (new ServiceReport())->add([
            ServiceAgreement::FK => (int) $agreement->getID(),
            'period_start' => '2025-03-31', 'period_end' => '2025-01-01',
        ]));
    }

    public function testClosedReviewIsFrozenWithItsActions(): void
    {
        $a = $this->createTestEntity(0, 'PHPUNIT-CLIENT-A');
        $b = $this->createTestEntity(0, 'PHPUNIT-CLIENT-B');
        $agreement = $this->agreement($a);
        $review = new ServiceReview();
        $id = (int) $review->add([ServiceAgreement::FK => (int) $agreement->getID(), 'review_date' => '2025-06-15']);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($review->getFromDB($id));
        $this->assertFalse($review->close(), 'Participants et décisions manquants.');

        $ncId = $review->createNonconformity('PHPUNIT-ACTION', 'fictive', 0);
        $this->assertGreaterThan(0, $ncId);
        $nc = new Nonconformity();
        $this->assertTrue($nc->getFromDB($ncId));
        $this->assertSame($a, (int) $nc->fields['entities_id']);
        $other = (int) (new Nonconformity())->add([
            'title' => 'PHPUNIT-AUTRE-CLIENT', 'entities_id' => $b, 'severity' => 'minor',
        ]);
        $this->assertGreaterThan(0, $other);
        $this->assertFalse($review->linkNonconformity($other));
        $this->assertSame([$ncId], $review->actionIds());

        $this->assertTrue($review->update([
            'id' => $id, 'participants' => 'Alice Exemple', 'conclusions' => 'Rien à signaler',
        ]));
        $this->assertTrue($review->getFromDB($id));
        $this->assertTrue($review->close());
        $this->assertTrue($review->getFromDB($id));
        $this->assertTrue($review->isFrozen());
        $frozen = json_decode((string) $review->fields['data'], true);
        $this->assertSame($ncId, $frozen['actions'][0]['id']);
        $this->assertFalse($review->unlinkNonconformity($ncId));
        $this->assertFalse($review->update(['id' => $id, 'conclusions' => 'autre']));
        $this->assertFalse($review->delete(['id' => $id], true));
        $this->assertStringStartsWith('%PDF', $review->renderPdf());
        $this->assertTrue($agreement->getFromDB((int) $agreement->getID()));
        $this->assertSame('2026-06-15', $agreement->fields['next_review_date']);
    }

    public function testUnreadableItemsAreNeverNamed(): void
    {
        $a = $this->createTestEntity(0, 'PHPUNIT-CLIENT-A');
        $ticket = $this->ticket($a, []);
        $this->assertSame('PHPUNIT-TICKET', ServiceCustomerScope::link(Ticket::class, $ticket)['name']);
        // Objet supprimé : le nom figé reste, sans lien.
        $this->assertSame(
            ['name' => 'PHPUNIT-FIGE', 'url' => ''],
            ServiceCustomerScope::link(Ticket::class, 99999999, 'PHPUNIT-FIGE')
        );
        $entities = $_SESSION['glpiactiveentities'];
        try {
            $_SESSION['glpiactiveentities'] = array_diff($entities, [$a]);
            $this->assertSame(
                ['name' => '', 'url' => ''],
                ServiceCustomerScope::link(Ticket::class, $ticket, 'PHPUNIT-TICKET')
            );
        } finally {
            $_SESSION['glpiactiveentities'] = $entities;
        }
    }

    public function testEvidenceCountsAgreementsReportsAndReviews(): void
    {
        $this->agreement($this->createTestEntity(0, 'PHPUNIT-CLIENT-A'));
        $rows = array_column(Iso20000GlpiEvidence::compute(3), null, 'key');
        $this->assertSame(['8.3.3'], $rows['service_agreements']['clauses']);
        $this->assertSame(['8.3.2'], $rows['service_reviews']['clauses']);
        $this->assertSame(['9.4'], $rows['service_reports']['clauses']);
        $this->assertGreaterThanOrEqual(1, (int) $rows['service_agreements']['lines'][0]['value']);
        // Échéance dépassée depuis 2025 : signalée.
        $this->assertGreaterThanOrEqual(1, (int) $rows['service_reports']['lines'][1]['value']);
    }
}
