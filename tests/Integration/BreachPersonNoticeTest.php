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

use GLPIKey;
use GlpiPlugin\Grcmanager\BreachExposure;
use GlpiPlugin\Grcmanager\NotificationTargetBreachExposure;
use GlpiPlugin\Grcmanager\Services\Breach\BreachMonitorResult;
use GlpiPlugin\Grcmanager\Services\Breach\PersonNotice;
use GlpiPlugin\Grcmanager\Services\Notification\MoCatalog;
use MassiveAction;
use Notification;
use NotificationEventMailing;
use Notification_NotificationTemplate;
use QueuedNotification;

/**
 * Issue #1960 : message à la personne concernée par une exposition. Rien n'est envoyé : les messages sont
 * lus dans la file d'attente. Données fictives ; aucun libellé traduit n'est écrit en dur.
 */
final class BreachPersonNoticeTest extends GrcmanagerIntegrationTestCase
{
    private const MAIL_SETTINGS = [
        'use_notifications'     => 1,
        'notifications_mailing' => 1,
        'admin_email'           => 'glpi@example.org',
        'from_email'            => 'glpi@example.org',
    ];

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

    private function enable(): void
    {
        global $DB;

        $DB->update('glpi_notifications', ['is_active' => 1], $this->notification());
    }

    /** @return array{itemtype: string, event: string} */
    private function notification(): array
    {
        return ['itemtype' => BreachExposure::class, 'event' => BreachExposure::PERSON_EVENT];
    }

    /** @param array<string, mixed> $extra */
    private function person(string $firstname, bool $withEmail = true, int $entity = 0, array $extra = []): int
    {
        global $DB;

        $usersId = $this->createTestUser($firstname, 'Phpu1960', $extra);
        $DB->delete('glpi_profiles_users', ['users_id' => $usersId]);
        $DB->insert('glpi_profiles_users', [
            'users_id' => $usersId, 'profiles_id' => 1, 'entities_id' => $entity, 'is_recursive' => 0,
        ]);
        if ($withEmail) {
            $DB->insert('glpi_useremails', [
                'users_id' => $usersId, 'email' => $this->email($firstname), 'is_default' => 1,
            ]);
        }

        return $usersId;
    }

    private function email(string $firstname): string
    {
        return strtolower($firstname) . '@phpu1960.example.org';
    }

    /** @param list<string> $classes */
    private function exposure(int $usersId, string $breach, array $classes = ['Usernames']): int
    {
        global $DB;

        $DB->insert(BreachExposure::getTable(), [
            'users_id'     => $usersId,
            'email'        => $usersId > 0 ? '' : 'inconnu@phpu1960.example.org',
            'breach_name'  => $breach,
            'breach_title' => $breach,
            'breach_date'  => '2020-01-02 00:00:00',
            'data_classes' => json_encode($classes),
            'status'       => BreachExposure::STATUS_NEW,
        ]);

        return (int) $DB->insertId();
    }

    /** @param array<int, list<int>> $byUser */
    private function found(array $byUser): BreachMonitorResult
    {
        $result = new BreachMonitorResult();
        $result->createdByUser = $byUser;
        $result->created = array_sum(array_map('count', $byUser));

        return $result;
    }

    /** @return list<array<string, mixed>> messages en file d'attente, texte déchiffré */
    private function mails(?string $firstname = null): array
    {
        global $DB;

        $where = $this->notification();
        if ($firstname !== null) {
            $where['recipient'] = $this->email($firstname);
        }
        $rows = [];
        foreach (
            $DB->request(['FROM' => QueuedNotification::getTable(), 'WHERE' => $where, 'ORDER' => 'id']) as $row
        ) {
            if (!empty($row['is_body_encrypted'])) {
                $row['body_text'] = (new GLPIKey())->decrypt($row['body_text']);
                $row['body_html'] = (new GLPIKey())->decrypt($row['body_html']);
            }
            $rows[] = $row;
        }

        return $rows;
    }

    private function sentDate(int $id): ?string
    {
        $exposure = new BreachExposure();
        $this->assertTrue($exposure->getFromDB($id));

        return $exposure->fields['date_user_notified'];
    }

    public function testNotificationIsInstalledDisabledWithThePersonAsOnlyTarget(): void
    {
        global $DB;

        $notification = new Notification();
        $this->assertTrue($notification->getFromDBByCrit($this->notification()));
        $this->assertSame(0, (int) $notification->fields['is_active']);
        $targets = array_column(iterator_to_array($DB->request([
            'FROM' => 'glpi_notificationtargets', 'WHERE' => ['notifications_id' => $notification->getID()],
        ]), false), 'items_id');
        $this->assertSame([NotificationTargetBreachExposure::TARGET_PERSON], array_map('intval', $targets));
        $this->assertFalse(PersonNotice::isEnabled());

        // La notification du RSSI reste active.
        $this->assertTrue($notification->getFromDBByCrit([
            'itemtype' => BreachExposure::class, 'event' => BreachExposure::NEW_EXPOSURES_EVENT,
        ]));
        $this->assertSame(1, (int) $notification->fields['is_active']);
    }

    public function testNothingIsSentWhileDisabledNorForExposuresAlreadyRecordedAfterwards(): void
    {
        $alice = $this->person('Alice');
        $old = $this->exposure($alice, 'PhpuOld');
        $this->assertSame(0, BreachExposure::announce($this->found([$alice => [$old]])));
        $this->assertSame([], $this->mails());

        $this->enable();
        $this->assertSame(0, BreachExposure::announce(new BreachMonitorResult()));
        $this->assertSame([], $this->mails(), 'activer n\'envoie rien');

        $new = $this->exposure($alice, 'PhpuNew');
        BreachExposure::announce($this->found([$alice => [$new]]));
        $mails = $this->mails('Alice');
        $this->assertCount(1, $mails);
        $this->assertStringContainsString('PhpuNew', $mails[0]['body_text']);
        $this->assertStringNotContainsString('PhpuOld', $mails[0]['body_text']);
        $this->assertNull($this->sentDate($old));
        $this->assertNotNull($this->sentDate($new));
    }

    public function testOneMessagePerPersonWithOnlyTheirOwnDataAndNeverTwice(): void
    {
        $this->enable();
        $alice = $this->person('Alice');
        $bob = $this->person('Bob');
        $mine = [$this->exposure($alice, 'PhpuOne', ['Passwords']), $this->exposure($alice, 'PhpuTwo')];
        $his = [$this->exposure($bob, 'PhpuThree')];
        $found = $this->found([$alice => $mine, $bob => $his]);

        $this->assertSame(0, BreachExposure::announce($found));
        $this->assertCount(2, $this->mails());
        $mail = $this->mails('Alice')[0];
        foreach (['body_text', 'body_html'] as $field) {
            $this->assertStringContainsString('PhpuOne', $mail[$field]);
            $this->assertStringContainsString('PhpuTwo', $mail[$field]);
            $this->assertStringNotContainsString('PhpuThree', $mail[$field]);
            $this->assertStringNotContainsString('##', $mail[$field]);
        }
        $this->assertStringNotContainsString('PhpuOne', $this->mails('Bob')[0]['body_text']);
        $this->assertNotSame($mail['name'], $this->mails('Bob')[0]['name'], 'objet selon les mots de passe');

        // Même passage rejoué, puis action du RSSI : plus aucun message.
        $this->assertSame(3, BreachExposure::announce($found));
        $results = PersonNotice::send($alice, $mine);
        $this->assertSame(array_fill_keys($mine, PersonNotice::ALREADY_SENT), $results);
        $this->assertCount(2, $this->mails());
        $this->assertSame(1, countElementsInTable('glpi_logs', [
            'itemtype' => BreachExposure::class, 'items_id' => $mine[0],
            'id_search_option' => BreachExposure::OPTION_NOTIFIED,
        ]), 'date d\'envoi dans l\'historique');
    }

    public function testAnExposureOfSomeoneElseIsNeverSentToThePerson(): void
    {
        $this->enable();
        $alice = $this->person('Alice');
        $other = $this->exposure($this->person('Bob'), 'PhpuThree');
        PersonNotice::send($alice, [$other]);
        $this->assertSame([], $this->mails());
        $this->assertNull($this->sentDate($other));
    }

    public function testExposuresWithoutUserOrAddressStayUnsentAndCounted(): void
    {
        $this->enable();
        $noMail = $this->person('Carol', false);
        $inactive = $this->person('Dave', true, 0, ['is_active' => 0]);
        $ids = [
            0         => [$this->exposure(0, 'PhpuA')],
            $noMail   => [$this->exposure($noMail, 'PhpuB')],
            $inactive => [$this->exposure($inactive, 'PhpuC')],
        ];
        $this->assertSame(PersonNotice::NO_USER, PersonNotice::obstacle(0));
        $this->assertSame(PersonNotice::NO_ADDRESS, PersonNotice::obstacle($noMail));
        $this->assertSame(PersonNotice::NO_USER, PersonNotice::obstacle($inactive));

        $this->assertSame(3, BreachExposure::announce($this->found($ids)));
        $this->assertSame([], $this->mails());
        foreach ($ids as [$id]) {
            $this->assertNull($this->sentDate($id));
        }

        // Balise du message au RSSI : nombre de personnes à joindre autrement.
        $target = new NotificationTargetBreachExposure(0, BreachExposure::NEW_EXPOSURES_EVENT, new BreachExposure());
        $data = $target->getForTemplate(BreachExposure::NEW_EXPOSURES_EVENT, [
            'new_count' => 4, 'unreached_count' => 3,
        ]);
        $this->assertSame('4', $data['##breachexposure.count##']);
        $this->assertSame('3', $data['##breachexposure.unreached##']);
    }

    public function testNoDateIsKeptWhenNoMessageIsCreated(): void
    {
        global $DB;

        $this->enable();
        $notification = new Notification();
        $this->assertTrue($notification->getFromDBByCrit($this->notification()));
        // Destinataire remplacé par l'administrateur : il ne reçoit jamais le détail d'une personne.
        $DB->update('glpi_notificationtargets', [
            'items_id' => Notification::GLOBAL_ADMINISTRATOR,
        ], ['notifications_id' => $notification->getID()]);
        $alice = $this->person('Alice');
        $id = $this->exposure($alice, 'PhpuOne');

        $this->assertSame([$id => PersonNotice::NOT_QUEUED], PersonNotice::send($alice, [$id]));
        $this->assertSame([], $this->mails());
        $this->assertNull($this->sentDate($id));
    }

    public function testOnlyThePersonIsAValidRecipientAndTheContentIsNotDisclosed(): void
    {
        $alice = $this->person('Alice');
        $target = new NotificationTargetBreachExposure(0, BreachExposure::PERSON_EVENT, new BreachExposure(), [
            'person_users_id' => $alice,
        ]);
        $target->setMode(Notification_NotificationTemplate::MODE_MAIL)->setEvent(NotificationEventMailing::class);
        $event = BreachExposure::PERSON_EVENT;
        $this->assertTrue($target->validateSendTo($event, ['users_id' => $alice]));
        $this->assertFalse($target->validateSendTo($event, ['users_id' => 2], true));
        $this->assertFalse($target->validateSendTo($event, ['email' => 'rssi@example.org'], true));
        $this->assertFalse($target->canNotificationContentBeDisclosed($event));
        $this->assertTrue($target->canNotificationContentBeDisclosed(BreachExposure::NEW_EXPOSURES_EVENT));
    }

    public function testDataTypesFollowTheLanguageOfTheRecipient(): void
    {
        $this->enable();
        $alice = $this->person('Alice', true, 0, ['language' => 'it_IT']);
        PersonNotice::send($alice, [$this->exposure($alice, 'PhpuOne', ['Usernames', 'Phpu unknown type'])]);
        $text = $this->mails('Alice')[0]['body_text'];
        $this->assertStringContainsString(MoCatalog::translator('it_IT')('Usernames'), $text);
        $this->assertStringContainsString('Phpu unknown type', $text, 'type inconnu gardé tel quel');
    }

    public function testAPersonOfASubEntityIsReached(): void
    {
        $this->enable();
        $entity = $this->createTestEntity(0, 'PHPU1960');
        $alice = $this->person('Alice', true, $entity);
        $id = $this->exposure($alice, 'PhpuOne');
        $this->assertSame([$id => PersonNotice::SENT], PersonNotice::send($alice, [$id]));
    }

    private function massive(): MassiveAction
    {
        return new class extends MassiveAction {
            /** @var array<int, int> */
            public array $log = [];
            /** @var list<string> */
            public array $messages = [];

            public function __construct()
            {
            }

            public function getAction()
            {
                return BreachExposure::MASSIVE_ACTION;
            }

            public function itemDone($itemtype, $id, $result)
            {
                foreach ((array) $id as $single) {
                    $this->log[(int) $single] = $result;
                }
            }

            public function addMessage($message)
            {
                $this->messages[] = (string) $message;
            }
        };
    }

    public function testMassiveActionSendsExistingExposuresOnRequest(): void
    {
        $key = BreachExposure::class . MassiveAction::CLASS_ACTION_SEPARATOR . BreachExposure::MASSIVE_ACTION;
        $this->assertArrayHasKey($key, (new BreachExposure())->getSpecificMassiveActions());
        $alice = $this->person('Alice');
        $ids = [$this->exposure($alice, 'PhpuOne'), $this->exposure($alice, 'PhpuTwo')];
        $orphan = $this->exposure(0, 'PhpuOne');

        $off = $this->massive();
        BreachExposure::processMassiveActionsForOneItemtype($off, new BreachExposure(), $ids);
        $this->assertSame(array_fill_keys($ids, MassiveAction::ACTION_KO), $off->log, 'événement inactif');
        $this->assertCount(1, $off->messages);

        $this->enable();
        $on = $this->massive();
        BreachExposure::processMassiveActionsForOneItemtype($on, new BreachExposure(), [...$ids, $orphan]);
        $this->assertSame(
            array_fill_keys($ids, MassiveAction::ACTION_OK) + [$orphan => MassiveAction::ACTION_KO],
            $on->log
        );
        $this->assertCount(1, $on->messages);
        $this->assertCount(1, $this->mails('Alice'), 'un message pour les deux expositions');

        ob_start();
        $this->assertTrue(BreachExposure::showMassiveActionsSubForm($on));
        $this->assertStringContainsString('name="massiveaction"', (string) ob_get_clean());
    }

    public function testMassiveActionNeedsTheUpdateRightAndTheEntityOfThePerson(): void
    {
        $this->enable();
        $entity = $this->createTestEntity(0, 'PHPU1960');
        $id = $this->exposure($this->person('Alice', true, $entity), 'PhpuOne');

        // Droit de modifier le registre, mais aucune entité commune avec la personne.
        $_SESSION['glpiactiveentities'] = [987654];
        $_SESSION['glpiactive_entity'] = 987654;
        $this->assertSame([[], [$id]], BreachExposure::groupByPerson([$id]));

        $_SESSION['glpiactiveentities'] = [0, $entity];
        $_SESSION['glpiactive_entity'] = 0;
        $_SESSION['glpiactiveprofile'][BreachExposure::RIGHTNAME] = READ;
        $denied = $this->massive();
        BreachExposure::processMassiveActionsForOneItemtype($denied, new BreachExposure(), [$id]);
        $this->assertSame([$id => MassiveAction::ACTION_NORIGHT], $denied->log);
        $this->assertSame([], $this->mails());
        $key = BreachExposure::class . MassiveAction::CLASS_ACTION_SEPARATOR . BreachExposure::MASSIVE_ACTION;
        $this->assertArrayNotHasKey($key, (new BreachExposure())->getSpecificMassiveActions());
    }

    public function testTheSentDateCannotBeEntered(): void
    {
        $id = $this->exposure($this->person('Alice'), 'PhpuOne');
        (new BreachExposure())->update(['id' => $id, 'date_user_notified' => '2001-02-03 04:05:06']);
        $this->assertNull($this->sentDate($id));
    }
}
