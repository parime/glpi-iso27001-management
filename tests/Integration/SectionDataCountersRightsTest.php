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

use Computer;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\Maturity;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\NotificationTargetNonconformity;
use GlpiPlugin\Grcmanager\SecurityIncidentPostMortem;
use GlpiPlugin\Grcmanager\SecurityIncidentTicket;
use GlpiPlugin\Grcmanager\Training;
use NotificationTarget;
use PluginGrcmanagerSecurityIncident;
use PluginGrcmanagerSecurityIncident_Item;
use Ticket;

/**
 * Issue #1559 : petites données d'une rubrique montrées sans son droit. Score de maturité calculé
 * sous le droit de chaque rubrique, titre de l'audit absent de la notification de non-conformité,
 * éléments du post-mortem sous le droit de leur type, compteur des tickets liés limité aux tickets
 * lisibles. Aucune assertion ne dépend de la langue.
 */
final class SectionDataCountersRightsTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedProfile = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedProfile = $_SESSION['glpiactiveprofile'];
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;
        parent::tearDown();
    }

    /**
     * @param list<string> $rights droits retirés de la session
     */
    private function revoke(array $rights): void
    {
        foreach ($rights as $right) {
            $_SESSION['glpiactiveprofile'][$right] = 0;
        }
    }

    public function testMaturityComponentsFollowTheRightOfTheirSection(): void
    {
        $auditId = (int) (new Audit())->add([
            'title'        => 'PHPUnit 1559 audit',
            'status'       => 'completed',
            'actual_date'  => date('Y-m-d'),
            'planned_date' => date('Y-m-d'),
        ]);
        $ncId = (int) (new Nonconformity())->add([
            'title'    => 'PHPUnit 1559 non-conformité',
            'due_date' => date('Y-m-d', strtotime('-10 days')),
        ]);
        $incidentId = (int) (new PluginGrcmanagerSecurityIncident())->add([
            'name'        => 'PHPUnit 1559 incident',
            'entities_id' => 0,
            'content'     => 'x',
        ]);
        $this->assertGreaterThan(0, $auditId);
        $this->assertGreaterThan(0, $ncId);
        $this->assertGreaterThan(0, $incidentId);

        try {
            $all = Maturity::collect();
            $this->assertSame(100.0, $all['components']['audit']);
            $this->assertGreaterThanOrEqual(1, $all['penalties']['capa_overdue']);
            $this->assertGreaterThanOrEqual(1, $all['penalties']['incidents_open']);

            $this->revoke([
                Audit::RIGHTNAME, Nonconformity::RIGHTNAME, Training::RIGHTNAME, Evidence::RIGHTNAME,
                Control::RIGHTNAME, PluginGrcmanagerSecurityIncident::RIGHTNAME,
            ]);
            $restricted = Maturity::collect();
            foreach (['soa', 'evidence', 'audit', 'training'] as $component) {
                $this->assertNull($restricted['components'][$component], $component);
            }
            $this->assertSame(['capa_overdue' => 0, 'incidents_open' => 0], $restricted['penalties']);
            $this->assertSame([], $restricted['themes']);
            $this->assertSame(0, $restricted['facts']['audits_recent']);
            $this->assertSame(0, $restricted['facts']['training_total']);
            $this->assertSame(0, $restricted['facts']['evidence_total']);
            // Le score reste calculable : les composantes écartées ne comptent pas.
            $score = Maturity::current()['score'];
            $this->assertGreaterThanOrEqual(0, $score);
            $this->assertLessThanOrEqual(100, $score);
        } finally {
            $_SESSION['glpiactiveprofile'] = $this->savedProfile;
            (new Audit())->delete(['id' => $auditId], true);
            (new Nonconformity())->delete(['id' => $ncId], true);
            (new PluginGrcmanagerSecurityIncident())->delete(['id' => $incidentId], true);
        }
    }

    public function testNonconformityNotificationNeverCarriesTheAuditTitle(): void
    {
        $auditId = (int) (new Audit())->add([
            'title'        => 'PHPUnit 1559 audit confidentiel',
            'planned_date' => date('Y-m-d'),
        ]);
        $nc = new Nonconformity();
        $ncId = (int) $nc->add([
            'title'                       => 'PHPUnit 1559 constat',
            'plugin_grcmanager_audits_id' => $auditId,
        ]);
        $this->assertTrue($nc->getFromDB($ncId));

        try {
            $target = NotificationTarget::getInstance($nc, Nonconformity::CAPA_OVERDUE_EVENT);
            $this->assertNotFalse($target);
            $target->addDataForTemplate(Nonconformity::CAPA_OVERDUE_EVENT);
            $this->assertSame('#' . $auditId, $target->data['##nc.audit##']);
            $this->assertStringNotContainsString('PHPUnit 1559 audit confidentiel', $target->data['##nc.audit##']);
            $this->assertSame('', NotificationTargetNonconformity::auditReference(0));
            $this->assertSame('', NotificationTargetNonconformity::auditReference(99999999));
        } finally {
            $nc->delete(['id' => $ncId], true);
            (new Audit())->delete(['id' => $auditId], true);
        }
    }

    public function testPostMortemNamesOnlyTheItemsOfAReadableType(): void
    {
        $computerId = (int) (new Computer())->add(['name' => 'PHPUnit 1559 poste', 'entities_id' => 0]);
        $incident = new PluginGrcmanagerSecurityIncident();
        $incidentId = (int) $incident->add([
            'name' => 'PHPUnit 1559 post-mortem', 'entities_id' => 0, 'content' => 'x',
        ]);
        (new PluginGrcmanagerSecurityIncident_Item())->add([
            'plugin_grcmanager_securityincidents_id' => $incidentId,
            'itemtype'                               => Computer::class,
            'items_id'                               => $computerId,
        ]);
        $this->assertTrue($incident->getFromDB($incidentId));

        try {
            $assets = implode(' ', SecurityIncidentPostMortem::collect($incident)['assets']);
            $this->assertStringContainsString('PHPUnit 1559 poste', $assets);

            $this->revoke([Computer::$rightname]);
            $assets = implode(' ', SecurityIncidentPostMortem::collect($incident)['assets']);
            $this->assertStringNotContainsString('PHPUnit 1559 poste', $assets);
        } finally {
            $_SESSION['glpiactiveprofile'] = $this->savedProfile;
            $incident->delete(['id' => $incidentId], true);
            (new Computer())->delete(['id' => $computerId], true);
        }
    }

    public function testLinkedTicketsCounterOnlyCountsReadableTickets(): void
    {
        $ticketId = (int) (new Ticket())->add(['name' => 'PHPUnit 1559 ticket', 'content' => 'x', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $ticketId);

        try {
            $this->assertSame([$ticketId], SecurityIncidentTicket::readableTicketIds([$ticketId]));
            $this->revoke([Ticket::$rightname]);
            $this->assertSame([], SecurityIncidentTicket::readableTicketIds([$ticketId]));
        } finally {
            $_SESSION['glpiactiveprofile'] = $this->savedProfile;
            (new Ticket())->delete(['id' => $ticketId], true);
        }
    }
}
