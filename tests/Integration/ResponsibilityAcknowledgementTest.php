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

use GlpiPlugin\Grcmanager\Install\ResponsibilityAcknowledgementTables;
use GlpiPlugin\Grcmanager\ResponsibilityAcknowledgement;
use GlpiPlugin\Grcmanager\ResponsibilityActivity;
use GlpiPlugin\Grcmanager\Services\Responsibility\AcknowledgementRules as Rules;
use GlpiPlugin\Grcmanager\Services\Responsibility\ResponsibilityRules as Roles;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;
use Group;
use Group_User;
use Notification;
use Profile_User;

/**
 * Issue #1414 : prise de connaissance des responsabilités par les personnes affectées, sur une
 * matrice fictive (deux utilisateurs, un groupe).
 */
final class ResponsibilityAcknowledgementTest extends GrcmanagerIntegrationTestCase
{
    private function member(string $firstname): int
    {
        $id = $this->createTestUser($firstname, 'Exemple');
        (new Profile_User())->add(['users_id' => $id, 'profiles_id' => 1, 'entities_id' => 0, 'is_recursive' => 1]);

        return $id;
    }

    private function activity(string $name): ResponsibilityActivity
    {
        $activity = new ResponsibilityActivity();
        $id = (int) $activity->add(['name' => $name, 'entities_id' => 0, 'is_recursive' => 1]);
        $this->assertGreaterThan(0, $id);
        $activity->getFromDB($id);

        return $activity;
    }

    private function assign(ResponsibilityActivity $activity, string $role, int $userId = 0, int $groupId = 0): void
    {
        $activity->update([
            'id' => $activity->getID(), '_add_role' => $role,
            '_add_users_id' => $userId, '_add_groups_id' => $groupId,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function person(int $usersId): array
    {
        foreach (ResponsibilityAcknowledgement::tracking()['people'] as $person) {
            if ($person['users_id'] === $usersId) {
                return $person;
            }
        }
        $this->fail('Personne absente du suivi.');
    }

    public function testEachPersonAcknowledgesOwnAssignmentsAndAChangeAsksAgain(): void
    {
        global $DB;

        $alice = $this->member('Alice');
        $bob = $this->member('Bob');
        $groupId = (int) (new Group())->add([
            'name' => 'PHPUnit équipe exploitation Exemple', 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        (new Group_User())->add(['groups_id' => $groupId, 'users_id' => $bob]);

        $backups = $this->activity('PHPUnit sauvegardes Exemple');
        $logs = $this->activity('PHPUnit revue des journaux Exemple');
        $this->assign($backups, Roles::ROLE_ACCOUNTABLE, $alice);
        $this->assign($backups, Roles::ROLE_RESPONSIBLE, 0, $groupId);
        $this->assign($logs, Roles::ROLE_INFORMED, $alice);

        // Alice voit ses deux activités, Bob la sienne, par le groupe.
        $mine = ResponsibilityAcknowledgement::mySummary($alice);
        $this->assertNotNull($mine);
        $this->assertSame(Rules::STATUS_PENDING, $mine['status']);
        $this->assertCount(2, $mine['rows']);
        $bobRows = ResponsibilityAcknowledgement::mySummary($bob)['rows'] ?? [];
        $this->assertCount(1, $bobRows);
        $this->assertSame(['PHPUnit équipe exploitation Exemple'], $bobRows[0]['groups']);
        $this->assertNull(ResponsibilityAcknowledgement::mySummary($this->member('Chloé')));

        // Tâche dans « Mon espace GRC ».
        $sources = array_column(MySpaceProvider::items($alice, date('Y-m-d')), 'source');
        $this->assertContains('responsibility_acknowledgement', $sources);

        // Une empreinte qui n'est pas la version actuelle (celle d'un autre) est refusée.
        $bobFingerprint = (string) ResponsibilityAcknowledgement::mySummary($bob)['fingerprint'];
        $this->assertNotSame('', ResponsibilityAcknowledgement::acknowledge($alice, $bobFingerprint));
        $this->assertNotSame('', ResponsibilityAcknowledgement::acknowledge($alice, ''));

        $this->assertSame('', ResponsibilityAcknowledgement::acknowledge($alice, (string) $mine['fingerprint']));
        // Une seconde confirmation de la même version n'ajoute rien.
        $this->assertSame('', ResponsibilityAcknowledgement::acknowledge($alice, (string) $mine['fingerprint']));
        $rows = iterator_to_array($DB->request([
            'FROM' => ResponsibilityAcknowledgementTables::ACKNOWLEDGEMENTS, 'WHERE' => ['users_id' => $alice],
        ]), false);
        $this->assertCount(1, $rows);
        $this->assertSame(2, (int) $rows[0]['activities_count']);
        $snapshot = json_decode((string) $rows[0]['assignments'], true);
        $this->assertCount(2, $snapshot['pairs']);
        $this->assertNotEmpty($rows[0]['date_acknowledged']);

        $this->assertSame(Rules::STATUS_ACKNOWLEDGED, ResponsibilityAcknowledgement::mySummary($alice)['status']);
        $this->assertNotContains(
            'responsibility_acknowledgement',
            array_column(MySpaceProvider::items($alice, date('Y-m-d')), 'source')
        );
        $this->assertSame(Rules::STATUS_ACKNOWLEDGED, $this->person($alice)['status']);
        $this->assertSame(Rules::STATUS_PENDING, $this->person($bob)['status']);
        $tracking = ResponsibilityAcknowledgement::tracking();
        $this->assertGreaterThanOrEqual(2, $tracking['total']);
        $this->assertNotNull($tracking['rate']);

        // Une nouvelle affectation redemande une prise de connaissance, l'activité ajoutée signalée.
        $this->assign($logs, Roles::ROLE_RESPONSIBLE, $alice);
        $mine = ResponsibilityAcknowledgement::mySummary($alice);
        $this->assertSame(Rules::STATUS_CHANGED, $mine['status']);
        $this->assertSame([false, true], array_column($mine['rows'], 'is_new'));
        $this->assertSame(Rules::STATUS_CHANGED, $this->person($alice)['status']);

        // Le PDF reprend le taux et les personnes en attente.
        $this->assertStringContainsString('Bob', ResponsibilityActivity::renderPdf());
    }

    public function testReminderNotificationIsCreatedDisabled(): void
    {
        $notification = new Notification();
        $this->assertTrue($notification->getFromDBByCrit([
            'itemtype' => ResponsibilityAcknowledgement::class,
            'event'    => ResponsibilityAcknowledgement::REMINDER_EVENT,
        ]));
        $this->assertSame(0, (int) $notification->fields['is_active']);
        $this->assertFalse(ResponsibilityAcknowledgement::canRemind());
        $this->assertSame(-1, ResponsibilityAcknowledgement::sendReminders());
    }
}
