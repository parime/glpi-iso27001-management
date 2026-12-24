<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\AccountActivity;

use GlpiPlugin\Grcmanager\Services\AccountActivity\AccountActivityRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1823 : règles de la vue « Activité d'un compte ». Aucun libellé traduit n'est comparé.
 */
final class AccountActivityRulesTest extends TestCase
{
    private const TODAY = '2026-12-24 10:00:00';

    public function testDefaultPeriodIsTheLastThirtyDays(): void
    {
        $filters = Rules::normalizeFilters([], self::TODAY);

        $this->assertSame('2026-11-25', $filters['from']);
        $this->assertSame('2026-12-24', $filters['to']);
        $this->assertSame(0, $filters['users_id']);
        $this->assertSame('', $filters['itemtype']);
        $this->assertSame('', $filters['action']);
        $this->assertSame(['items' => 1, 'events' => 1, 'downloads' => 1], $filters['pages']);
        $this->assertSame(['2026-11-25 00:00:00', '2026-12-24 23:59:59'], Rules::period($filters));
    }

    public function testPeriodIsBoundedAndOrdered(): void
    {
        $swapped = Rules::normalizeFilters(['from' => '2026-12-10', 'to' => '2026-12-01'], self::TODAY);
        $this->assertSame(['2026-12-01', '2026-12-10'], [$swapped['from'], $swapped['to']]);

        $long = Rules::normalizeFilters(['from' => '2020-01-01', 'to' => '2026-12-24'], self::TODAY);
        $this->assertSame('2026-12-24', $long['to']);
        $this->assertSame('2025-12-24', $long['from'], 'au plus 366 jours, jour de fin compris');

        $invalid = Rules::normalizeFilters(['from' => '2026-02-30', 'to' => 'demain'], self::TODAY);
        $this->assertSame(['2026-11-25', '2026-12-24'], [$invalid['from'], $invalid['to']]);

        $fromOnly = Rules::normalizeFilters(['to' => '2026-06-30'], self::TODAY);
        $this->assertSame('2026-06-01', $fromOnly['from']);

        $badToday = Rules::normalizeFilters([], 'pas une date');
        $this->assertSame(date('Y-m-d'), $badToday['to']);
    }

    public function testUnexpectedInputIsIgnored(): void
    {
        $filters = Rules::normalizeFilters([
            'users_id'      => ['12'],
            'itemtype'      => 'Computer; DROP TABLE',
            'action'        => 'drop',
            'page_items'    => ['3'],
            'page_events'   => '-2',
            'page_downloads' => '999999',
        ], self::TODAY);

        $this->assertSame(0, $filters['users_id']);
        $this->assertSame('', $filters['itemtype']);
        $this->assertSame('', $filters['action']);
        $this->assertSame(['items' => 1, 'events' => 1, 'downloads' => Rules::MAX_PAGE], $filters['pages']);

        $valid = Rules::normalizeFilters([
            'users_id' => '42',
            'itemtype' => 'GlpiPlugin\\Grcmanager\\Risk',
            'action'   => 'login',
            'page_events' => '3',
        ], self::TODAY);
        $this->assertSame(42, $valid['users_id']);
        $this->assertSame('GlpiPlugin\\Grcmanager\\Risk', $valid['itemtype']);
        $this->assertSame('login', $valid['action']);
        $this->assertSame(3, $valid['pages']['events']);
        $this->assertSame(0, Rules::normalizeFilters(['users_id' => '-4'], self::TODAY)['users_id']);
    }

    public function testPagination(): void
    {
        $this->assertSame(0, Rules::offset(1));
        $this->assertSame(Rules::PAGE_SIZE, Rules::offset(2));
        $this->assertSame(0, Rules::offset(-3));
        $this->assertSame(1, Rules::pageCount(0));
        $this->assertSame(1, Rules::pageCount(Rules::PAGE_SIZE));
        $this->assertSame(2, Rules::pageCount(Rules::PAGE_SIZE + 1));
        $this->assertSame(Rules::MAX_PAGE, Rules::pageCount(PHP_INT_MAX));
    }

    public function testSourcesFollowTheFilters(): void
    {
        $all = [Rules::SOURCE_ITEMS, Rules::SOURCE_EVENTS, Rules::SOURCE_DOWNLOADS];
        $this->assertSame($all, Rules::sources('', ''));
        $this->assertSame([Rules::SOURCE_EVENTS], Rules::sources('login', ''));
        $this->assertSame([Rules::SOURCE_EVENTS], Rules::sources('impersonate', 'Computer'));
        $this->assertSame([Rules::SOURCE_DOWNLOADS], Rules::sources('download', ''));
        $this->assertSame([Rules::SOURCE_ITEMS], Rules::sources('create', ''));
        $this->assertSame([Rules::SOURCE_ITEMS], Rules::sources('', 'Computer'));
        $this->assertContains('other', Rules::actionKeys());
    }

    public function testLinkedActionCategories(): void
    {
        $this->assertSame('create', Rules::categoryOf(20));
        $this->assertSame('update', Rules::categoryOf(0));
        $this->assertSame('delete', Rules::categoryOf(13));
        $this->assertSame('restore', Rules::categoryOf(14));
        $this->assertSame('link', Rules::categoryOf(15));
        $this->assertSame('other', Rules::categoryOf(1000));

        $this->assertSame(['in' => true, 'values' => [20]], Rules::linkedActionCriteria('create'));
        $other = Rules::linkedActionCriteria('other');
        $this->assertNotNull($other);
        $this->assertFalse($other['in']);
        $this->assertContains(20, $other['values']);
        $this->assertContains(0, $other['values']);
        $this->assertNull(Rules::linkedActionCriteria(''));
        $this->assertNull(Rules::linkedActionCriteria('login'));
    }

    public function testLogUserPatternIsDelimited(): void
    {
        $this->assertSame('%(12)%', Rules::logUserPattern(12));
        $this->assertSame('%(0)%', Rules::logUserPattern(-1));
    }

    public function testEventLoginRegexMatchesWholeLogins(): void
    {
        $regex = '/' . str_replace('/', '\\/', Rules::eventLoginRegex('j.dupont')) . '/i';

        $this->assertSame(1, preg_match($regex, 'j.dupont log in from IP 192.0.2.1'));
        $this->assertSame(1, preg_match($regex, 'Failed login for j.dupont from IP 192.0.2.1'));
        $this->assertSame(1, preg_match($regex, 'admin starts impersonating user j.dupont'));
        $this->assertSame(0, preg_match($regex, 'j.dupont2 log in from IP 192.0.2.1'));
        $this->assertSame(0, preg_match($regex, 'xj.dupont log in from IP 192.0.2.1'));
        $this->assertSame(0, preg_match($regex, 'jxdupont log in from IP 192.0.2.1'), 'le point est littéral');
    }

    public function testEventKindRecognisesCoreTemplates(): void
    {
        $success = ['%1$s log in from IP %2$s', '%1$s se connecte depuis l\'IP %2$s'];
        $failure = ['Failed login for %1$s from IP %2$s', 'Login for %1$s denied by authorization rules from IP %2$s'];

        $this->assertSame(
            'login_success',
            Rules::eventKind('login', 'bob log in from IP 192.0.2.1', 'bob', $success, $failure)
        );
        $this->assertSame(
            'login_success',
            Rules::eventKind('login', 'bob se connecte depuis l\'IP 192.0.2.1', 'bob', $success, $failure)
        );
        $this->assertSame(
            'login_failure',
            Rules::eventKind('login', 'Failed login for bob from IP 192.0.2.1', 'bob', $success, $failure)
        );
        $this->assertSame(
            'login_failure',
            Rules::eventKind(
                'login',
                'Login for bob denied by authorization rules from IP ::1',
                'bob',
                $success,
                $failure
            )
        );
        $this->assertSame('login', Rules::eventKind('login', 'Anmeldung bob', 'bob', $success, $failure));
        $this->assertSame('impersonate', Rules::eventKind('Impersonate', 'any', 'bob', $success, $failure));
        $this->assertFalse(Rules::matchesTemplate('', 'bob', 'bob'));
        $this->assertFalse(Rules::matchesTemplate('no placeholder', 'no placeholder', 'bob'));
    }

    public function testExcludedAccounts(): void
    {
        $excluded = Rules::parseExcluded(" glpi-agent \r\ncollector, Collector;\n\n" . str_repeat('x', 300));

        $this->assertSame(['glpi-agent', 'collector'], $excluded);
        $this->assertTrue(Rules::isExcluded('GLPI-Agent', $excluded));
        $this->assertFalse(Rules::isExcluded('glpi', $excluded));
        $this->assertFalse(Rules::isExcluded('  ', $excluded));
        $this->assertSame(['a', 'b'], Rules::parseExcluded(['a', 'b', 3]));
        $this->assertSame([], Rules::parseExcluded(42));
        $this->assertCount(Rules::EXCLUDED_MAX, Rules::parseExcluded(implode("\n", range(1, 150))));
    }

    public function testRetention(): void
    {
        $this->assertSame(Rules::RETENTION_DEFAULT_DAYS, Rules::normalizeRetention(null));
        $this->assertSame(Rules::RETENTION_DEFAULT_DAYS, Rules::normalizeRetention('abc'));
        $this->assertSame(0, Rules::normalizeRetention('-5'));
        $this->assertSame(30, Rules::normalizeRetention(' 30 '));
        $this->assertSame(Rules::RETENTION_MAX_DAYS, Rules::normalizeRetention(999999));

        $this->assertSame('2026-11-24 10:00:00', Rules::retentionLimit(30, self::TODAY));
        $this->assertNull(Rules::retentionLimit(0, self::TODAY));
        $this->assertNull(Rules::retentionLimit(30, 'jamais'));
    }
}
