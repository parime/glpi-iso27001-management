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

use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\MySpace;
use GlpiPlugin\Grcmanager\Navigation\Section\RiskSection;
use GlpiPlugin\Grcmanager\NotificationTargetReportedRisk;
use GlpiPlugin\Grcmanager\ReportedRisk;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\Notification\NotificationTemplateDefaults;
use GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification;
use GlpiPlugin\Grcmanager\Services\Risk\ReportedRiskRules as Rules;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;
use Notification;
use QueuedNotification;

/**
 * Issue #1958 : un risque signalé prévient les personnes qui peuvent le trier dans son entité, et
 * attend dans leur « Mon espace GRC ». Rien n'est envoyé : les messages sont lus dans la file
 * d'attente. Aucun libellé traduit n'est comparé.
 */
final class ReportedRiskNotificationTest extends GrcmanagerIntegrationTestCase
{
    private const MAIL_SETTINGS = [
        'use_notifications'     => 1,
        'notifications_mailing' => 1,
        'admin_email'           => 'glpi@example.org',
        'from_email'            => 'glpi@example.org',
    ];
    private const TRIAGE = READ | CREATE | UPDATE;
    private const TITLE = 'PHPU1958 porte';
    private const DESCRIPTION = 'PHPU1958 situation <script>alert(1958)</script>';

    /** @var array<string, mixed> */
    private array $savedSettings = [];
    /** @var array<string, mixed> */
    private array $savedSession = [];

    protected function setUp(): void
    {
        global $CFG_GLPI;

        parent::setUp();
        foreach (self::MAIL_SETTINGS as $key => $value) {
            $this->savedSettings[$key] = $CFG_GLPI[$key] ?? null;
            $CFG_GLPI[$key] = $value;
        }
        $this->savedSession = $_SESSION;
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI;

        foreach ($this->savedSettings as $key => $value) {
            $CFG_GLPI[$key] = $value;
        }
        $_SESSION = $this->savedSession;
        parent::tearDown();
    }

    private function profile(string $name, int $rights): int
    {
        global $DB;

        $id = (int) (new \Profile())->add(['name' => 'PHPU1958 ' . $name, 'interface' => 'central']);
        $this->assertGreaterThan(0, $id);
        $DB->updateOrInsert('glpi_profilerights', ['rights' => $rights], [
            'profiles_id' => $id, 'name' => Risk::RIGHTNAME,
        ]);

        return $id;
    }

    /** @param list<array{int, int}> $profiles couples profil, entité (attribution non récursive) */
    private function person(string $firstname, array $profiles): int
    {
        global $DB;

        $usersId = $this->createTestUser($firstname, 'Phpu1958');
        $DB->delete('glpi_profiles_users', ['users_id' => $usersId]);
        foreach ($profiles as [$profileId, $entityId]) {
            $DB->insert('glpi_profiles_users', [
                'users_id' => $usersId, 'profiles_id' => $profileId, 'entities_id' => $entityId, 'is_recursive' => 0,
            ]);
        }
        $DB->insert('glpi_useremails', [
            'users_id' => $usersId, 'email' => $this->email($firstname), 'is_default' => 1,
        ]);

        return $usersId;
    }

    private function email(string $firstname): string
    {
        return strtolower($firstname) . '@phpu1958.example.org';
    }

    /** Signalement déposé dans $entityId par le compte de la session. */
    private function report(int $entityId): int
    {
        $_SESSION['glpiactive_entity'] = $entityId;
        $result = ReportedRisk::submit((int) $_SESSION['glpiID'], [
            'name' => self::TITLE, 'description' => self::DESCRIPTION, 'severity' => Rules::SEVERITY_HIGH,
        ]);
        $this->assertNull($result['error']);

        return $result['id'];
    }

    /** @return list<array<string, mixed>> messages en file d'attente pour cette personne */
    private function mails(string $firstname): array
    {
        global $DB;

        return array_values(iterator_to_array($DB->request([
            'FROM'  => QueuedNotification::getTable(),
            'WHERE' => ['itemtype' => ReportedRisk::class, 'recipient' => $this->email($firstname)],
            'ORDER' => 'id',
        ])));
    }

    /** @return list<int> identifiants des signalements montrés dans « Mon espace GRC » */
    private function waiting(int $rights): array
    {
        $saved = $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME] ?? 0;
        $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME] = $rights;
        try {
            $items = MySpaceProvider::items((int) $_SESSION['glpiID'], date('Y-m-d'));
        } finally {
            $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME] = $saved;
        }

        return array_values(array_column(array_filter(
            $items,
            static fn (array $item): bool => $item['source'] === 'reported_risk'
        ), 'id'));
    }

    private function notification(string $event): Notification
    {
        $notification = new Notification();
        $this->assertTrue($notification->getFromDBByCrit(['itemtype' => ReportedRisk::class, 'event' => $event]));

        return $notification;
    }

    /** @return list<int> */
    private function targets(Notification $notification): array
    {
        global $DB;

        return array_map('intval', array_column(iterator_to_array($DB->request([
            'FROM' => 'glpi_notificationtargets', 'WHERE' => ['notifications_id' => $notification->getID()],
        ]), false), 'items_id'));
    }

    public function testOnlyPeopleWhoCanTriageInTheEntityAreNotified(): void
    {
        $entityA = $this->createTestEntity(0, 'PHPU1958 A');
        $entityB = $this->createTestEntity(0, 'PHPU1958 B');
        $triage = $this->profile('tri', self::TRIAGE);
        $reader = $this->profile('lecture', READ);
        $creator = $this->profile('creation', READ | CREATE);
        $updater = $this->profile('modification', READ | UPDATE);
        $none = $this->profile('aucun', 0);
        $this->person('Alice', [[$triage, $entityA]]);
        $this->person('Bob', [[$triage, $entityB]]);
        $this->person('Carol', [[$reader, $entityA]]);
        // Droits répartis sur deux profils : aucun des deux ne permet de trier.
        $this->person('Dave', [[$creator, $entityA], [$updater, $entityA]]);
        // Peut trier dans B seulement, simple lecteur dans A.
        $this->person('Erin', [[$triage, $entityB], [$reader, $entityA]]);
        $this->person('Frank', [[$none, $entityA]]);

        $this->assertContains($triage, ReportedRisk::triageProfiles());
        $this->assertSame([], array_intersect([$reader, $creator, $updater, $none], ReportedRisk::triageProfiles()));

        $this->report($entityA);
        $this->assertCount(1, $this->mails('Alice'));
        foreach (['Bob', 'Carol', 'Dave', 'Erin', 'Frank'] as $firstname) {
            $this->assertSame([], $this->mails($firstname), $firstname);
        }
    }

    /** Une cible ajoutée par l'administrateur n'ouvre pas le registre à qui ne peut pas le lire. */
    public function testATargetAddedByTheAdministratorStillNeedsToReadTheRegister(): void
    {
        global $DB;

        $entity = $this->createTestEntity(0, 'PHPU1958 A');
        $reader = $this->profile('lecture', READ);
        $none = $this->profile('aucun', 0);
        $this->person('Carol', [[$reader, $entity]]);
        $this->person('Frank', [[$none, $entity]]);
        foreach ([$reader, $none] as $profileId) {
            $DB->insert('glpi_notificationtargets', [
                'notifications_id' => $this->notification(ReportedRisk::REPORTED_EVENT)->getID(),
                'type'             => Notification::PROFILE_TYPE,
                'items_id'         => $profileId,
            ]);
        }

        $this->report($entity);
        $this->assertCount(1, $this->mails('Carol'));
        $this->assertSame([], $this->mails('Frank'));
    }

    public function testTheMessageHasNoDetailByDefaultAndLeadsToTheReport(): void
    {
        $entity = $this->createTestEntity(0, 'PHPU1958 A');
        $this->person('Alice', [[$this->profile('tri', self::TRIAGE), $entity]]);

        SensitiveNotification::setMinimal(true);
        $minimal = $this->report($entity);
        SensitiveNotification::setMinimal(false);
        $full = $this->report($entity);

        $mails = $this->mails('Alice');
        $this->assertSame([$minimal, $full], array_map('intval', array_column($mails, 'items_id')));
        foreach ($mails as $mail) {
            $this->assertStringContainsString(
                ReportedRisk::getReportAbsoluteURL((int) $mail['items_id']),
                $mail['body_text']
            );
            $this->assertStringNotContainsString('##', $mail['name'] . $mail['body_text'] . $mail['body_html']);
        }
        $this->assertStringNotContainsString(self::TITLE, $mails[0]['name'] . $mails[0]['body_text']);
        $this->assertStringNotContainsString('situation', $mails[0]['body_text'] . $mails[0]['body_html']);
        $this->assertStringContainsString((string) $minimal, $mails[0]['name']);
        $this->assertStringContainsString(self::TITLE, $mails[1]['name']);
        $this->assertStringContainsString('situation', $mails[1]['body_text']);
        $this->assertStringNotContainsString('<script>alert(1958)', $mails[1]['body_html']);
    }

    /** Déjà en place (issue #872) : la personne qui a signalé est prévenue de la décision. */
    public function testTheAuthorIsStillInformedOfTheDecisionOnly(): void
    {
        global $DB;

        $entity = $this->createTestEntity(0, 'PHPU1958 A');
        $author = $this->person('Grace', [[$this->profile('aucun', 0), $entity]]);
        $id = $this->report($entity);
        $DB->update(ReportedRisk::getTable(), ['users_id' => $author], ['id' => $id]);
        $this->assertSame([], $this->mails('Grace'));

        $this->assertNull(ReportedRisk::decide($id, Rules::STATUS_REJECTED, 'PHPU1958 motif')['error']);
        $mails = $this->mails('Grace');
        $this->assertCount(1, $mails);
        $this->assertStringContainsString('PHPU1958 motif', $mails[0]['body_text']);
        $this->assertStringNotContainsString(ReportedRisk::getSearchURL(false), $mails[0]['body_text']);
    }

    public function testTheReportWaitsInMySpaceOnlyForPeopleWhoCanTriageIt(): void
    {
        $entityA = $this->createTestEntity(0, 'PHPU1958 A');
        $entityB = $this->createTestEntity(0, 'PHPU1958 B');
        $id = $this->report($entityA);
        $other = $this->report($entityB);
        $_SESSION['glpiactiveentities'] = [$entityA];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityA]);

        $this->assertSame([$id], $this->waiting(self::TRIAGE), 'pas celui de l\'autre entité');
        $this->assertNotContains($other, $this->waiting(self::TRIAGE));
        foreach ([0, READ, READ | CREATE, READ | UPDATE, CREATE | UPDATE] as $rights) {
            $this->assertSame([], $this->waiting($rights), "droits $rights");
        }

        $items = array_values(array_filter(
            MySpaceProvider::items((int) $_SESSION['glpiID'], date('Y-m-d')),
            static fn (array $item): bool => $item['source'] === 'reported_risk'
        ));
        $this->assertSame(self::TITLE, $items[0]['name']);
        $this->assertSame(ReportedRisk::getReportURL($id), $items[0]['url']);
        $this->assertArrayHasKey('reported_risk', MySpace::getSources());
        $this->assertContains('reported_risk', RiskSection::todoSources());

        // Compteur du menu et liste à jour dès la décision.
        $before = MySpace::pendingCount();
        $this->assertNull(ReportedRisk::decide($id, Rules::STATUS_REJECTED, 'PHPU1958 motif')['error']);
        $this->assertSame([], $this->waiting(self::TRIAGE));
        $this->assertSame($before - 1, MySpace::pendingCount());
    }

    /** Mise à jour d'une instance qui n'a que la notification de décision, désactivée par l'administrateur. */
    public function testAnUpgradeCreatesTheNotificationOnceAndKeepsTheOther(): void
    {
        global $DB;

        $decided = $this->notification(ReportedRisk::DECIDED_EVENT);
        $DB->update('glpi_notifications', ['is_active' => 0], ['id' => $decided->getID()]);
        $old = $this->notification(ReportedRisk::REPORTED_EVENT);
        $oldId = $old->getID();
        $this->assertTrue($old->delete(['id' => $oldId], true));

        $seed = new \ReflectionMethod(Installer::class, 'seedPluginNotifications');
        $seed->invoke(new Installer());
        $seed->invoke(new Installer());

        $created = $this->notification(ReportedRisk::REPORTED_EVENT);
        $this->assertNotSame($oldId, $created->getID());
        $this->assertSame(1, countElementsInTable('glpi_notifications', [
            'itemtype' => ReportedRisk::class, 'event' => ReportedRisk::REPORTED_EVENT,
        ]));
        $this->assertSame(1, (int) $created->fields['is_active']);
        $this->assertSame(1, (int) $created->fields['is_recursive']);
        $this->assertSame([NotificationTargetReportedRisk::TARGET_TRIAGERS], $this->targets($created));
        $link = $DB->request([
            'FROM' => 'glpi_notifications_notificationtemplates', 'WHERE' => ['notifications_id' => $created->getID()],
        ])->current();
        $this->assertIsArray($link);
        $this->assertSame(1 + count(NotificationTemplateDefaults::LANGUAGES), countElementsInTable(
            'glpi_notificationtemplatetranslations',
            ['notificationtemplates_id' => $link['notificationtemplates_id']]
        ));

        $kept = $this->notification(ReportedRisk::DECIDED_EVENT);
        $this->assertSame($decided->getID(), $kept->getID());
        $this->assertSame(0, (int) $kept->fields['is_active']);
        $this->assertSame([NotificationTargetReportedRisk::TARGET_AUTHOR], $this->targets($kept));
    }
}
