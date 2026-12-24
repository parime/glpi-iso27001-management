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
use Document;
use Document_Item;
use GlpiPlugin\Grcmanager\AccountActivity;
use GlpiPlugin\Grcmanager\AccountActivityExtract;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\Block\AccountActivityBlock;
use GlpiPlugin\Grcmanager\DocumentAccess;
use GlpiPlugin\Grcmanager\DocumentDownloadLog;
use GlpiPlugin\Grcmanager\Feature\AccountActivityFeature;
use GlpiPlugin\Grcmanager\Install\AccountActivityTables;
use GlpiPlugin\Grcmanager\RestrictedDocument;
use GlpiPlugin\Grcmanager\SecurityIncidentEvidence;
use GlpiPlugin\Grcmanager\Services\AccountActivity\AccountActivityRules as Rules;
use PluginGrcmanagerSecurityIncident;
use User;

/**
 * Issue #1823 : vue « Activité d'un compte ». Les sources du cœur (glpi_logs, glpi_events) et
 * l'historique des téléchargements sont lus tels quels ; seules les lignes lisibles par la personne
 * qui consulte sont détaillées, les autres comptées ; rien d'une autre entité ne fuit. Extrait joint
 * à un incident (CSV et PDF scellés), option « tous les documents ». Aucun libellé traduit comparé.
 */
final class AccountActivityTest extends GrcmanagerIntegrationTestCase
{
    use SettingsBlockSession;

    private int $entityA = 0;
    private int $entityB = 0;
    private int $target = 0;
    private string $login = '';
    private int $computerA = 0;
    private int $computerB = 0;
    /** @var array<string, mixed> */
    private array $savedSession = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = [
            'profile'  => $_SESSION['glpiactiveprofile'],
            'entities' => $_SESSION['glpiactiveentities'],
            'string'   => $_SESSION['glpiactiveentities_string'],
            'entity'   => $_SESSION['glpiactive_entity'],
        ];
        $this->entityA = $this->createTestEntity(0, 'PHPUnit 1823 A');
        $this->entityB = $this->createTestEntity(0, 'PHPUnit 1823 B');
        $this->login = 'enquete1823.' . random_int(100000, 999999);
        $this->target = (int) (new User())->add([
            'name'         => $this->login,
            'realname'     => 'Enquete',
            'firstname'    => 'Compte',
            '_profiles_id' => 1,
            '_entities_id' => $this->entityA,
        ]);
        $this->assertGreaterThan(0, $this->target);
        $this->computerA = (int) (new Computer())->add(['name' => 'PHPU1823-PC-A', 'entities_id' => $this->entityA]);
        $this->computerB = (int) (new Computer())->add(['name' => 'PHPU1823-PC-B', 'entities_id' => $this->entityB]);
        AccountActivity::resetCache();
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->savedSession['profile'];
        $_SESSION['glpiactiveentities'] = $this->savedSession['entities'];
        $_SESSION['glpiactiveentities_string'] = $this->savedSession['string'];
        $_SESSION['glpiactive_entity'] = $this->savedSession['entity'];
        unset($_SERVER['REQUEST_URI'], $_GET['docid']);
        AccountActivity::resetCache();
        parent::tearDown();
    }

    /** Session limitée à l'entité A, avec ou sans les droits du cœur sur les journaux. */
    private function onlyEntityA(bool $logs = true): void
    {
        $_SESSION['glpiactiveentities'] = [$this->entityA];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->entityA]);
        $_SESSION['glpiactive_entity'] = $this->entityA;
        $_SESSION['glpiactiveprofile'][AccountActivity::LOGS_RIGHT] = $logs ? READ : 0;
        $_SESSION['glpiactiveprofile'][AccountActivity::EVENTS_RIGHT] = $logs ? READ : 0;
        AccountActivity::resetCache();
    }

    private function log(string $itemtype, int $itemsId, int $action, string $date, ?int $usersId = null): void
    {
        global $DB;

        $this->assertTrue((bool) $DB->insert('glpi_logs', [
            'itemtype'      => $itemtype,
            'items_id'      => $itemsId,
            'linked_action' => $action,
            'user_name'     => 'Enquete Compte (' . ($usersId ?? $this->target) . ')',
            'date_mod'      => $date,
            'old_value'     => 'PHPU1823-old',
            'new_value'     => 'PHPU1823-new',
        ]));
    }

    private function event(string $service, string $message, string $date): void
    {
        global $DB;

        $this->assertTrue((bool) $DB->insert('glpi_events', [
            'items_id' => 0,
            'type'     => 'system',
            'date'     => $date,
            'service'  => $service,
            'level'    => 3,
            'message'  => $message,
        ]));
    }

    private function document(int $entity, string $name): int
    {
        global $DB;

        $this->assertTrue((bool) $DB->insert('glpi_documents', [
            'name' => $name, 'entities_id' => $entity, 'filename' => $name . '.txt',
            'date_creation' => date('Y-m-d H:i:s'), 'date_mod' => date('Y-m-d H:i:s'),
        ]));

        return (int) $DB->insertId();
    }

    private function download(int $documentsId, string $date, string $itemtype = Document::class): void
    {
        global $DB;

        $this->assertTrue((bool) $DB->insert(DocumentAccess::TABLE, [
            'documents_id' => $documentsId,
            'itemtype'     => $itemtype,
            'items_id'     => $documentsId,
            'users_id'     => $this->target,
            'date_access'  => $date,
        ]));
    }

    /** @return array{users_id: int, from: string, to: string, itemtype: string, action: string, pages: array<string, int>} */
    private function filters(array $input = []): array
    {
        return Rules::normalizeFilters(['users_id' => (string) $this->target] + $input, date('Y-m-d H:i:s'));
    }

    private function user(): User
    {
        $user = AccountActivity::investigable($this->target);
        $this->assertInstanceOf(User::class, $user);

        return $user;
    }

    /** @param list<array<string, mixed>> $rows */
    private static function names(array $rows): string
    {
        return implode('|', array_map(static fn (array $row): string => (string) ($row['name'] ?? ''), $rows));
    }

    public function testItemHistoryIsDetailedOnlyWhenReadable(): void
    {
        $now = date('Y-m-d H:i:s');
        $this->log(Computer::class, $this->computerA, 20, $now);
        $this->log(Computer::class, $this->computerA, 0, $now);
        $this->log(Computer::class, $this->computerB, 0, $now);
        // Hors période, et un autre compte dont l'identifiant contient celui de la cible.
        $this->log(Computer::class, $this->computerA, 0, date('Y-m-d H:i:s', strtotime('-60 days')));
        $this->log(Computer::class, $this->computerA, 0, $now, (int) ($this->target . '1'));

        $superAdmin = AccountActivity::read(Rules::SOURCE_ITEMS, $this->user(), $this->filters(), 0, 50);
        $this->assertSame(3, $superAdmin['total']);
        $this->assertSame(0, $superAdmin['hidden']);
        $this->assertStringContainsString('PHPU1823-PC-B', self::names($superAdmin['rows']));
        $first = $superAdmin['rows'][0];
        $this->assertSame(Rules::SOURCE_ITEMS, $first['source']);
        $this->assertSame('PHPU1823-new', $first['new']);
        $this->assertStringContainsString('(' . $this->target . ')', (string) $first['account']);

        // Entité A seulement : l'ordinateur de B est compté, jamais nommé.
        $this->onlyEntityA();
        $limited = AccountActivity::read(Rules::SOURCE_ITEMS, $this->user(), $this->filters(), 0, 50);
        $this->assertSame(3, $limited['total']);
        $this->assertSame(1, $limited['hidden']);
        $this->assertCount(2, $limited['rows']);
        $this->assertStringNotContainsString('PHPU1823-PC-B', self::names($limited['rows']));
        $this->assertStringNotContainsString(
            'PHPU1823-PC-B',
            AccountActivityExtract::csv(AccountActivityExtract::collect($this->user(), $this->filters()))
        );

        // Sans le droit « Historique » du cœur : tout est compté, rien n'est détaillé.
        $this->onlyEntityA(false);
        $noLogs = AccountActivity::read(Rules::SOURCE_ITEMS, $this->user(), $this->filters(), 0, 50);
        $this->assertSame(3, $noLogs['total']);
        $this->assertSame(3, $noLogs['hidden']);
        $this->assertSame([], $noLogs['rows']);
    }

    public function testFiltersOnActionAndItemtype(): void
    {
        $now = date('Y-m-d H:i:s');
        $this->log(Computer::class, $this->computerA, 20, $now);
        $this->log(Computer::class, $this->computerA, 0, $now);
        $this->log(Computer::class, $this->computerA, 13, $now);
        $this->log(\Monitor::class, 999999, 1000, $now);

        $user = $this->user();
        $count = static fn (array $filters): int => AccountActivity::read(
            Rules::SOURCE_ITEMS,
            $user,
            $filters,
            0,
            50
        )['total'];
        $this->assertSame(1, $count($this->filters(['action' => 'create'])));
        $this->assertSame(1, $count($this->filters(['action' => 'delete'])));
        $this->assertSame(1, $count($this->filters(['action' => 'other'])));
        $this->assertSame(3, $count($this->filters(['itemtype' => Computer::class])));
        $types = AccountActivity::itemtypes($this->target, $this->filters());
        $this->assertArrayHasKey(Computer::class, $types);
        $this->assertArrayHasKey(\Monitor::class, $types);
        // Élément supprimé définitivement (Monitor inexistant) : compté, jamais nommé.
        $other = AccountActivity::read(Rules::SOURCE_ITEMS, $user, $this->filters(['action' => 'other']), 0, 50);
        $this->assertSame(1, $other['hidden']);
    }

    public function testPaginationReadsOnlyOnePage(): void
    {
        $base = strtotime('-1 day');
        for ($i = 0; $i < Rules::PAGE_SIZE + 7; $i++) {
            $this->log(Computer::class, $this->computerA, 0, date('Y-m-d H:i:s', $base + $i));
        }
        $user = $this->user();
        $filters = $this->filters(['page_items' => '2']);
        $pages = AccountActivity::pages($user, $filters);
        $this->assertSame(Rules::PAGE_SIZE + 7, $pages[Rules::SOURCE_ITEMS]['total']);
        $this->assertSame(2, $pages[Rules::SOURCE_ITEMS]['pages']);
        $this->assertSame(2, $pages[Rules::SOURCE_ITEMS]['page']);
        $this->assertCount(7, $pages[Rules::SOURCE_ITEMS]['rows']);

        $view = AccountActivity::viewData($user, $filters);
        $this->assertStringContainsString('page_items=1', (string) $view['links'][Rules::SOURCE_ITEMS]['previous']);
        $this->assertSame('', $view['links'][Rules::SOURCE_ITEMS]['next']);
        $this->assertSame($this->target, $view['account']['id']);
        $this->assertSame([], AccountActivity::viewData(null, $filters)['results']);
        $this->assertSame(
            ['users_id' => $this->target, 'from' => $filters['from'], 'to' => $filters['to'], 'page_events' => 3],
            AccountActivity::query($filters, ['events' => 3])
        );
    }

    public function testLoginEventsAreMatchedByWholeLoginAndNeedTheCoreRight(): void
    {
        $now = date('Y-m-d H:i:s');
        $this->event('login', $this->login . ' log in from IP 192.0.2.10', $now);
        $this->event('login', 'Failed login for ' . $this->login . ' from IP 192.0.2.11', $now);
        $this->event('Impersonate', 'glpi starts impersonating user ' . $this->login, $now);
        $this->event('login', $this->login . 'x log in from IP 192.0.2.12', $now);
        $this->event('cron', $this->login . ' log in from IP 192.0.2.13', $now);

        $user = $this->user();
        $events = AccountActivity::read(Rules::SOURCE_EVENTS, $user, $this->filters(), 0, 50);
        $this->assertSame(3, $events['total']);
        $kinds = array_column($events['rows'], 'kind');
        sort($kinds);
        $this->assertSame(['impersonate', 'login_failure', 'login_success'], $kinds);
        $this->assertSame(
            1,
            AccountActivity::read(
                Rules::SOURCE_EVENTS,
                $user,
                $this->filters(['action' => 'impersonate']),
                0,
                50
            )['total']
        );
        $this->assertSame(
            2,
            AccountActivity::read(Rules::SOURCE_EVENTS, $user, $this->filters(['action' => 'login']), 0, 50)['total']
        );

        $this->onlyEntityA(false);
        $hidden = AccountActivity::read(Rules::SOURCE_EVENTS, $this->user(), $this->filters(), 0, 50);
        $this->assertSame(3, $hidden['total']);
        $this->assertSame(3, $hidden['hidden']);
        $this->assertSame([], $hidden['rows']);
    }

    public function testDownloadsOfAnotherEntityAreNotNamed(): void
    {
        $now = date('Y-m-d H:i:s');
        $docA = $this->document($this->entityA, 'PHPU1823-DOC-A');
        $docB = $this->document($this->entityB, 'PHPU1823-DOC-B');
        $this->download($docA, $now);
        $this->download($docB, $now);

        $all = AccountActivity::read(Rules::SOURCE_DOWNLOADS, $this->user(), $this->filters(), 0, 50);
        $this->assertSame(2, $all['total']);
        $this->assertStringContainsString('PHPU1823-DOC-B', self::names($all['rows']));

        $this->onlyEntityA();
        $limited = AccountActivity::read(Rules::SOURCE_DOWNLOADS, $this->user(), $this->filters(), 0, 50);
        $this->assertSame(2, $limited['total']);
        $this->assertSame(1, $limited['hidden']);
        $this->assertSame('PHPU1823-DOC-A (' . $docA . ')', self::names($limited['rows']));
    }

    /**
     * Le compte d'une autre entité est refusé par User::canViewItem(), qui laisse tout voir en ligne
     * de commande (Session::canViewAllEntities()) : ce cas est vérifié de bout en bout
     * (tests/security/access-matrix.d/1823-activite-compte.sh). Ici : compte absent, droit absent.
     */
    public function testAccountNeedsTheUserReadRight(): void
    {
        $this->assertInstanceOf(User::class, AccountActivity::investigable($this->target));
        $this->assertNull(AccountActivity::investigable(0));
        $this->assertNull(AccountActivity::investigable(999999999));
        $_SESSION['glpiactiveprofile'][User::$rightname] = 0;
        $this->assertNull(AccountActivity::investigable($this->target));
    }

    public function testExtractIsAttachedToTheIncidentAsSealedEvidence(): void
    {
        global $DB;

        $this->log(Computer::class, $this->computerA, 20, date('Y-m-d H:i:s'));
        $incidentId = (int) (new PluginGrcmanagerSecurityIncident())->add([
            'name' => 'PHPUnit 1823 compte compromis', 'entities_id' => $this->entityA, 'content' => 'Fictif.',
        ]);
        $this->assertGreaterThan(0, $incidentId);
        $this->assertArrayHasKey($incidentId, AccountActivity::attachableIncidents());
        $incident = new PluginGrcmanagerSecurityIncident();
        $this->assertTrue($incident->getFromDB($incidentId));
        $auditBefore = countElementsInTable(AuditLog::getTable(), ['action' => 'export', 'items_id' => $this->target]);

        $attached = AccountActivityExtract::attach($incident, $this->user(), $this->filters());
        $this->assertNotNull($attached);
        $this->assertSame(64, strlen($attached['hash']));
        $this->assertCount(2, $attached['documents']);
        foreach ($attached['documents'] as $documentsId) {
            $this->assertSame(
                ['itemtype' => PluginGrcmanagerSecurityIncident::class, 'items_id' => $incidentId],
                RestrictedDocument::sourceOf($documentsId)
            );
            $this->assertSame(1, countElementsInTable(Document_Item::getTable(), [
                'documents_id' => $documentsId,
                'itemtype'     => PluginGrcmanagerSecurityIncident::class,
                'items_id'     => $incidentId,
            ]));
        }
        $evidence = SecurityIncidentEvidence::getForIncident($incidentId);
        $this->assertCount(2, $evidence);
        $this->assertSame(['present', 'present'], array_column($evidence, 'status'));
        $csvDocument = new Document();
        $this->assertTrue($csvDocument->getFromDB($attached['documents'][0]));
        $this->assertSame(
            $attached['hash'],
            hash_file('sha256', GLPI_DOC_DIR . '/' . $csvDocument->fields['filepath']),
            'empreinte du CSV joint'
        );
        $this->assertSame(
            $auditBefore + 1,
            countElementsInTable(AuditLog::getTable(), ['action' => 'export', 'items_id' => $this->target])
        );
        $this->assertGreaterThan(0, countElementsInTable('glpi_logs', [
            'itemtype' => PluginGrcmanagerSecurityIncident::class,
            'items_id' => $incidentId,
            'new_value' => ['LIKE', '%' . $attached['hash'] . '%'],
        ]));

        // Sans le droit de modifier l'incident : rien n'est joint.
        $_SESSION['glpiactiveprofile'][PluginGrcmanagerSecurityIncident::$rightname] = READ;
        $this->assertNull(AccountActivityExtract::attach($incident, $this->user(), $this->filters()));
        $this->assertSame([], AccountActivity::attachableIncidents());
        $this->assertCount(2, SecurityIncidentEvidence::getForIncident($incidentId));
        $DB->delete('glpi_documents', ['id' => $attached['documents']]);
    }

    public function testCsvListsHiddenAndTruncatedLinesWithoutNames(): void
    {
        $csv = AccountActivityExtract::csv([
            Rules::SOURCE_ITEMS => [
                'total'     => Rules::EXTRACT_MAX + 5,
                'rows'      => [[
                    'source' => Rules::SOURCE_ITEMS, 'date' => '2026-12-01 10:00:00', 'action' => 'x',
                    'type' => 'T', 'name' => '=cmd|calc', 'field' => 'f', 'old' => 'o', 'new' => 'n',
                    'account' => 'a (1)',
                ]],
                'hidden'    => 4,
                'truncated' => true,
            ],
        ]);
        $lines = array_values(array_filter(explode("\n", trim($csv))));
        $this->assertCount(4, $lines, 'en-tête, une ligne, lignes non détaillées, plafond');
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=cmd|calc", $csv, 'formule neutralisée');
        $this->assertStringContainsString('4', $lines[2]);
        $this->assertStringContainsString((string) (Rules::EXTRACT_MAX + 5), $lines[3]);
        $this->assertCount(9, AccountActivityExtract::csvHeaders());
        $this->assertSame('compte', AccountActivityExtract::slug('../'));
        $this->assertSame('jean.dupont-x', AccountActivityExtract::slug('Jean.Dupont X'));
    }

    public function testAllDownloadsOptionIsOffByDefaultAndHonoursExclusions(): void
    {
        $pending = new \ReflectionProperty(DocumentAccess::class, 'pending');
        $pending->setValue(null, []);
        $docId = $this->document($this->entityA, 'PHPU1823-DOC-OPTION');
        $document = new Document();
        $this->assertTrue($document->getFromDB($docId));
        $_SERVER['REQUEST_URI'] = '/front/document.send.php?docid=' . $docId;
        $_GET['docid'] = (string) $docId;

        $this->assertFalse(DocumentDownloadLog::config()['enabled'], 'désactivée par défaut');
        DocumentDownloadLog::onDocumentCan($document);
        $this->assertSame([], $pending->getValue());

        $this->assertTrue(DocumentDownloadLog::saveConfig('1', '30', "collecteur\n" . $_SESSION['glpiname']));
        $this->assertFalse(DocumentDownloadLog::saveConfig('1', '30', "collecteur\n" . $_SESSION['glpiname']));
        DocumentDownloadLog::onDocumentCan($document);
        $this->assertSame([], $pending->getValue(), 'compte exclu');

        DocumentDownloadLog::saveConfig('1', '30', 'collecteur');
        $config = DocumentDownloadLog::config();
        $this->assertTrue($config['enabled']);
        $this->assertSame(30, $config['retention_days']);
        $this->assertSame(['collecteur'], $config['excluded']);
        // Le contrôle de GLPI (Hooks::ITEM_CAN) déclenche la note, comme front/document.send.php.
        $this->assertTrue($document->can($docId, READ));
        $this->assertArrayHasKey($docId, $pending->getValue());

        // Autre requête que le téléchargement de ce document : rien.
        $pending->setValue(null, []);
        $_SERVER['REQUEST_URI'] = '/front/document.form.php';
        DocumentDownloadLog::onDocumentCan($document);
        $this->assertSame([], $pending->getValue());
        $pending->setValue(null, []);
    }

    public function testRetentionAndPurgeKeepRestrictedDocumentHistory(): void
    {
        $docId = $this->document($this->entityA, 'PHPU1823-DOC-RET');
        $this->download($docId, date('Y-m-d H:i:s', strtotime('-40 days')));
        $this->download($docId, date('Y-m-d H:i:s'));
        $this->download($docId, date('Y-m-d H:i:s', strtotime('-40 days')), \GlpiPlugin\Grcmanager\Audit::class);
        $count = fn (): int => countElementsInTable(DocumentAccess::TABLE, ['users_id' => $this->target]);
        $this->assertSame(3, $count());

        $this->assertSame(0, DocumentDownloadLog::purgeExpired(0, date('Y-m-d H:i:s')));
        $this->assertSame(1, DocumentDownloadLog::purgeExpired(30, date('Y-m-d H:i:s')));
        $this->assertSame(2, $count(), 'historique du document restreint gardé');

        DocumentDownloadLog::saveConfig('0', '0', '');
        $task = new \CronTask();
        $this->assertSame(0, DocumentDownloadLog::cronDocumentdownloadretention($task));
        $this->assertArrayHasKey('description', DocumentDownloadLog::cronInfo(DocumentDownloadLog::CRON_NAME));
        $this->assertSame([], DocumentDownloadLog::cronInfo('other'));

        $this->assertSame(1, DocumentDownloadLog::purgeUser($this->target));
        $this->assertSame(1, $count());
        $this->assertSame(0, DocumentDownloadLog::purgeUser(0));
    }

    public function testConfigurationBlockNeedsBothRights(): void
    {
        $this->openBlockSession();
        try {
            $this->assertArrayHasKey('account_activity', AccountActivityBlock::data());
            $this->assertFalse(AccountActivityBlock::handle());
            $_SESSION['glpiactiveprofile'][\GlpiPlugin\Grcmanager\Install\Installer::SENSITIVE_RIGHT] = READ;
            $denied = $this->submit(AccountActivityBlock::class, [
                'update_account_activity'            => '1',
                'account_activity_log_all_downloads' => '1',
            ]);
            $this->assertSame('denied', $denied['result']);
            $this->assertFalse(DocumentDownloadLog::config()['enabled']);
        } finally {
            $this->closeBlockSession();
        }
    }

    public function testDescriptorsAndInstaller(): void
    {
        $pages = AccountActivityFeature::menuPages();
        $this->assertArrayHasKey(AccountActivity::class, $pages[PluginGrcmanagerSecurityIncident::class]);
        $this->assertArrayHasKey('accountactivity', AccountActivityFeature::pageHelp());
        $this->assertSame([DocumentDownloadLog::class], AccountActivityTables::pluginClasses());
        $this->assertTrue(AccountActivity::canView());
        $this->assertStringEndsWith('/front/accountactivity.php', AccountActivity::getSearchURL());
        $this->assertNotSame('', AccountActivity::getTypeName());
        $this->assertNotSame('', DocumentDownloadLog::getTypeName());
        $this->assertSame('ti ti-user-search', AccountActivity::getIcon());
        $this->assertCount(4, AccountActivity::eventKindLabels());

        $migration = new \Migration('1823');
        AccountActivityTables::install('unsigned', 'utf8mb4', 'utf8mb4_unicode_ci');
        AccountActivityTables::migrate($migration);
        AccountActivityTables::uninstall($migration);
        $this->assertSame(1, countElementsInTable('glpi_crontasks', [
            'itemtype' => DocumentDownloadLog::class,
            'name'     => DocumentDownloadLog::CRON_NAME,
        ]));
    }
}
