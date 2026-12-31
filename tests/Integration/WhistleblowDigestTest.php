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

use GlpiPlugin\Grcmanager\Config\Block\WhistleblowingBlock;
use GlpiPlugin\Grcmanager\Install\DataBackup;
use GlpiPlugin\Grcmanager\Install\WhistleblowingTables as Tables;
use GlpiPlugin\Grcmanager\Services\DataBackup\BackupFileReader;
use GlpiPlugin\Grcmanager\Services\Whistleblowing\WhistleblowDigest;
use GlpiPlugin\Grcmanager\Services\Whistleblowing\WhistleblowRules as Rules;
use GlpiPlugin\Grcmanager\WhistleblowChannel;
use GlpiPlugin\Grcmanager\WhistleblowReport;
use UserEmail;

/**
 * Avis groupé du canal d'alerte : rien n'est mis en file au moment d'un signalement, et l'avis du
 * lendemain ne désigne ni signalement ni heure.
 */
final class WhistleblowDigestTest extends GrcmanagerIntegrationTestCase
{
    private const QUEUE = 'glpi_queuednotifications';
    private const MAIL_SETTINGS = [
        'use_notifications'     => 1,
        'notifications_mailing' => 1,
        'admin_email'           => 'glpi@example.org',
        'from_email'            => 'glpi@example.org',
    ];

    /** @var array<string, mixed> */
    private array $savedSettings = [];

    private int $before = 0;

    protected function setUp(): void
    {
        global $CFG_GLPI, $DB;

        parent::setUp();
        foreach (self::MAIL_SETTINGS as $key => $value) {
            $this->savedSettings[$key] = $CFG_GLPI[$key] ?? null;
            $CFG_GLPI[$key] = $value;
        }
        \Config::setConfigurationValues(WhistleblowChannel::CONFIG_CONTEXT, [
            WhistleblowChannel::ENABLED_KEY => 1, WhistleblowChannel::ENTITY_KEY => 0,
        ]);
        $DB->update(Tables::REPORTS, ['notify_pending' => 0], ['notify_pending' => 1]);
        $DB->update(Tables::MESSAGES, ['notify_pending' => 0], ['notify_pending' => 1]);
        $DB->update('glpi_profilerights', ['rights' => READ], ['profiles_id' => 4, 'name' => Tables::RIGHT]);
        $DB->update('glpi_notifications', ['is_active' => 1], ['itemtype' => WhistleblowReport::class]);
        (new UserEmail())->add(['users_id' => 2, 'email' => 'digest1441@example.org', 'is_default' => 1]);
        $last = $DB->request(['SELECT' => 'id', 'FROM' => self::QUEUE, 'ORDER' => 'id DESC', 'LIMIT' => 1])->current();
        $this->before = (int) ($last['id'] ?? 0);
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI;

        foreach ($this->savedSettings as $key => $value) {
            $CFG_GLPI[$key] = $value;
        }
        parent::tearDown();
    }

    private function submit(string $name): int
    {
        $result = WhistleblowChannel::submit([
            'category' => Rules::CATEGORY_FRAUD, 'name' => $name, 'content' => 'PHPUnit',
        ]);
        $this->assertNull($result['error']);

        return (int) WhistleblowChannel::findByCode($result['code'])['id'];
    }

    /** @return list<array<string, mixed>> */
    private function queued(string $event = ''): array
    {
        global $DB;

        return iterator_to_array($DB->request([
            'FROM'  => self::QUEUE,
            'WHERE' => ['id' => ['>', $this->before], 'itemtype' => WhistleblowReport::class]
                + ($event === '' ? [] : ['event' => $event]),
        ]), false);
    }

    private static function at(string $when): int
    {
        return (int) strtotime($when);
    }

    public function testOneEmailTheNextMorningWithoutReportNorTime(): void
    {
        global $DB;

        $first = $this->submit('PHPUnit digest subject one');
        $second = $this->submit('PHPUnit digest subject two');
        $row = $DB->request(['FROM' => Tables::REPORTS, 'WHERE' => ['id' => $first]])->current();
        $this->assertNull(WhistleblowChannel::addReporterMessage($row, 'PHPUnit digest message'));
        $this->assertSame([], $this->queued(), 'Rien en file au moment du signalement.');

        // Le jour même : ces signalements attendent la fin de la journée, même après l'heure de l'avis.
        $this->assertSame(0, WhistleblowDigest::run(self::at('today 23:30')));
        $this->assertSame(0, WhistleblowDigest::run(self::at('tomorrow 07:59')));
        $this->assertSame([], $this->queued());

        $this->assertSame(3, WhistleblowDigest::run(self::at('tomorrow 08:00')));
        $received = $this->queued(WhistleblowChannel::RECEIVED_EVENT);
        $this->assertNotSame([], $received);
        $recipients = array_column($received, 'recipient');
        $this->assertSame(count($recipients), count(array_unique($recipients)), 'Un courriel par personne.');
        $this->assertCount(count($received), $this->queued(WhistleblowChannel::MESSAGE_EVENT));
        foreach ($this->queued() as $mail) {
            $this->assertSame(0, (int) $mail['items_id'], 'Aucun signalement désigné.');
            $text = $mail['name'] . $mail['body_text'] . $mail['body_html'];
            $this->assertStringNotContainsString('##', $text, 'Toutes les balises remplacées.');
            $this->assertStringNotContainsString('PHPUnit digest', $text);
            $this->assertStringNotContainsString('?id=', $text);
            $this->assertStringContainsString('/front/whistleblowreport.php', $text);
        }
        $this->assertMatchesRegularExpression('/\b2\b/', (string) $received[0]['name'], 'Nombre de signalements.');

        // Passages suivants : plus rien à annoncer ; aucune date de modification sur les signalements.
        $count = count($this->queued());
        $this->assertSame(0, WhistleblowDigest::run(self::at('tomorrow 09:00')));
        $this->assertCount($count, $this->queued());
        foreach ([$first, $second] as $id) {
            $this->assertNull(
                $DB->request(['FROM' => Tables::REPORTS, 'WHERE' => ['id' => $id]])->current()['date_mod']
            );
        }
    }

    public function testTheOverrunIsAnnouncedOnce(): void
    {
        global $DB;

        $id = $this->submit('PHPUnit digest flood');
        $DB->update(Tables::REPORTS, ['is_to_moderate' => 1], ['id' => $id]);
        $this->submit('PHPUnit digest normal');
        WhistleblowDigest::run(self::at('tomorrow 08:00'));
        $target = new \GlpiPlugin\Grcmanager\NotificationTargetWhistleblowReport(
            0,
            WhistleblowChannel::RECEIVED_EVENT,
            new WhistleblowReport()
        );
        $notice = static function (int $moderate) use ($target): string {
            $target->addDataForTemplate(WhistleblowChannel::RECEIVED_EVENT, [WhistleblowDigest::OPTION => [
                'count' => 2, 'moderate' => $moderate, 'oldest' => date('Y-m-d'),
            ]]);

            return (string) $target->data['##whistleblow.notice##'];
        };
        $this->assertStringStartsWith($notice(0), $notice(1));
        $this->assertNotSame($notice(0), $notice(1));
        $queued = count($this->queued());
        $this->assertGreaterThan(0, $queued);
        WhistleblowDigest::run(self::at('tomorrow 09:00'));
        $this->assertCount($queued, $this->queued());
    }

    public function testPastCountersAndSaltAreErasedWithoutAnyVisit(): void
    {
        WhistleblowChannel::hitIp('request', Rules::LIMIT_IP_REQUESTS);
        WhistleblowChannel::hit('code|' . str_repeat('a', 64), Rules::LIMIT_CODE_MESSAGES);
        $this->assertSame(1, countElementsInTable(Tables::SALTS));
        WhistleblowDigest::run();
        $this->assertSame(1, countElementsInTable(Tables::SALTS), 'Heure en cours gardée.');
        $this->assertGreaterThanOrEqual(2, countElementsInTable(Tables::THROTTLES));
        WhistleblowDigest::run(time() + 3600);
        $this->assertSame(0, countElementsInTable(Tables::SALTS));
        $this->assertSame(0, countElementsInTable(Tables::THROTTLES));
    }

    public function testHourlyCountersAreNotInTheExports(): void
    {
        $this->submit('PHPUnit digest export');
        WhistleblowChannel::hitIp('request', Rules::LIMIT_IP_REQUESTS);
        $tables = [Tables::REPORTS, Tables::THROTTLES, Tables::SALTS];
        $file = DataBackup::export(null, $tables);
        try {
            $rows = [];
            foreach ((new BackupFileReader($file['path']))->tables() as $section) {
                $rows[$section['table']] = count(iterator_to_array($section['rows'], false));
            }
        } finally {
            unlink($file['path']);
        }
        $this->assertGreaterThan(0, $rows[Tables::REPORTS]);
        $this->assertSame([0, 0], [$rows[Tables::THROTTLES], $rows[Tables::SALTS]]);
    }

    public function testAStoppedTaskIsReportedOnTheSettingsAndTheList(): void
    {
        global $DB;

        $task = ['itemtype' => WhistleblowReport::class, 'name' => WhistleblowDigest::CRON_NAME];
        $set = static fn (array $values) => $DB->update('glpi_crontasks', $values, $task);
        $set(['state' => 1, 'lastrun' => date('Y-m-d H:i:s', time() - 3600)]);
        $this->assertFalse(WhistleblowDigest::taskState()['stopped']);
        $this->assertStringContainsString('crontask.form.php?id=', WhistleblowDigest::taskState()['url']);
        $this->assertFalse(WhistleblowReport::listData('open')['task']['stopped']);
        $set(['lastrun' => date('Y-m-d H:i:s', time() - 2 * DAY_TIMESTAMP)]);
        $this->assertTrue(WhistleblowDigest::taskState()['stopped']);
        $set(['state' => 0, 'lastrun' => date('Y-m-d H:i:s')]);
        $this->assertTrue(WhistleblowingBlock::data()['whistleblowing']['task']['stopped']);
    }

    public function testTheTaskRunsWhereTheMailQueueRunsUnlessItAlreadyRan(): void
    {
        global $DB;

        $task = ['itemtype' => WhistleblowReport::class, 'name' => WhistleblowDigest::CRON_NAME];
        $queue = ['itemtype' => 'QueuedNotification', 'name' => 'queuednotification'];
        $mode = static fn (): int => (int) $DB->request([
            'FROM' => 'glpi_crontasks', 'WHERE' => $task,
        ])->current()['mode'];
        $DB->update('glpi_crontasks', ['mode' => \CronTask::MODE_INTERNAL], $queue);
        $DB->update('glpi_crontasks', ['mode' => \CronTask::MODE_EXTERNAL, 'lastrun' => '2026-01-02 08:00:00'], $task);
        Tables::migrate(new \Migration('0'));
        $this->assertSame(\CronTask::MODE_EXTERNAL, $mode(), 'Une tâche qui tourne garde son mode.');
        $DB->update('glpi_crontasks', ['lastrun' => null], $task);
        Tables::migrate(new \Migration('0'));
        $this->assertSame(\CronTask::MODE_INTERNAL, $mode());
    }

    public function testNotificationsOfEarlierVersionsAreRemovedAndTheirReportsAnnounced(): void
    {
        global $DB;

        $waiting = $this->submit('PHPUnit digest waiting');
        $sent = $this->submit('PHPUnit digest sent');
        $DB->update(Tables::REPORTS, ['notify_pending' => 0], ['id' => [$waiting, $sent]]);
        foreach ([[$waiting, null, 0], [$sent, '2026-01-02 03:04:05', 1], [0, '2026-01-02 08:00:00', 1]] as $case) {
            $DB->insert(self::QUEUE, [
                'itemtype' => WhistleblowReport::class, 'items_id' => $case[0], 'sent_time' => $case[1],
                'is_deleted' => $case[2], 'create_time' => '2026-01-02 03:04:05', 'mode' => 'mailing',
            ]);
        }
        Tables::migrate(new \Migration('0'));
        $this->assertSame([0], array_map('intval', array_column($this->queued(), 'items_id')));
        $pending = array_column(iterator_to_array($DB->request([
            'FROM' => Tables::REPORTS, 'WHERE' => ['notify_pending' => 1],
        ]), false), 'id');
        $this->assertSame([$waiting], array_map('intval', $pending));
        $this->assertSame(1, countElementsInTable('glpi_crontasks', [
            'itemtype' => WhistleblowReport::class, 'name' => WhistleblowDigest::CRON_NAME,
        ]));
    }
}
