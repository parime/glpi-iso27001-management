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

use GlpiPlugin\Grcmanager\AuditTeam;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlBlocker;
use GlpiPlugin\Grcmanager\ControlAutoTest;
use GlpiPlugin\Grcmanager\Install\ControlAutoTestTables;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\NotificationSupport;
use GlpiPlugin\Grcmanager\RiskIndicator;
use GlpiPlugin\Grcmanager\Services\Control\ControlAutoTestRules as Rules;
use Group;
use Group_User;
use Profile;
use Profile_User;
use QueuedNotification;
use Ticket;
use UserEmail;

/**
 * Issue #1440 : tests automatiques d'une mesure (règle sur un KRI, relevé, historique, escalade,
 * ticket et non-conformité seulement sur clic, droits).
 */
final class ControlAutoTestTest extends GrcmanagerIntegrationTestCase
{
    private const MAIL_SETTINGS = [
        'use_notifications'     => 1,
        'notifications_mailing' => 1,
        'admin_email'           => 'glpi@example.org',
        'from_email'            => 'glpi@example.org',
    ];

    /** @var array<string, mixed> */
    private array $session = [];

    /** @var array<string, mixed> */
    private array $savedSettings = [];

    private int $escalationBefore = 0;

    protected function setUp(): void
    {
        global $CFG_GLPI;

        parent::setUp();
        $this->session = $_SESSION;
        foreach (self::MAIL_SETTINGS as $key => $value) {
            $this->savedSettings[$key] = $CFG_GLPI[$key] ?? null;
            $CFG_GLPI[$key] = $value;
        }
        NotificationSupport::$forceCgaActive = false;
        AuditTeam::setCisoGroupId(0);
        $this->escalationBefore = ControlAutoTest::escalationDays();
        ControlAutoTest::saveEscalationDays(Rules::DEFAULT_ESCALATION_DAYS);
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI;

        foreach ($this->savedSettings as $key => $value) {
            $CFG_GLPI[$key] = $value;
        }
        NotificationSupport::$forceCgaActive = null;
        ControlAutoTest::saveEscalationDays($this->escalationBefore);
        $_SESSION = $this->session;
        parent::tearDown();
    }

    public function testTheTableAndTheDailyTaskAreInstalled(): void
    {
        global $DB;

        $this->assertTrue($DB->tableExists(ControlAutoTestTables::TESTS));
        $this->assertTrue($DB->tableExists(ControlAutoTestTables::RESULTS));
        $task = new \CronTask();
        $this->assertTrue($task->getFromDBbyName(ControlAutoTest::class, ControlAutoTest::CRON_NAME));
        foreach ([ControlAutoTest::EVENT_FAILED, ControlAutoTest::EVENT_ESCALATED] as $event) {
            $this->assertSame(1, countElementsInTable('glpi_notifications', [
                'itemtype' => Control::class, 'event' => $event,
            ]), 'Notification créée : ' . $event);
        }
    }

    public function testCreationRecordsAResultAndASecondCheckOfTheDayReplacesIt(): void
    {
        $control = $this->control('A.8.24');
        $kri = $this->kri();
        $kri->recordValue(12, date('Y-m-d'));

        $id = ControlAutoTest::createFor($control, [
            'plugin_grcmanager_riskindicators_id' => $kri->getID(),
            'name'                                => 'Postes chiffrés (fictif)',
            'fail_level'                          => Rules::FAIL_RED,
        ]);
        $this->assertGreaterThan(0, $id);
        $test = $this->fresh($id);
        $this->assertSame(Rules::FAILED, $test->fields['last_result']);
        $this->assertSame(date('Y-m-d'), $test->fields['failing_since']);
        $this->assertSame(Rules::NOTIFIED_OWNER, (int) $test->fields['notified_level']);
        $this->assertCount(1, ControlAutoTest::history($id));

        $kri->recordValue(3, date('Y-m-d'));
        $this->assertSame(Rules::PASSED, $test->evaluate(false));
        $history = ControlAutoTest::history($id);
        $this->assertCount(1, $history, 'Un seul relevé par jour.');
        $this->assertSame(Rules::PASSED, $history[0]['result']);
        $this->assertSame(Rules::FAIL_RED, $history[0]['fail_level'], 'Condition conservée avec le relevé.');
        $test = $this->fresh($id);
        $this->assertNull($test->fields['failing_since']);
        $this->assertSame(Rules::NOTIFIED_NONE, (int) $test->fields['notified_level']);
    }

    public function testOwnThresholdIsRequiredAndKeptInTheHistory(): void
    {
        $control = $this->control('A.8.24');
        $kri = $this->kri();
        $kri->recordValue(4, date('Y-m-d'));
        $before = countElementsInTable(ControlAutoTestTables::TESTS);
        $this->assertSame(0, ControlAutoTest::createFor($control, [
            'plugin_grcmanager_riskindicators_id' => $kri->getID(),
            'fail_level'                          => Rules::FAIL_THRESHOLD,
            'threshold'                           => '',
        ]), 'Seuil propre sans valeur : refusé.');
        $this->assertSame($before, countElementsInTable(ControlAutoTestTables::TESTS));

        $id = ControlAutoTest::createFor($control, [
            'plugin_grcmanager_riskindicators_id' => $kri->getID(),
            'fail_level'                          => Rules::FAIL_THRESHOLD,
            'threshold'                           => '4',
        ]);
        $test = $this->fresh($id);
        $this->assertSame(Rules::FAILED, $test->fields['last_result'], 'Seuil atteint dès l\'égalité.');
        $test->evaluate(true, $this->day(-2));
        $test->evaluate(true, $this->day(-1));
        $history = ControlAutoTest::history($id);
        $this->assertCount(3, $history, 'Un relevé par jour conservé.');
        $this->assertSame(4.0, (float) $history[0]['threshold']);
        $this->assertSame(1, (int) $history[1]['is_automatic']);
    }

    public function testOwnerThenCisoGroupAreWarnedAndNothingIsCorrectedAutomatically(): void
    {
        $profile = $this->profile([Control::RIGHTNAME => READ]);
        $tester = $this->user('Tess', 'Testeuse', $profile);
        $ciso = $this->user('Cyril', 'Rssi', $profile);
        $group = (int) (new Group())->add(['name' => 'RSSI fictif ' . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        (new Group_User())->add(['groups_id' => $group, 'users_id' => $ciso]);
        AuditTeam::setCisoGroupId($group);
        ControlAutoTest::saveEscalationDays(3);

        $control = $this->control('A.8.7', $tester);
        $kri = $this->kri();
        $kri->recordValue(12, $this->day(-5));
        $tickets = countElementsInTable(Ticket::getTable());
        $nonconformities = countElementsInTable(Nonconformity::getTable());

        $id = ControlAutoTest::createFor($control, [
            'plugin_grcmanager_riskindicators_id' => $kri->getID(),
            'fail_level'                          => Rules::FAIL_RED,
        ]);
        $test = $this->fresh($id);
        // Échec commencé il y a cinq jours (reprise de l'historique) : relevés quotidiens rejoués.
        global $DB;
        $DB->update(ControlAutoTestTables::TESTS, [
            'failing_since' => $this->day(-5), 'notified_level' => Rules::NOTIFIED_NONE,
        ], ['id' => $id]);
        $DB->delete('glpi_queuednotifications', ['itemtype' => Control::class, 'items_id' => $control->getID()]);
        $test = $this->fresh($id);
        $test->evaluate(true, $this->day(-5));
        $this->assertCount(1, $this->mailsFor($control, 'tess@example.org'), 'Premier échec : responsable prévenu.');
        $this->assertSame([], $this->mailsFor($control, 'cyril@example.org'), 'Pas encore le RSSI.');
        $mail = $this->mailsFor($control, 'tess@example.org')[0];
        $this->assertStringNotContainsString('##', (string) $mail['body_text'], 'Toutes les balises remplacées.');
        $this->assertStringNotContainsString('##', (string) $mail['body_html']);

        $test->evaluate(true, $this->day(-4));
        $this->assertCount(1, $this->mailsFor($control, 'tess@example.org'), 'Une seule fois par échec.');
        $test->evaluate(true, $this->day(-2));
        $this->assertSame(Rules::NOTIFIED_ESCALATED, (int) $this->fresh($id)->fields['notified_level']);
        $this->assertCount(1, $this->mailsFor($control, 'cyril@example.org'), 'Trois jours d\'échec : RSSI prévenu.');
        $test->evaluate(true, $this->day(-1));
        $this->assertCount(1, $this->mailsFor($control, 'cyril@example.org'), 'Une seule escalade.');

        $this->assertSame($tickets, countElementsInTable(Ticket::getTable()), 'Aucun ticket automatique.');
        $this->assertSame($nonconformities, countElementsInTable(Nonconformity::getTable()), 'Aucune NC automatique.');
    }

    /** Issue #2012 : retour au vert, envoyé seulement si la notification est activée. */
    public function testBackToGreenIsSentOnlyWhenEnabled(): void
    {
        global $DB;

        $tester = $this->user('Greta', 'Verte', $this->profile([Control::RIGHTNAME => READ]));
        $control = $this->control('A.8.7', $tester);
        foreach ([0 => 0, 1 => 1] as $active => $expected) {
            $DB->update('glpi_notifications', ['is_active' => $active], [
                'itemtype' => Control::class, 'event' => ControlAutoTest::EVENT_RECOVERED,
            ]);
            $kri = $this->kri();
            $kri->recordValue(12, date('Y-m-d'));
            $test = $this->fresh(ControlAutoTest::createFor($control, [
                'plugin_grcmanager_riskindicators_id' => $kri->getID(),
                'fail_level'                          => Rules::FAIL_RED,
            ]));
            $DB->delete('glpi_queuednotifications', ['itemtype' => Control::class, 'items_id' => $control->getID()]);
            $kri->recordValue(1, date('Y-m-d'));
            $this->assertSame(Rules::PASSED, $test->evaluate(false));
            $mails = $this->mailsFor($control, 'greta@example.org');
            $this->assertCount($expected, $mails);
            foreach ($mails as $mail) {
                $this->assertStringNotContainsString('##', (string) $mail['body_text']);
            }
        }
    }

    public function testTicketAndNonconformityAreCreatedOnClickOnlyWhenFailing(): void
    {
        $control = $this->control('A.8.24');
        $kri = $this->kri();
        $kri->recordValue(1, date('Y-m-d'));
        $test = $this->fresh(ControlAutoTest::createFor($control, [
            'plugin_grcmanager_riskindicators_id' => $kri->getID(),
            'fail_level'                          => Rules::FAIL_RED,
        ]));
        $this->assertSame(0, $test->createTicket(), 'Test réussi : pas de ticket.');
        $this->assertSame(0, $test->openNonconformity(), 'Test réussi : pas de non-conformité.');

        $kri->recordValue(15, date('Y-m-d'));
        $test->evaluate(false);
        $collected = ControlBlocker::collect($control->getID());
        $blockers = $collected[$control->getID()]['blockers'] ?? [];
        $this->assertContains(
            $test->label(),
            array_column($blockers, 'name'),
            'Test en échec cité dans « Ce qui bloque cette mesure ».'
        );
        $ticketsId = $test->createTicket();
        $this->assertGreaterThan(0, $ticketsId);
        $this->assertSame($ticketsId, $test->createTicket(), 'Ticket ouvert réutilisé.');
        $ncId = $test->openNonconformity();
        $this->assertGreaterThan(0, $ncId);
        $nc = new Nonconformity();
        $nc->getFromDB($ncId);
        $this->assertSame('A.8.24', $nc->fields['requirement_reference'], 'Rattachée à la mesure.');
        $this->assertSame($ncId, $test->openNonconformity(), 'Une seule non-conformité par test.');
    }

    public function testDailyTaskMeasuresAutomaticIndicatorsAndSkipsPausedTests(): void
    {
        $control = $this->control('A.8.24');
        // Source globale : actions de traitement en retard, au rouge dès 0.
        $kri = $this->kri([
            'source' => 'overdue_treatment_actions', 'threshold_warning' => '0', 'threshold_critical' => '0',
        ]);
        $active = ControlAutoTest::createFor($control, [
            'plugin_grcmanager_riskindicators_id' => $kri->getID(),
            'fail_level'                          => Rules::FAIL_RED,
        ]);
        $paused = ControlAutoTest::createFor($control, [
            'plugin_grcmanager_riskindicators_id' => $kri->getID(),
            'fail_level'                          => Rules::FAIL_RED,
        ]);
        $this->assertTrue($this->fresh($paused)->updateRule(['fail_level' => Rules::FAIL_RED, 'is_active' => 0]));
        global $DB;
        $DB->delete(ControlAutoTestTables::RESULTS, ['plugin_grcmanager_controlautotests_id' => [$active, $paused]]);

        ControlAutoTest::cronControlautotest(new \CronTask());
        $this->assertSame(date('Y-m-d'), $this->freshKri($kri->getID())->fields['last_value_date'], 'KRI relevé.');
        $this->assertSame(Rules::FAILED, ControlAutoTest::history($active)[0]['result']);
        $this->assertSame(1, (int) ControlAutoTest::history($active)[0]['is_automatic']);
        $this->assertSame([], ControlAutoTest::history($paused), 'Test en pause : pas de relevé.');
    }

    public function testProfileWithoutTheRightsCreatesNothing(): void
    {
        $control = $this->control('A.8.24');
        $kri = $this->kri();
        $kri->recordValue(12, date('Y-m-d'));
        $before = countElementsInTable(ControlAutoTestTables::TESTS);
        $results = countElementsInTable(ControlAutoTestTables::RESULTS);

        // Lecture seule de la SoA : rien n'est créé.
        $_SESSION['glpiactiveprofile'][Control::RIGHTNAME] = READ;
        $this->assertSame(0, ControlAutoTest::createFor($control, [
            'plugin_grcmanager_riskindicators_id' => $kri->getID(),
        ]));
        // Droit de modifier la mesure mais pas de voir l'indicateur (registres sensibles).
        $_SESSION['glpiactiveprofile'][Control::RIGHTNAME] = ALLSTANDARDRIGHT;
        $_SESSION['glpiactiveprofile'][RiskIndicator::RIGHTNAME] = 0;
        $this->assertSame(0, ControlAutoTest::createFor($control, [
            'plugin_grcmanager_riskindicators_id' => $kri->getID(),
        ]));
        $this->assertSame([], ControlAutoTest::kriChoices($control));
        $this->assertSame($before, countElementsInTable(ControlAutoTestTables::TESTS));
        $this->assertSame($results, countElementsInTable(ControlAutoTestTables::RESULTS));
    }

    public function testThresholdCannotBeChangedWithoutSeeingTheIndicatorAndPurgeRemovesHistory(): void
    {
        $control = $this->control('A.8.24');
        $kri = $this->kri();
        $kri->recordValue(12, date('Y-m-d'));
        $id = ControlAutoTest::createFor($control, [
            'plugin_grcmanager_riskindicators_id' => $kri->getID(),
            'fail_level'                          => Rules::FAIL_THRESHOLD,
            'threshold'                           => '20',
        ]);
        $test = $this->fresh($id);

        $rights = $_SESSION['glpiactiveprofile'][RiskIndicator::RIGHTNAME] ?? 0;
        $_SESSION['glpiactiveprofile'][RiskIndicator::RIGHTNAME] = 0;
        $this->assertFalse($test->updateRule(['fail_level' => Rules::FAIL_THRESHOLD, 'threshold' => '11']));
        $this->assertSame(20.0, (float) $this->fresh($id)->fields['threshold'], 'Seuil inchangé.');
        $_SESSION['glpiactiveprofile'][RiskIndicator::RIGHTNAME] = $rights;

        $this->assertTrue($test->delete(['id' => $id], true));
        $this->assertSame(0, countElementsInTable(ControlAutoTestTables::RESULTS, [
            'plugin_grcmanager_controlautotests_id' => $id,
        ]));
    }

    private function control(string $code, int $tester = 0): Control
    {
        global $DB;

        $control = new Control();
        $this->assertTrue($control->getFromDBByCrit(['code' => $code, 'entities_id' => 0]));
        $DB->update(Control::getTable(), [
            'users_id_tester' => $tester,
            'applicability'   => 'yes',
        ], ['id' => $control->getID()]);
        $control->getFromDB($control->getID());

        return $control;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function kri(array $input = []): RiskIndicator
    {
        $kri = new RiskIndicator();
        $id = (int) $kri->add($input + [
            'name' => 'KRI fictif ' . bin2hex(random_bytes(3)), 'entities_id' => 0,
            'threshold_warning' => '5', 'threshold_critical' => '10',
        ]);
        $this->assertGreaterThan(0, $id);
        $kri->getFromDB($id);

        return $kri;
    }

    private function fresh(int $id): ControlAutoTest
    {
        $item = new ControlAutoTest();
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    private function freshKri(int $id): RiskIndicator
    {
        $item = new RiskIndicator();
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    private function day(int $offset): string
    {
        return date('Y-m-d', strtotime(sprintf('%+d days', $offset)));
    }

    /**
     * @param array<string, int> $rights
     */
    private function profile(array $rights): int
    {
        global $DB;

        $profileId = (int) (new Profile())->add([
            'name'      => 'PHPUnit tests automatiques ' . bin2hex(random_bytes(3)),
            'interface' => 'central',
        ]);
        foreach ($rights as $name => $value) {
            $DB->updateOrInsert('glpi_profilerights', ['rights' => $value], [
                'profiles_id' => $profileId,
                'name'        => $name,
            ]);
        }

        return $profileId;
    }

    private function user(string $firstname, string $realname, int $profileId): int
    {
        global $DB;

        $usersId = $this->createTestUser($firstname, $realname);
        (new UserEmail())->add([
            'users_id'   => $usersId,
            'email'      => strtolower($firstname) . '@example.org',
            'is_default' => 1,
        ]);
        $DB->delete(Profile_User::getTable(), ['users_id' => $usersId]);
        (new Profile_User())->add([
            'users_id'     => $usersId,
            'profiles_id'  => $profileId,
            'entities_id'  => 0,
            'is_recursive' => 1,
        ]);

        return $usersId;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function mailsFor(Control $control, string $email): array
    {
        return array_values((new QueuedNotification())->find([
            'itemtype'  => Control::class,
            'items_id'  => $control->getID(),
            'recipient' => $email,
        ], ['id ASC']));
    }
}
