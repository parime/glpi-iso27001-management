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

use GlpiPlugin\Grcmanager\HomeBanners;
use GlpiPlugin\Grcmanager\Install\TrainingProgrammeTables;
use GlpiPlugin\Grcmanager\NotificationTargetTraining;
use GlpiPlugin\Grcmanager\Training;
use GlpiPlugin\Grcmanager\TrainingCycle;
use GlpiPlugin\Grcmanager\TrainingQuiz;
use GlpiPlugin\Grcmanager\TrainingReminder;
use Notification;
use Preference;
use QueuedNotification;
use Session;

/**
 * Issue #1956 : message à l'inscription (personnes nouvellement inscrites seulement), « Mes
 * formations » avec l'accès au contenu, rappel sur l'accueil des deux interfaces. Rien n'est envoyé :
 * les messages sont lus dans la file d'attente. Aucun libellé traduit n'est comparé.
 */
final class TrainingEnrolmentTest extends GrcmanagerIntegrationTestCase
{
    private const MAIL_SETTINGS = [
        'use_notifications'     => 1,
        'notifications_mailing' => 1,
        'admin_email'           => 'glpi@example.org',
        'from_email'            => 'glpi@example.org',
    ];
    private const URL = 'https://formation.example.org/module?id=1956&lang=fr';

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

    /** Compte fictif avec le seul profil Self-Service (1), qui n'a aucun droit sur le plugin. */
    private function person(string $firstname): int
    {
        global $DB;

        $usersId = $this->createTestUser($firstname, 'Phpu1956');
        $DB->delete('glpi_profiles_users', ['users_id' => $usersId]);
        $DB->insert('glpi_profiles_users', [
            'users_id' => $usersId, 'profiles_id' => 1, 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $DB->insert('glpi_useremails', [
            'users_id' => $usersId, 'email' => $this->email($firstname), 'is_default' => 1,
        ]);

        return $usersId;
    }

    private function email(string $firstname): string
    {
        return strtolower($firstname) . '@phpu1956.example.org';
    }

    /** @param array<string, mixed> $input */
    private function training(array $input): int
    {
        $id = (int) (new Training())->add($input + [
            'title' => 'PHPU1956', 'entities_id' => 0, 'is_recursive' => 1, 'format' => 'e_learning',
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function day(int $offset): string
    {
        return date('Y-m-d', (int) strtotime(sprintf('%+d days', $offset)));
    }

    /** @return list<array<string, mixed>> messages en file d'attente pour cette personne */
    private function mails(string $firstname): array
    {
        global $DB;

        return array_values(iterator_to_array($DB->request([
            'FROM'  => QueuedNotification::getTable(),
            'WHERE' => ['itemtype' => Training::class, 'recipient' => $this->email($firstname)],
            'ORDER' => 'id',
        ])));
    }

    private function addQuestion(int $trainingId): void
    {
        global $DB;

        $DB->insert(TrainingProgrammeTables::QUESTIONS, [
            'plugin_grcmanager_trainings_id' => $trainingId, 'theme' => '', 'question' => 'PHPU1956 ?',
            'choices' => json_encode(['A', 'B']), 'correct_choice' => 0, 'is_active' => 1,
        ]);
    }

    /** Affichage vu par une personne, en interface simplifiée ou standard. */
    private function seenBy(int $usersId, callable $display, string $interface = 'helpdesk'): string
    {
        $_SESSION['glpiID'] = $usersId;
        $_SESSION['glpiactiveprofile'] = ['id' => 1, 'interface' => $interface];
        ob_start();
        try {
            $display();
        } finally {
            $html = (string) ob_get_clean();
            $_SESSION = $this->savedSession;
        }

        return $html;
    }

    private function myTrainings(int $usersId): string
    {
        return $this->seenBy($usersId, static function (): void {
            TrainingQuiz::displayTabContentForItem(new Preference());
        });
    }

    public function testNotificationIsInstalledActiveWithItsOwnTarget(): void
    {
        global $DB;

        $notification = new Notification();
        $this->assertTrue($notification->getFromDBByCrit([
            'itemtype' => Training::class, 'event' => Training::ENROLMENT_EVENT,
        ]));
        $this->assertSame(1, (int) $notification->fields['is_active']);
        $targets = array_column(iterator_to_array($DB->request([
            'FROM' => 'glpi_notificationtargets', 'WHERE' => ['notifications_id' => $notification->getID()],
        ]), false), 'items_id');
        $this->assertSame([NotificationTargetTraining::TARGET_NEW_PARTICIPANTS], array_map('intval', $targets));
    }

    public function testOnlyNewlyEnrolledPeopleAreNotifiedOnce(): void
    {
        $alice = $this->person('Alice');
        $bob = $this->person('Bob');
        $id = $this->training([
            'participants' => [$alice], 'location' => self::URL, 'description' => 'PHPU1956-DESCRIPTION',
        ]);
        $this->assertCount(1, $this->mails('Alice'));
        $mail = $this->mails('Alice')[0];
        $this->assertStringContainsString('PHPU1956', $mail['name']);
        $this->assertStringContainsString('PHPU1956-DESCRIPTION', $mail['body_text']);
        $this->assertStringContainsString(self::URL, $mail['body_text']);
        $this->assertStringContainsString('href="' . htmlspecialchars(self::URL) . '"', $mail['body_html']);
        $this->assertStringContainsString(TrainingQuiz::getMyTrainingsURL(), $mail['body_text']);
        $this->assertStringNotContainsString('##', $mail['body_text'] . $mail['body_html']);

        // Fiche réenregistrée telle quelle, puis avec une personne de plus.
        (new Training())->update(['id' => $id, 'title' => 'PHPU1956 bis', 'participants' => [$alice]]);
        (new Training())->update(['id' => $id, 'title' => 'PHPU1956 ter']);
        $this->assertCount(1, $this->mails('Alice'));
        (new Training())->update(['id' => $id, 'participants' => [$alice, $bob]]);
        $this->assertCount(1, $this->mails('Alice'));
        $this->assertCount(1, $this->mails('Bob'));
    }

    public function testAnUnsafeLinkIsNeverClickableAndThePresenceOfAQuizIsSaid(): void
    {
        $main = $this->training([]);
        $this->addQuestion($main);
        $this->person('Alice');
        $alice = $this->person('Carol');
        $this->training([
            'plugin_grcmanager_trainings_id' => $main, 'participants' => [$alice],
            'location' => 'javascript:alert(1956)',
        ]);
        $mail = $this->mails('Carol')[0];
        $this->assertStringNotContainsString('href="javascript', $mail['body_html']);
        // Lien du quiz et lien « Mes formations ».
        $this->assertSame(2, substr_count($mail['body_text'], TrainingQuiz::getMyTrainingsURL()));

        $html = $this->myTrainings($alice);
        $this->assertStringContainsString('javascript:alert(1956)', $html, 'affiché comme un texte');
        $this->assertDoesNotMatchRegularExpression('/href=["\']\s*javascript/i', $html);
        $this->assertDoesNotMatchRegularExpression('/target=["\']_blank/', $html);
    }

    public function testAPastTrainingNotifiesNobody(): void
    {
        $alice = $this->person('Alice');
        $this->training(['participants' => [$alice], 'date_delivered' => $this->day(-1)]);
        $this->assertSame([], $this->mails('Alice'));
        $this->training(['participants' => [$alice], 'date_delivered' => $this->day(0)]);
        $this->assertCount(1, $this->mails('Alice'));
    }

    public function testACycleNotifiesItsParticipantsWithTheDueDateAndTheProgrammeDoesNot(): void
    {
        $alice = $this->person('Alice');
        $programme = $this->training([]);
        TrainingCycle::saveSettings($programme, ['cycle_months' => 12, 'cycle_due_days' => 30]);
        (new Training())->update(['id' => $programme, 'participants' => [$alice]]);
        $this->assertSame([], $this->mails('Alice'), 'prévenue à l\'ouverture du cycle');
        $this->assertSame([], TrainingReminder::pending($alice));

        $session = TrainingCycle::open($programme, 0);
        $mails = $this->mails('Alice');
        $this->assertCount(1, $mails);
        $this->assertSame($session, (int) $mails[0]['items_id']);
        $due = (string) TrainingCycle::forSession($session)['date_due'];
        $this->assertStringContainsString(\Html::convDate($due), $mails[0]['body_text']);

        $pending = TrainingReminder::pending($alice);
        $this->assertSame([$session], array_column($pending, 'id'), 'la session du cycle, pas le programme');
        $this->assertSame($due, $pending[0]['due']);

        // Cycle rattrapé après son échéance : personne n'est prévenu.
        TrainingCycle::open($programme, 0, $this->day(-60));
        $this->assertCount(1, $this->mails('Alice'));
    }

    public function testMyTrainingsShowsTheTrainingAndItsAccessBeforeTheQuiz(): void
    {
        $alice = $this->person('Alice');
        $bob = $this->person('Bob');
        $id = $this->training([
            'participants' => [$alice], 'location' => self::URL, 'description' => "PHPU1956-INFO\n<b>x</b>",
        ]);
        $this->addQuestion($id);

        $html = $this->myTrainings($alice);
        $this->assertStringContainsString('PHPU1956-INFO', $html);
        $this->assertStringNotContainsString('<b>x</b>', $html);
        $this->assertStringContainsString('rel="noopener noreferrer"', $html);
        $access = strpos($html, 'href="' . htmlspecialchars(self::URL) . '"');
        $quiz = strpos($html, 'name="participations_id"');
        $this->assertNotFalse($access);
        $this->assertNotFalse($quiz);
        $this->assertLessThan($quiz, $access, 'accès au contenu avant le quiz');
        $this->assertStringNotContainsString('training.form.php', $html, 'aucun lien vers la fiche');
        $this->assertStringNotContainsString('PHPU1956', $this->myTrainings($bob));
    }

    public function testHomePageRemindsOnlyOnesOwnPendingTrainings(): void
    {
        global $DB;

        $alice = $this->person('Alice');
        $bob = $this->person('Bob');
        $first = $this->training(['title' => 'PHPU1956 <i>un</i>', 'participants' => [$alice]]);
        $second = $this->training([
            'title' => 'PHPU1956 deux', 'participants' => [$alice], 'date_delivered' => $this->day(5),
        ]);
        $missed = $this->training([
            'title' => 'PHPU1956 manquée', 'participants' => [$alice], 'format' => 'in_person',
            'date_delivered' => $this->day(-5),
        ]);
        $this->assertSame([$second, $first], array_column(TrainingReminder::pending($alice), 'id'));
        $this->assertSame([], TrainingReminder::pending(0));

        $home = static function (): void {
            HomeBanners::display();
        };
        foreach (['helpdesk', 'central'] as $interface) {
            $html = $this->seenBy($alice, $home, $interface);
            $this->assertSame(1, substr_count($html, 'grc-training-reminder'), $interface);
            $this->assertStringContainsString('PHPU1956 deux', $html);
            $this->assertStringNotContainsString('<i>un</i>', $html);
            $this->assertStringContainsString('/front/preference.php?forcetab=', $html);
            $this->assertStringNotContainsString('training.form.php', $html);
            $this->assertStringNotContainsString('grc-training-reminder', $this->seenBy($bob, $home, $interface));
        }

        // Une séance passée reste à faire tant que son quiz en ligne attend.
        $this->addQuestion($missed);
        $this->assertCount(3, TrainingReminder::pending($alice));

        $DB->update(Training::PARTICIPANTS_TABLE, ['completion_status' => 'completed'], ['users_id' => $alice]);
        $this->assertStringNotContainsString('grc-training-reminder', $this->seenBy($alice, $home));
        $this->assertSame($this->savedSession['glpiID'] ?? null, Session::getLoginUserID());
    }
}
