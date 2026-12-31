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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use CronTask;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\ComplianceEvent;
use GlpiPlugin\Grcmanager\Config\Block\ScanFolderBlock;
use GlpiPlugin\Grcmanager\Install\ScanFolderTables;
use GlpiPlugin\Grcmanager\Install\ScannerImportTables as Tables;
use GlpiPlugin\Grcmanager\NotificationTargetScanFolder;
use GlpiPlugin\Grcmanager\PentestFindings;
use GlpiPlugin\Grcmanager\ScanFolder;
use GlpiPlugin\Grcmanager\ScannerImport;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Scanner\ScanFolderException;
use GlpiPlugin\Grcmanager\Services\Scanner\ScannerReports;

/**
 * Issue #2017 : dossiers surveillés des rapports de tests d'intrusion. Fichiers fictifs écrits d'après la
 * documentation des outils ; assertions sur des codes et des nombres, jamais sur des textes traduits.
 */
final class ScanFolderTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    private string $dir = '';

    protected function setUp(): void
    {
        global $DB;

        parent::setUp();
        $this->session = $_SESSION;
        foreach ([Tables::RETESTS, Tables::FINDINGS, Tables::IMPORTS] as $table) {
            $DB->delete($table, ['id' => ['>', 0]]);
        }
        $DB->delete(ScanFolderTables::FILES, ['id' => ['>', 0]]);
        $DB->delete(ScanFolderTables::FOLDERS, ['id' => ['>', 0]]);
        \Config::setConfigurationValues('plugin:grcmanager', [PentestFindings::CONFIG_RETEST => 0]);
        $this->dir = realpath(sys_get_temp_dir()) . '/grc2017-' . bin2hex(random_bytes(6));
        mkdir($this->dir, 0770);
        ScanFolder::$forcedRoots = [$this->dir];
    }

    protected function tearDown(): void
    {
        ScanFolder::$forcedRoots = null;
        $_SESSION = $this->session;
        if (is_dir($this->dir)) {
            $items = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($items as $item) {
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
            rmdir($this->dir);
        }
        ScanFolder::syncCronState();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $values
     */
    private function folder(array $values = []): ScanFolder
    {
        $folder = new ScanFolder();
        $id = (int) $folder->add($values + [
            'name' => 'Fictive folder', 'folder' => $this->dir, 'entities_id' => 0, 'is_active' => 1,
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($folder->getFromDB($id));

        return $folder;
    }

    private function put(string $name, string $content): void
    {
        file_put_contents($this->dir . '/' . $name, $content);
        clearstatcache();
    }

    /**
     * Lecture faite une heure plus tard : les fichiers du test ne sont plus en cours de copie.
     *
     * @return array{error: string, files: int, refused: int, waiting: int, remaining: int}
     */
    private function read(ScanFolder $folder, int $max = ScanFolder::MAX_FILES): array
    {
        return $folder->read(time() + 3600, $max);
    }

    /**
     * Sortie Nmap fictive : un hôte, et le contenu de son port 443.
     */
    private static function nmap(string $day, string $scripts = '', string $host = '192.0.2.70'): string
    {
        return '<?xml version="1.0"?><!DOCTYPE nmaprun><nmaprun scanner="nmap" args="nmap" start="'
            . strtotime($day . ' 10:00:00') . '"><host><status state="up"/><address addr="' . $host
            . '" addrtype="ipv4"/><ports><port protocol="tcp" portid="443"><state state="open"/>' . $scripts
            . '</port></ports></host></nmaprun>';
    }

    private static function poodle(string $state = 'VULNERABLE'): string
    {
        return '<script id="ssl-poodle" output=""><table key="CVE-2014-3566"><elem key="title">Fictive</elem>'
            . '<elem key="state">' . $state . '</elem></table></script>';
    }

    /**
     * @return array<string, array<string, mixed>> dernière ligne du journal de chaque fichier
     */
    private function journal(): array
    {
        global $DB;

        $rows = [];
        foreach ($DB->request(['FROM' => ScanFolderTables::FILES, 'ORDER' => ['id']]) as $row) {
            $rows[$row['file_name']] = $row;
        }

        return $rows;
    }

    private function cron(): CronTask
    {
        $task = new CronTask();
        $this->assertTrue($task->getFromDBbyName(ScanFolder::class, ScanFolder::CRON_NAME));

        return $task;
    }

    /**
     * @return array<string, mixed>
     */
    private function finding(string $testId): array
    {
        $rows = ScannerImport::findings(['test_id' => $testId]);
        $this->assertCount(1, $rows);

        return $rows[0];
    }

    public function testDisabledUntilAFolderIsActive(): void
    {
        ScanFolder::syncCronState();
        $task = $this->cron();
        $this->assertSame(CronTask::STATE_DISABLE, (int) $task->fields['state']);
        $this->assertSame(CronTask::MODE_EXTERNAL, (int) $task->fields['mode']);
        $this->assertSame(CronTask::MODE_EXTERNAL, (int) $task->fields['allowmode'], 'Jamais depuis le site web.');

        $folder = $this->folder(['is_active' => 0]);
        $this->put('a.xml', self::nmap('2026-03-02'));
        $this->assertSame(CronTask::STATE_DISABLE, (int) $this->cron()->fields['state']);
        $this->assertSame(0, ScanFolder::cronScanfolder($task));
        $this->assertSame([], $this->journal());

        $this->assertTrue($folder->update(['id' => $folder->getID(), 'is_active' => 1]));
        $this->assertSame(CronTask::STATE_WAITING, (int) $this->cron()->fields['state']);
        $this->assertTrue($folder->delete(['id' => $folder->getID()], true));
        $this->assertSame(CronTask::STATE_DISABLE, (int) $this->cron()->fields['state']);
    }

    public function testSettingsAreChecked(): void
    {
        $bad = [
            ['folder' => $this->dir . '/none'], ['folder' => '/etc'], ['folder' => GLPI_ROOT],
            ['folder' => GLPI_DOC_DIR], ['folder' => $this->dir . '/../'], ['name' => ' '],
            ['entities_id' => 999999], [Tables::EVENT_FK => 999999],
        ];
        foreach ($bad as $values) {
            $this->assertFalse((new ScanFolder())->add($values + [
                'name' => 'Bad', 'folder' => $this->dir, 'entities_id' => 0, 'is_active' => 1,
            ]), (string) json_encode($values));
        }
        ScanFolder::$forcedRoots = [GLPI_ROOT, GLPI_VAR_DIR, GLPI_DOC_DIR, GLPI_CONFIG_DIR, '/'];
        $this->assertSame([], ScanFolder::access()->roots(), 'GLPI et ses documents ne sont jamais une racine.');
        ScanFolder::$forcedRoots = [$this->dir];

        $folder = $this->folder();
        $this->assertFalse((new ScanFolder())->add(['name' => 'Twice', 'folder' => $this->dir]), 'Une seule fois.');
        // Racine retirée du serveur : le dossier peut encore être désactivé, pas laissé actif.
        ScanFolder::$forcedRoots = [];
        $this->assertFalse($folder->update(['id' => $folder->getID(), 'name' => 'Still active']));
        $this->assertTrue($folder->update(['id' => $folder->getID(), 'is_active' => 0]));
    }

    public function testReportsAreImportedOnceInTheChosenEntityAndTest(): void
    {
        $entity = $this->createTestEntity(0, 'GRC 2017');
        $eventId = (int) (new ComplianceEvent())->add([
            'name' => 'Fictive penetration test', 'event_type' => 'pentest', 'date_begin' => '2026-03-01 00:00:00',
        ]);
        $folder = $this->folder(['entities_id' => $entity, Tables::EVENT_FK => $eventId]);
        $resources = dirname(__DIR__, 2) . '/resources/';
        foreach (['zap-example.json', 'nuclei-example.jsonl', 'nmap-example.xml', 'burp-example.xml'] as $name) {
            $this->put($name, (string) file_get_contents($resources . $name));
        }
        // Copie en cours : rien n'est lu.
        $this->assertSame(4, $folder->read()['waiting']);
        $this->assertSame([], $this->journal());

        $result = $this->read($folder, 3);
        $this->assertSame(['', 0], [$result['error'], $result['refused']]);
        $this->assertSame([3, 1], [$result['files'], $result['remaining']]);
        $this->assertSame(1, $this->read($folder)['files']);
        $this->assertSame(10, countElementsInTable(Tables::FINDINGS, ['entities_id' => $entity]));
        $this->assertSame(10, countElementsInTable(Tables::FINDINGS));
        $this->assertSame(4, countElementsInTable(Tables::IMPORTS, [
            'entities_id' => $entity, Tables::EVENT_FK => $eventId, 'users_id' => 0,
        ]));
        $this->assertFileExists($this->dir . '/zap-example.json', 'Le fichier lu reste en place.');

        // Rien de nouveau, puis le même contenu sous un autre nom.
        $this->assertSame(0, $this->read($folder)['files']);
        $this->put('copy.json', (string) file_get_contents($resources . 'zap-example.json'));
        $this->assertSame(0, $this->read($folder)['files']);
        $this->assertSame(ScanFolder::SAME, $this->journal()['copy.json']['status']);
        $this->assertSame(4, countElementsInTable(Tables::IMPORTS));

        // Liens dans les deux sens.
        $event = new ComplianceEvent();
        $this->assertTrue($event->getFromDB($eventId));
        $_SESSION['glpiactiveentities'] = [0, $entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0, $entity]);
        $this->assertCount(4, ScanFolder::reportsOf($event));
        $this->assertNotNull(ScannerImport::pageData()['imports'][0]['event']);

        // Import supprimé : le même fichier déposé de nouveau est repris.
        $import = (int) $this->journal()['zap-example.json'][Tables::FK];
        $this->assertTrue(ScannerImport::deleteImport($import));
        $this->put('again.json', (string) file_get_contents($resources . 'zap-example.json'));
        $this->assertSame(1, $this->read($folder)['files']);
    }

    public function testBadFilesAreRefusedWithoutBlockingTheOthers(): void
    {
        $folder = $this->folder(['after_read' => ScanFolder::MOVE]);
        $this->put('01-xxe.xml', '<?xml version="1.0"?><!DOCTYPE nmaprun [<!ENTITY x SYSTEM "file:///etc/passwd">]>'
            . '<nmaprun><host><status state="up"/><address addr="&x;"/></host></nmaprun>');
        $this->put('02-bomb.xml', '<?xml version="1.0"?><!DOCTYPE nmaprun [<!ENTITY a "aaaa"><!ENTITY b "&a;&a;">]>'
            . '<nmaprun>&b;</nmaprun>');
        $this->put('03-cut.xml', substr(self::nmap('2026-03-02'), 0, -10));
        $this->put('04-other.xml', (string) file_get_contents(
            dirname(__DIR__, 2) . '/resources/openvas-example.xml'
        ));
        $this->put('05-unknown.json', '{"hello": 1}');
        $this->put('06-empty.xml', '');
        $json = '{"@generated": "x", "site": [' . str_repeat(' ', 16 * 1024 * 1024) . ']}';
        $this->put('07-huge.json', $json);
        // Fichier creux : 65 Mo annoncés, presque rien sur le disque.
        $handle = fopen($this->dir . '/08-huge.xml', 'wb');
        ftruncate($handle, ScannerReports::MAX_BYTES + 1);
        fclose($handle);
        $this->put('99-good.xml', self::nmap('2026-03-02'));

        $result = $this->read($folder);
        $this->assertSame(['', 1, 8], [$result['error'], $result['files'], $result['refused']]);
        $this->assertSame([
            '01-xxe.xml'      => ScannerReports::ERROR_DOCTYPE,
            '02-bomb.xml'     => ScannerReports::ERROR_DOCTYPE,
            '03-cut.xml'      => ScanFolder::REASON_INCOMPLETE,
            '04-other.xml'    => ScanFolder::REASON_TOOL,
            '05-unknown.json' => ScannerReports::ERROR_UNKNOWN_FORMAT,
            '06-empty.xml'    => ScannerReports::ERROR_UNREADABLE,
            '07-huge.json'    => ScannerReports::ERROR_TOO_LARGE,
            '08-huge.xml'     => ScannerReports::ERROR_TOO_LARGE,
            '99-good.xml'     => '',
        ], array_map(static fn (array $row): string => (string) $row['reason'], $this->sorted()));
        foreach ($this->journal() as $row) {
            $this->assertNotSame('', $row['reason'] === '' ? 'ok' : ScanFolder::reasonLabel($row['reason']));
            $this->assertSame(1, (int) $row['is_moved']);
        }
        $this->assertCount(1, (array) glob($this->dir . '/imported/*.xml'));
        $this->assertCount(8, (array) glob($this->dir . '/rejected/*'));
        $this->assertSame([], glob(GLPI_TMP_DIR . '/grc-scan-*'), 'Aucune copie ne reste.');
        $this->assertSame(1, countElementsInTable(Tables::IMPORTS));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function sorted(): array
    {
        $rows = $this->journal();
        ksort($rows);

        return $rows;
    }

    public function testAReadingThatStoppedTheTaskIsNotRetried(): void
    {
        global $DB;

        $folder = $this->folder();
        $this->put('heavy.xml', self::nmap('2026-03-02'));
        $this->assertSame(1, $this->read($folder)['files']);
        $DB->update(ScanFolderTables::FILES, ['status' => ScanFolder::READING], ['file_name' => 'heavy.xml']);
        $this->put('next.xml', self::nmap('2026-03-03'));

        $result = $this->read($folder);
        $this->assertSame([1, 1], [$result['files'], $result['refused']]);
        $this->assertSame(ScanFolder::REASON_CRASHED, $this->journal()['heavy.xml']['reason']);
        $this->assertSame(0, $this->read($folder)['refused']);
    }

    public function testFailuresAreNotifiedOnce(): void
    {
        global $CFG_GLPI, $DB;

        $userId = $this->createTestUser('Fictive', 'Recipient 2017');
        (new \UserEmail())->add([
            'users_id' => $userId, 'email' => 'a2017@example.test', 'is_default' => 1,
        ]);
        (new \Profile_User())->add([
            'users_id' => $userId, 'profiles_id' => 4, 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $notification = new \Notification();
        $this->assertTrue($notification->getFromDBByCrit([
            'itemtype' => ScanFolder::class, 'event' => ScanFolder::EVENT,
        ]), 'Notification créée à l\'installation.');
        $this->assertContains(ScanFolder::class, $CFG_GLPI['notificationtemplates_types'], 'Modifiable dans GLPI.');
        (new \NotificationTarget())->add([
            'notifications_id' => $notification->getID(), 'type' => \Notification::PROFILE_TYPE, 'items_id' => 4,
        ]);
        $mail = [
            'use_notifications' => 1, 'notifications_mailing' => 1,
            'admin_email' => 'glpi@example.test', 'from_email' => 'glpi@example.test',
        ];
        $saved = [];
        foreach ($mail as $key => $value) {
            $saved[$key] = $CFG_GLPI[$key] ?? null;
            $CFG_GLPI[$key] = $value;
        }
        $DB->delete('glpi_queuednotifications', ['itemtype' => ScanFolder::class]);
        $sent = static fn (): int => countElementsInTable('glpi_queuednotifications', [
            'itemtype' => ScanFolder::class, 'recipient' => 'a2017@example.test',
        ]);
        try {
            $folder = $this->folder();
            $this->read($folder);
            $this->assertSame(0, $sent());

            ScanFolder::$forcedRoots = [];
            $this->assertSame(ScanFolderException::DENIED, $this->read($folder)['error'], 'Contrôlé à la lecture.');
            $this->assertSame(1, $sent());
            $this->read($folder);
            $this->assertSame(1, $sent(), 'Même échec : signalé une seule fois.');
            ScanFolder::$forcedRoots = [$this->dir];
            $this->assertSame('', $this->read($folder)['error']);
            ScanFolder::$forcedRoots = [];
            $this->read($folder);
            $this->assertSame(2, $sent(), 'Revenu après une lecture réussie : signalé de nouveau.');
            ScanFolder::$forcedRoots = [$this->dir];

            $this->put('bad.json', '{"hello": 1}');
            $this->put('worse.json', '{"hello": 2}');
            $this->assertSame(2, $this->read($folder)['refused']);
            $this->assertSame(3, $sent(), 'Un message pour les deux fichiers.');
            $target = \NotificationTarget::getInstance($folder, ScanFolder::EVENT);
            $this->assertInstanceOf(NotificationTargetScanFolder::class, $target);
            $target->addDataForTemplate(ScanFolder::EVENT);
            $this->assertStringContainsString('worse.json', $target->data['##scanfolder.problems##']);
            $this->assertStringNotContainsString($this->dir, implode(' ', array_filter($target->data, 'is_string')));

            $this->read($folder);
            // Même fichier déposé de nouveau, toujours refusé.
            unlink($this->dir . '/bad.json');
            $this->put('bad-again.json', '{"hello": 1}');
            $this->assertSame(1, $this->read($folder)['refused']);
            $this->assertSame(3, $sent());
        } finally {
            foreach ($saved as $key => $value) {
                $CFG_GLPI[$key] = $value;
            }
        }
    }

    public function testDecisionsAreNeverOverwritten(): void
    {
        global $DB;

        $folder = $this->folder();
        $this->put('1.xml', self::nmap('2026-03-02', self::poodle()));
        $this->read($folder);
        $poodle = (int) $this->finding('nse:ssl-poodle:CVE-2014-3566')['id'];
        $port = (int) $this->finding('open-port')['id'];
        $this->assertTrue(PentestFindings::recordRetest($poodle, '2026-03-20', PentestFindings::RESULT_FIXED, 'ok'));
        $DB->update(Tables::FINDINGS, [
            'is_false_positive' => 1, 'false_positive_reason' => 'Fictive reason', 'plugin_grcmanager_waivers_id' => 77,
        ], ['id' => $port]);

        // Rapport d'avant le contre-test, lu après lui : le contre-test décide.
        $this->put('2.xml', self::nmap('2026-03-10', self::poodle()));
        $this->assertSame(1, $this->read($folder)['files']);
        $row = $this->finding('nse:ssl-poodle:CVE-2014-3566');
        $this->assertSame([1, 'fixed', '2026-03-20'], [
            (int) $row['is_resolved'], $row['retest_result'], (string) $row['retest_date'],
        ]);
        $row = $this->finding('open-port');
        $this->assertSame([1, 'Fictive reason', 77], [
            (int) $row['is_false_positive'], $row['false_positive_reason'], (int) $row['plugin_grcmanager_waivers_id'],
        ]);

        // Vu de nouveau après le contre-test : rouvert, l'historique reste.
        $this->put('3.xml', self::nmap('2026-04-02', self::poodle()));
        $this->read($folder);
        $row = $this->finding('nse:ssl-poodle:CVE-2014-3566');
        $this->assertSame([0, 'fixed'], [(int) $row['is_resolved'], $row['retest_result']]);
        $this->assertSame(1, countElementsInTable(Tables::RETESTS, [Tables::FINDING_FK => $poodle]));

        // « Encore présent » le 20/04 : un rapport du 10/04 ne le clôt pas.
        $this->assertTrue(PentestFindings::recordRetest($poodle, '2026-04-20', PentestFindings::RESULT_PRESENT, ''));
        $this->put('4.xml', self::nmap('2026-04-10', self::poodle('NOT VULNERABLE')));
        $this->read($folder);
        $this->assertSame(0, (int) $this->finding('nse:ssl-poodle:CVE-2014-3566')['is_resolved']);
    }

    public function testScriptFindingsAreClosedOnlyWhenNmapSaysSo(): void
    {
        $folder = $this->folder();
        $vulners = static fn (string $cve): string => '<script id="vulners" output=""><table key="cpe:/a:x:y:1"><table>'
            . '<elem key="is_exploit">false</elem><elem key="cvss">7.5</elem><elem key="id">' . $cve
            . '</elem><elem key="type">cve</elem></table></table></script>';
        $this->put('1.xml', self::nmap('2026-03-02', self::poodle() . $vulners('CVE-2099-0001')));
        $this->read($folder);
        // Analyse sans script : rien n'est prouvé.
        $this->put('2.xml', self::nmap('2026-03-09'));
        $this->read($folder);
        $this->assertSame(0, countElementsInTable(Tables::FINDINGS, ['is_resolved' => 1]));
        // vulners répond sans citer la CVE, et le script dit NOT VULNERABLE.
        $this->put('3.xml', self::nmap('2026-03-16', self::poodle('NOT VULNERABLE') . $vulners('CVE-2099-0002')));
        $this->read($folder);
        $this->assertSame(1, (int) $this->finding('nse:vulners:CVE-2099-0001')['is_resolved']);
        $this->assertSame(1, (int) $this->finding('nse:ssl-poodle:CVE-2014-3566')['is_resolved']);
        $this->assertSame(0, (int) $this->finding('nse:vulners:CVE-2099-0002')['is_resolved']);
        $this->assertSame(2, (int) $this->journal()['3.xml']['resolved_count']);
    }

    public function testJournalAndSettingsFollowRightsAndEntities(): void
    {
        $entity = $this->createTestEntity(0, 'GRC 2017 other');
        $this->put('visible.xml', self::nmap('2026-03-02'));
        $this->read($this->folder(['name' => 'Fictive A', 'entities_id' => $entity]));

        $_SESSION['glpiactiveentities'] = [$entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entity]);
        $_SESSION['glpiactive_entity'] = $entity;
        $card = ScanFolder::scannerCard();
        $this->assertSame(['visible.xml'], array_column($card['files'], 'file_name'));
        $this->assertArrayNotHasKey('folder', $card['folders'][0], 'Pas de chemin du serveur hors des réglages.');
        $html = TemplateRenderer::getInstance()->render('@grcmanager/_scan_folders.html.twig', ['card' => $card]);
        $this->assertStringContainsString('visible.xml', $html);
        $this->assertStringNotContainsString($this->dir, $html);
        $settings = static fn (): string => TemplateRenderer::getInstance()->render(
            ScanFolderBlock::template(),
            ScanFolderBlock::data() + ['csrf_token' => '', 'can_edit_config' => true]
        );
        $this->assertStringContainsString($this->dir, $settings());
        ScanFolder::$forcedRoots = [];
        $this->assertStringContainsString(ScanFolder::ROOTS_CONSTANT, $settings());

        $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = READ;
        $this->assertFalse(ScanFolder::canEditSettings());
        $this->assertStringNotContainsString($this->dir, $settings());
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0]);
        $this->assertNull(ScanFolder::scannerCard(), 'Dossier d\'une autre entité.');
        $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = 0;
        $this->assertNull(ScanFolder::scannerCard());
        $this->assertFalse(ScanFolderBlock::canView());
    }
}
