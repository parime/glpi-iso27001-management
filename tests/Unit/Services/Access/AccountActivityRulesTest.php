<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Access;

use GlpiPlugin\Grcmanager\Services\Access\AccountActivityRules as Rules;
use GlpiPlugin\Grcmanager\Services\Access\DocumentDownloadRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1823 : règles de la vue « Activité d'un compte » et du journal des téléchargements.
 * Données fictives ; aucun libellé traduit n'est comparé.
 */
final class AccountActivityRulesTest extends TestCase
{
    public function testFiltersDefaultToTheLastThirtyDays(): void
    {
        $filters = Rules::normalizeFilters([], '2026-12-24');
        self::assertSame(
            ['users_id' => 0, 'from' => '2026-11-24', 'to' => '2026-12-24', 'itemtype' => '', 'action' => ''],
            $filters
        );
    }

    public function testFiltersAreCleaned(): void
    {
        $filters = Rules::normalizeFilters([
            'users_id' => '7',
            'from'     => '2026-12-20',
            'to'       => '2026-12-01',
            'itemtype' => 'Computer',
            'action'   => Rules::LOGIN_FAILED,
        ], '2026-12-24');
        // Dates inversées remises dans l'ordre.
        self::assertSame('2026-12-01', $filters['from']);
        self::assertSame('2026-12-20', $filters['to']);
        self::assertSame(7, $filters['users_id']);
        self::assertSame('Computer', $filters['itemtype']);
        self::assertSame(Rules::LOGIN_FAILED, $filters['action']);

        $bad = Rules::normalizeFilters([
            'users_id' => '-3',
            'from'     => '2026-02-30',
            'to'       => 'demain',
            'itemtype' => "Computer'; DROP",
            'action'   => 'nimporte',
        ], '2026-12-24');
        self::assertSame(0, $bad['users_id']);
        self::assertSame('2026-12-24', $bad['to']);
        self::assertSame('2026-11-24', $bad['from']);
        self::assertSame('', $bad['itemtype']);
        self::assertSame('', $bad['action']);
        self::assertSame(
            'GlpiPlugin\\Grcmanager\\Risk',
            Rules::normalizeFilters(['itemtype' => 'GlpiPlugin\\Grcmanager\\Risk'], '2026-12-24')['itemtype']
        );
    }

    public function testHistoryCategories(): void
    {
        self::assertSame(Rules::CREATE, Rules::historyCategory(20));
        self::assertSame(Rules::UPDATE, Rules::historyCategory(0));
        self::assertSame(Rules::TRASH, Rules::historyCategory(13));
        self::assertSame(Rules::RESTORE, Rules::historyCategory(14));
        self::assertSame(Rules::LINK_ADD, Rules::historyCategory(15));
        self::assertSame(Rules::LINK_REMOVE, Rules::historyCategory(19));
        self::assertSame(Rules::OTHER, Rules::historyCategory(28));
        self::assertSame(Rules::OTHER, Rules::historyCategory(1000));

        self::assertSame([20], Rules::linkedActionsOf(Rules::CREATE));
        self::assertNull(Rules::linkedActionsOf(Rules::OTHER));
        self::assertSame([], Rules::linkedActionsOf(Rules::LOGIN));
        self::assertNotContains(28, Rules::knownLinkedActions());
        self::assertContains(0, Rules::knownLinkedActions());
    }

    public function testSourcesWantedByTheActionFilter(): void
    {
        self::assertTrue(Rules::wantsHistory(''));
        self::assertTrue(Rules::wantsEvents(''));
        self::assertTrue(Rules::wantsDownloads(''));

        self::assertTrue(Rules::wantsHistory(Rules::OTHER));
        self::assertFalse(Rules::wantsEvents(Rules::UPDATE));
        self::assertFalse(Rules::wantsHistory(Rules::LOGIN));
        self::assertTrue(Rules::wantsEvents(Rules::IMPERSONATION));
        self::assertFalse(Rules::wantsDownloads(Rules::LOGIN));
        self::assertTrue(Rules::wantsDownloads(Rules::DOWNLOAD));
        self::assertFalse(Rules::wantsHistory(Rules::DOWNLOAD));
    }

    public function testRoleInTheAuthorWrittenByGlpi(): void
    {
        self::assertSame('self', Rules::roleInUserName('Martin Alice (12)', 12));
        // « (12) » trouvé par LIKE dans « (125) » ? Non, mais un nom peut citer un autre nombre.
        self::assertNull(Rules::roleInUserName('Martin Alice (125)', 12));
        self::assertNull(Rules::roleInUserName('Martin Alice (125)', 0));
        self::assertNull(Rules::roleInUserName('cron_task', 12));
        // Prise d'identité : « Nom (id) <texte traduit> Autre (id2) ».
        self::assertSame('impersonated', Rules::roleInUserName('Martin Alice (12) xx Admin Root (2)', 12));
        self::assertSame('impersonator', Rules::roleInUserName('Martin Alice (12) xx Admin Root (2)', 2));
        self::assertNull(Rules::roleInUserName('Martin Alice (12) xx Admin Root (2)', 7));
    }

    public function testLoginMentionIsAWholeWord(): void
    {
        self::assertTrue(Rules::mentionsLogin('bob log in from IP 192.0.2.10', 'bob'));
        self::assertTrue(Rules::mentionsLogin('Failed login for bob from IP 192.0.2.10', 'bob'));
        self::assertFalse(Rules::mentionsLogin('bobby log in from IP 192.0.2.10', 'bob'));
        self::assertFalse(Rules::mentionsLogin('x-bob log in', 'bob'));
        self::assertTrue(Rules::mentionsLogin('a.b+c@example.org log in from IP ::1', 'a.b+c@example.org'));
        self::assertFalse(Rules::mentionsLogin('anything', ''));
    }

    public function testEventCategories(): void
    {
        $formats = [
            Rules::LOGIN        => ['%1$s log in from IP %2$s', '%1$s connecte depuis %2$s'],
            Rules::LOGIN_FAILED => ['Failed login for %1$s from IP %2$s'],
            Rules::LOGIN_DENIED => ['Login for %1$s denied by authorization rules from IP %2$s'],
        ];
        self::assertSame(Rules::LOGIN, Rules::eventCategory('login', 'bob log in from IP 192.0.2.1', $formats));
        self::assertSame(Rules::LOGIN, Rules::eventCategory('login', 'bob connecte depuis 192.0.2.1', $formats));
        self::assertSame(
            Rules::LOGIN_FAILED,
            Rules::eventCategory('login', 'Failed login for bob from IP 192.0.2.1', $formats)
        );
        self::assertSame(
            Rules::LOGIN_DENIED,
            Rules::eventCategory('login', 'Login for bob denied by authorization rules from IP 192.0.2.1', $formats)
        );
        self::assertSame(
            Rules::IMPERSONATION,
            Rules::eventCategory('Impersonate', 'glpi starts impersonating user bob', $formats)
        );
        // Message dans une langue inconnue : reste une connexion, texte brut montré.
        self::assertSame(Rules::LOGIN, Rules::eventCategory('login', 'bob ??? 192.0.2.1', $formats));
    }

    public function testFormatToRegexIsLiteral(): void
    {
        $regex = Rules::formatToRegex('%1$s (x.y) %2$s');
        self::assertSame(1, preg_match($regex, 'bob (x.y) 192.0.2.1'));
        self::assertSame(0, preg_match($regex, 'bob (xzy) 192.0.2.1'));
    }

    public function testIpOfALoginMessage(): void
    {
        self::assertSame('192.0.2.10', Rules::ipOf('bob log in from IP 192.0.2.10'));
        self::assertSame('2001:db8::1', Rules::ipOf('bob log in from IP 2001:db8::1'));
        self::assertSame('', Rules::ipOf('glpi starts impersonating user bob'));
    }

    public function testPlainTextAndSorting(): void
    {
        self::assertSame('Statut : Nouveau → En cours', Rules::plainText("Statut : <b>Nouveau</b>\n → En cours"));
        self::assertSame('<script>', Rules::plainText('&lt;script&gt;'));

        $sorted = Rules::sortEntries([
            ['date' => '2026-12-01 10:00:00', 'source' => 'history', 'id' => 1],
            ['date' => '2026-12-03 10:00:00', 'source' => 'event', 'id' => 5],
            ['date' => '2026-12-01 10:00:00', 'source' => 'history', 'id' => 2],
        ]);
        self::assertSame([5, 2, 1], array_column($sorted, 'id'));

        self::assertSame(64, strlen(Rules::fingerprint('a;b')));
        self::assertSame(hash('sha256', 'a;b'), Rules::fingerprint('a;b'));
    }

    public function testDownloadRetentionAndExclusions(): void
    {
        self::assertSame(180, DocumentDownloadRules::normalizeRetention(null));
        self::assertSame(180, DocumentDownloadRules::normalizeRetention('abc'));
        self::assertSame(1, DocumentDownloadRules::normalizeRetention('0'));
        self::assertSame(1095, DocumentDownloadRules::normalizeRetention('99999'));
        self::assertSame(30, DocumentDownloadRules::normalizeRetention(' 30 '));

        self::assertSame([3, 9], DocumentDownloadRules::normalizeExcluded(['9', '3', '3', '0', 'x', '-1']));
        self::assertSame([4], DocumentDownloadRules::normalizeExcluded('[4]'));
        self::assertSame([], DocumentDownloadRules::normalizeExcluded('pas du json'));
        self::assertSame([], DocumentDownloadRules::normalizeExcluded(12));
        self::assertCount(50, DocumentDownloadRules::normalizeExcluded(range(1, 80)));

        self::assertSame('2026-11-24 10:00:00', DocumentDownloadRules::retentionLimit(30, '2026-12-24 10:00:00'));
        self::assertNull(DocumentDownloadRules::retentionLimit(30, 'pas une date'));
    }
}
