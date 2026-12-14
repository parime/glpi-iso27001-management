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

use GlpiPlugin\Grcmanager\AccessReview;
use GlpiPlugin\Grcmanager\ComplianceEvent;
use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Policy;

/**
 * Issue #1513 (couverture) : calendrier de conformité (#142). Les échéances des autres registres
 * (revues d'accès, politiques approuvées, obligations) y figurent avec leur responsable, seulement
 * dans les entités de la session et avec le droit du registre ; écran, export iCalendar, rappel
 * planifié unique par événement, valeurs de recherche échappées. Aucune assertion sur un libellé
 * traduit.
 */
final class ComplianceCalendarSourcesTest extends GrcmanagerIntegrationTestCase
{
    private const BEGIN = '2032-01-01 00:00:00';
    private const END = '2032-12-31 23:59:59';

    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        EntityPerimeter::reset();
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        EntityPerimeter::reset();
        unset($_SESSION['MESSAGE_AFTER_REDIRECT']);
        parent::tearDown();
    }

    /** @return array<string, int> */
    private function registers(int $entityId, int $owner): array
    {
        global $DB;

        $review = (int) (new AccessReview())->add([
            'name' => 'PHPU-1513-CAL-AR', 'entities_id' => $entityId, 'users_id' => $owner,
            'date_start' => '2032-03-01', 'due_date' => '2032-03-31',
        ]);
        $DB->insert(Policy::getTable(), [
            'title' => 'PHPU-1513-CAL-POL', 'status' => 'approved', 'next_review_date' => '2032-04-15',
            'users_id' => $owner, 'entities_id' => $entityId,
        ]);
        $policy = (int) $DB->insertId();
        $obligation = (int) (new ComplianceObligation())->add([
            'title' => 'PHPU-1513-CAL-OBL', 'entities_id' => $entityId, 'users_id' => $owner,
            'review_date' => '2032-05-20',
        ]);
        $this->assertGreaterThan(0, $review);
        $this->assertGreaterThan(0, $obligation);

        return ['access_review' => $review, 'policy' => $policy, 'obligation' => $obligation];
    }

    public function testDeadlinesOfTheOtherRegistersAreCollectedWithTheirOwner(): void
    {
        $owner = $this->createTestUser('PHPU1513', 'CalOwner');
        $ids = $this->registers(0, $owner);

        $uids = array_column(ComplianceEvent::collect(self::BEGIN, self::END, $owner), 'uid');
        foreach ($ids as $source => $id) {
            $this->assertContains($source . '-' . $id . '@grcmanager', $uids, $source);
        }
        $other = $this->createTestUser('PHPU1513', 'CalOther');
        $this->assertSame([], array_values(array_filter(
            array_column(ComplianceEvent::collect(self::BEGIN, self::END, $other), 'uid'),
            static fn (string $uid): bool => in_array($uid, array_map(
                static fn (string $s, int $i): string => $s . '-' . $i . '@grcmanager',
                array_keys($ids),
                $ids
            ), true)
        )), 'rien d\'un autre responsable');

        // Planning GLPI : échéances en lecture seule, lien vers la fiche.
        $planning = ComplianceEvent::populatePlanning(['who' => $owner, 'begin' => self::BEGIN, 'end' => self::END]);
        $this->assertArrayHasKey('grcmanager_access_review-' . $ids['access_review'] . '@grcmanager', $planning);
        foreach ($planning as $item) {
            $this->assertFalse($item['editable']);
            $this->assertStringContainsString('href', ComplianceEvent::displayPlanningItem($item, $owner));
        }
    }

    public function testDeadlinesStayWithinTheSessionEntitiesAndTheRightsOfEachRegister(): void
    {
        $owner = $this->createTestUser('PHPU1513', 'CalNorth');
        $north = $this->createTestEntity(0, 'PHPU-1513-CAL-NORTH');
        $south = $this->createTestEntity(0, 'PHPU-1513-CAL-SOUTH');
        EntityPerimeter::reset();
        $ids = $this->registers($north, $owner);
        $both = $_SESSION;

        $_SESSION['glpiactive_entity'] = $south;
        $_SESSION['glpiactiveentities'] = [$south];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$south]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
        $uids = array_column(ComplianceEvent::collect(self::BEGIN, self::END), 'uid');
        $this->assertNotContains('access_review-' . $ids['access_review'] . '@grcmanager', $uids);
        $this->assertNotContains('obligation-' . $ids['obligation'] . '@grcmanager', $uids);

        $_SESSION = $both;
        EntityPerimeter::reset();
        $_SESSION['glpiactiveprofile'][AccessReview::$rightname] = 0;
        $uids = array_column(ComplianceEvent::collect(self::BEGIN, self::END), 'uid');
        $this->assertNotContains('access_review-' . $ids['access_review'] . '@grcmanager', $uids, 'sans le droit');
    }

    public function testScreenExportAndReminders(): void
    {
        global $DB;

        $owner = (int) \Session::getLoginUserID();
        $soon = date('Y-m-d 09:00:00', strtotime('+10 days'));
        $event = new ComplianceEvent();
        $eventId = (int) $event->add(['event_type' => 'pentest', 'date_begin' => $soon, 'users_id' => $owner]);
        $this->assertGreaterThan(0, $eventId);

        ob_start();
        ComplianceEvent::showCalendar(true);
        ComplianceEvent::showCalendar(false);
        $this->assertNotSame('', (string) ob_get_clean());
        $ics = ComplianceEvent::exportIcs(true);
        $this->assertStringStartsWith('BEGIN:VCALENDAR', $ics);
        $this->assertStringContainsString('UID:event-' . $eventId . '@grcmanager', $ics);
        $this->assertStringContainsString('mine=1', ComplianceEvent::getIcsURL(true));
        $this->assertStringNotContainsString('mine=1', ComplianceEvent::getIcsURL(false));

        $this->assertArrayHasKey('description', ComplianceEvent::cronInfo('complianceeventreminder'));
        $this->assertSame([], ComplianceEvent::cronInfo('other'));
        $this->assertGreaterThanOrEqual(1, ComplianceEvent::runReminders(date('Y-m-d')));
        $this->assertNotNull($DB->request([
            'FROM' => ComplianceEvent::getTable(), 'WHERE' => ['id' => $eventId],
        ])->current()['date_notified'], 'rappel noté');
        $this->assertSame(0, ComplianceEvent::cronComplianceeventreminder(new \CronTask()), 'un seul rappel');

        $this->assertSame(
            htmlescape(ComplianceEvent::getEventTypes()['pentest']),
            ComplianceEvent::getSpecificValueToDisplay('event_type', 'pentest')
        );
        $this->assertSame('', ComplianceEvent::getSpecificValueToDisplay('status', ['status' => '<x>']));
        $select = ComplianceEvent::getSpecificValueToSelect('status', 's', 'planned');
        $this->assertStringContainsString('<select', $select);
        ob_start();
        $this->assertTrue($event->showForm($eventId));
        ob_end_clean();
    }
}
