<?php

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Computer;
use GlpiPlugin\Grcmanager\AccountActivity;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\DocumentDownload;
use GlpiPlugin\Grcmanager\RestrictedDocument;
use GlpiPlugin\Grcmanager\SecurityIncidentEvidence;
use GlpiPlugin\Grcmanager\Services\Access\AccountActivityRules as Rules;
use PluginGrcmanagerSecurityIncident;
use User;

/**
 * Issue #1823 : activité d'un compte, lue dans l'historique natif, le journal des événements et les
 * téléchargements notés. Données fictives ; seuls des identifiants, des catégories et des nombres
 * sont comparés (aucun libellé traduit).
 */
final class AccountActivityTest extends GrcmanagerIntegrationTestCase
{
    private const FROM = '2026-12-01';
    private const TO = '2026-12-20';

    /**
     * @return array{id: int, login: string, name: string}
     */
    private function account(string $firstname): array
    {
        $id = $this->createTestUser($firstname, 'Activite1823');
        $this->assertGreaterThan(0, $id);
        (new \Profile_User())->add(['users_id' => $id, 'profiles_id' => 1, 'entities_id' => 0]);
        $account = AccountActivity::account($id);
        $this->assertNotNull($account);

        return $account;
    }

    private function log(string $itemtype, int $itemsId, int $linkedAction, string $userName, string $date): void
    {
        global $DB;

        $this->assertTrue((bool) $DB->insert('glpi_logs', [
            'itemtype'         => $itemtype,
            'items_id'         => $itemsId,
            'itemtype_link'    => '',
            'linked_action'    => $linkedAction,
            'user_name'        => $userName,
            'date_mod'         => $date,
            'id_search_option' => 0,
            'old_value'        => '',
            'new_value'        => '',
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

    /**
     * @return array{users_id: int, from: string, to: string, itemtype: string, action: string}
     */
    private function filters(int $usersId, string $itemtype = '', string $action = ''): array
    {
        return Rules::normalizeFilters([
            'users_id' => $usersId, 'from' => self::FROM, 'to' => self::TO,
            'itemtype' => $itemtype, 'action' => $action,
        ], self::TO);
    }

    public function testHistoryEventsAndDownloadsOfOneAccount(): void
    {
        $alice = $this->account('Alice');
        $other = $this->account('Bob');
        $author = 'Activite1823 Alice (' . $alice['id'] . ')';

        $visible = (int) (new Computer())->add(['name' => 'PHPUnit 1823 poste A', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $visible);
        // Ordinateur d'une entité que la session ne voit pas : compté, jamais nommé.
        $hiddenEntity = 1823000 + random_int(1, 999);
        global $DB;
        $DB->insert('glpi_computers', ['name' => 'PHPUnit 1823 poste cache', 'entities_id' => $hiddenEntity]);
        $hidden = (int) $DB->insertId();

        $this->log(Computer::class, $visible, 20, $author, '2026-12-05 09:00:00');
        $this->log(Computer::class, $visible, 13, $author, '2026-12-06 09:00:00');
        // Une autre personne a agi sous l'identité d'Alice.
        $this->log(Computer::class, $visible, 0, $author . ' x Root (2)', '2026-12-07 09:00:00');
        $this->log(Computer::class, $hidden, 0, $author, '2026-12-08 09:00:00');
        // Autre compte dont l'identifiant contient celui d'Alice ; hors période.
        $this->log(Computer::class, $visible, 0, 'Quelquun (' . $alice['id'] . '9)', '2026-12-09 09:00:00');
        $this->log(Computer::class, $visible, 0, $author, '2026-11-01 09:00:00');

        $this->event('login', $alice['login'] . ' log in from IP 192.0.2.10', '2026-12-10 08:00:00');
        $this->event('login', 'Failed login for ' . $alice['login'] . ' from IP 192.0.2.11', '2026-12-10 07:59:00');
        $this->event('login', $alice['login'] . 'x log in from IP 192.0.2.12', '2026-12-10 08:01:00');
        $this->event('login', $other['login'] . ' log in from IP 192.0.2.13', '2026-12-10 08:02:00');

        $documentsId = (int) (new \Document())->add(['name' => 'PHPUnit 1823 document', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $documentsId);
        $this->assertTrue(DocumentDownload::log($documentsId, $alice['id'], '192.0.2.20', '2026-12-11 10:00:00'));
        $this->assertTrue(DocumentDownload::log($documentsId, $other['id'], '192.0.2.21', '2026-12-11 10:00:00'));

        $result = AccountActivity::collect($this->filters($alice['id']), $alice);
        $this->assertSame(1, $result['hidden']);
        $this->assertFalse($result['truncated']);
        $this->assertTrue($result['connections_allowed']);
        $counts = array_intersect_key($result['counts'], array_flip([
            Rules::CREATE, Rules::TRASH, Rules::UPDATE, Rules::LOGIN, Rules::LOGIN_FAILED, Rules::DOWNLOAD,
        ]));
        ksort($counts);
        $expected = [
            Rules::CREATE       => 1,
            Rules::TRASH        => 1,
            Rules::UPDATE       => 1,
            Rules::LOGIN        => 1,
            Rules::LOGIN_FAILED => 1,
            Rules::DOWNLOAD     => 1,
        ];
        ksort($expected);
        $this->assertSame($expected, $counts);
        $this->assertCount(6, $result['entries']);
        // Du plus récent au plus ancien : le téléchargement du 11, puis les connexions du 10.
        $this->assertSame(Rules::DOWNLOAD, $result['entries'][0]['category']);
        $this->assertSame('192.0.2.20', $result['entries'][0]['ip']);
        $this->assertSame('192.0.2.10', $result['entries'][1]['ip']);
        $impersonated = array_values(array_filter(
            $result['entries'],
            static fn (array $entry): bool => $entry['role'] !== ''
        ));
        $this->assertCount(1, $impersonated);
        $this->assertSame('impersonated', $impersonated[0]['role']);
        foreach ($result['entries'] as $entry) {
            $this->assertStringNotContainsString('poste cache', (string) $entry['item']);
        }
        $this->assertArrayHasKey(Computer::class, $result['types']);

        // Filtres : type d'élément, type d'action.
        $computers = AccountActivity::collect($this->filters($alice['id'], Computer::class), $alice);
        $this->assertSame(
            [Rules::SOURCE_HISTORY],
            array_values(array_unique(array_column($computers['entries'], 'source')))
        );
        $trash = AccountActivity::collect($this->filters($alice['id'], '', Rules::TRASH), $alice);
        $this->assertCount(1, $trash['entries']);
        $failed = AccountActivity::collect($this->filters($alice['id'], '', Rules::LOGIN_FAILED), $alice);
        $this->assertCount(1, $failed['entries']);
        $this->assertSame('192.0.2.11', $failed['entries'][0]['ip']);

        // Le CSV a un en-tête et une ligne par entrée ; son empreinte est stable.
        $csv = AccountActivity::csv($result['entries']);
        $this->assertSame(7, substr_count($csv, "\n"));
        $this->assertSame(Rules::fingerprint($csv), Rules::fingerprint(AccountActivity::csv($result['entries'])));
    }

    public function testConsultationIsRecordedInTheAuditLog(): void
    {
        $alice = $this->account('Carole');
        $before = countElementsInTable(AuditLog::getTable(), [
            'action' => 'view', 'itemtype' => AccountActivity::class, 'items_id' => $alice['id'],
        ]);
        AccountActivity::recordConsultation('view', $this->filters($alice['id']));
        $this->assertSame($before + 1, countElementsInTable(AuditLog::getTable(), [
            'action' => 'view', 'itemtype' => AccountActivity::class, 'items_id' => $alice['id'],
        ]));
        $this->assertNull(AccountActivity::account(0));
        $this->assertNull(AccountActivity::account(999999999));
    }

    public function testExtractAttachedToAnIncidentIsSealed(): void
    {
        $alice = $this->account('Denis');
        $incidentId = (int) (new PluginGrcmanagerSecurityIncident())->add([
            'name'        => 'PHPUnit 1823 compte compromis',
            'entities_id' => 0,
            'content'     => 'x',
        ]);
        $this->assertGreaterThan(0, $incidentId);
        $this->assertArrayHasKey($incidentId, AccountActivity::incidentChoices());

        $this->assertSame(2, AccountActivity::attachToIncident($incidentId, $this->filters($alice['id']), $alice));
        $links = countElementsInTable('glpi_documents_items', [
            'itemtype' => PluginGrcmanagerSecurityIncident::class, 'items_id' => $incidentId,
        ]);
        $this->assertSame(2, $links);
        $this->assertSame(2, countElementsInTable(SecurityIncidentEvidence::getTable(), [
            'plugin_grcmanager_securityincidents_id' => $incidentId, 'status' => 'present',
        ]));
        $this->assertSame(2, countElementsInTable(RestrictedDocument::TABLE, [
            'itemtype' => PluginGrcmanagerSecurityIncident::class, 'items_id' => $incidentId,
        ]));
        $this->assertSame(1, countElementsInTable(AuditLog::getTable(), [
            'action' => 'export', 'itemtype' => AccountActivity::class,
            'plugin_grcmanager_securityincidents_id' => $incidentId,
        ]));

        // Incident inconnu ou fermé : rien n'est joint.
        $this->assertSame(0, AccountActivity::attachToIncident(999999999, $this->filters($alice['id']), $alice));
    }

    public function testDownloadLogSettingsRetentionAndPurge(): void
    {
        $alice = $this->account('Emma');
        $this->assertFalse(DocumentDownload::settings()['enabled'], 'Désactivé par défaut.');

        DocumentDownload::saveSettings([
            DocumentDownload::ENABLED_KEY   => '1',
            DocumentDownload::RETENTION_KEY => '99999',
            DocumentDownload::EXCLUDED_KEY  => ['5', '5', 'x'],
        ]);
        $this->assertSame(['enabled' => true, 'retention' => 1095, 'excluded' => [5]], DocumentDownload::settings());

        $this->assertTrue(DocumentDownload::log(1, $alice['id'], '192.0.2.30', '2025-01-01 10:00:00'));
        $this->assertTrue(DocumentDownload::log(1, $alice['id'], '192.0.2.31', '2026-12-20 10:00:00'));
        $this->assertFalse(DocumentDownload::log(0, $alice['id'], '', null));

        $this->assertSame(1, DocumentDownload::purgeExpired(30, '2026-12-24 10:00:00'));
        $this->assertSame(1, countElementsInTable(DocumentDownload::getTable(), ['users_id' => $alice['id']]));

        // Purge définitive de l'utilisateur : ses téléchargements notés disparaissent.
        $this->assertTrue((new User())->delete(['id' => $alice['id']], true));
        $this->assertSame(0, countElementsInTable(DocumentDownload::getTable(), ['users_id' => $alice['id']]));

        $task = new \CronTask();
        $this->assertTrue($task->getFromDBbyName(DocumentDownload::class, DocumentDownload::CRON_NAME));
        $this->assertSame(DAY_TIMESTAMP, (int) $task->fields['frequency']);
        $this->assertNotEmpty(DocumentDownload::cronInfo(DocumentDownload::CRON_NAME));
    }
}
