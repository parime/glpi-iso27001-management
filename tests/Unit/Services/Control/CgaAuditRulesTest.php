<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Control;

use GlpiPlugin\Grcmanager\Config\Block\CgaAuditBlock;
use GlpiPlugin\Grcmanager\Services\Control\CgaAuditRules as Rules;
use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1908 : règles des preuves tirées de l'audit de Configuration GLPI Auto (jeu fictif).
 * Assertions sur des statuts, des codes et des dates, jamais sur des libellés traduits.
 */
final class CgaAuditRulesTest extends TestCase
{
    private const TODAY = '2026-03-31';

    /**
     * @param array<string, string> $statuses
     * @return array{date: string, score: ?int, statuses: array<string, string>}
     */
    private static function photo(string $day, array $statuses, ?int $score = 70): array
    {
        return ['date' => $day . ' 08:00:00', 'score' => $score, 'statuses' => $statuses];
    }

    /**
     * @param list<array{date: string, score: ?int, statuses: array<string, string>}> $runs
     * @return array<string, mixed>|null
     */
    private static function evidence(string $code, array $runs, bool $blueprint = true): ?array
    {
        return Rules::evidence($code, $runs, Rules::mapping([]), 30, self::TODAY, $blueprint);
    }

    public function testDefaultMappingOnlyCitesAnnexAControls(): void
    {
        foreach (Rules::DEFAULT_MAPPING as $key => $codes) {
            self::assertTrue(Rules::isCheckKey($key), $key);
            foreach ($codes as $code) {
                self::assertArrayHasKey($code, ControlCatalogDefaults::CONTROLS, $key);
            }
        }
        // Mesures citées par l'issue.
        foreach (['A.5.17', 'A.8.2', 'A.8.5', 'A.8.9', 'A.8.15', 'A.8.32'] as $code) {
            self::assertNotSame([], Rules::checksFor($code, Rules::mapping([])), $code);
        }
        self::assertContains(Rules::DRIFT_CHECK, Rules::checksFor('A.8.9', Rules::mapping([])));
        self::assertSame([], Rules::checksFor('A.5.1', Rules::mapping([])));
    }

    public function testSettingsAreBoundedAndCleaned(): void
    {
        self::assertSame(['enabled' => true, 'max_age_days' => 30, 'mapping' => []], Rules::settings(null));
        self::assertSame(
            [
                'enabled'      => false,
                'max_age_days' => Rules::MAX_AGE_LIMIT,
                'mapping'      => ['weak_password_policy' => ['A.5.17', 'A.8.5'], 'antivirus' => []],
            ],
            Rules::settings([
                'enabled'      => false,
                'max_age_days' => '99999',
                'mapping'      => [
                    'weak_password_policy' => ['A.8.5', 'A.5.17', 'A.8.5', 'A.9.99', ['A.5.1']],
                    'antivirus'            => '',
                    '<script>'             => ['A.5.1'],
                    '12'                   => ['A.5.1'],
                ],
            ])
        );
        self::assertSame(30, Rules::maxAge('-4'));
        self::assertSame(30, Rules::maxAge('abc'));
    }

    public function testOnlyChangedChecksAreStored(): void
    {
        $mapping = Rules::mapping(['antivirus' => [], 'nouveau_controle' => ['A.5.1']]);
        self::assertSame(['antivirus' => [], 'nouveau_controle' => ['A.5.1']], Rules::customMapping($mapping));
        self::assertSame([], Rules::customMapping(Rules::DEFAULT_MAPPING));
    }

    public function testFormInputKeepsHiddenChecksAndEmptiesDisplayedOnes(): void
    {
        $before = ['enabled' => true, 'max_age_days' => 30, 'mapping' => ['controle_futur' => ['A.5.2']]];
        $after = CgaAuditBlock::input([
            'cga_max_age_days' => '45',
            'cga_checks'       => ['antivirus', 'weak_password_policy', ['x']],
            'cga_mapping'      => ['weak_password_policy' => ['A.5.17'], 'jamais_affiche' => ['A.5.1']],
        ], $before);
        self::assertFalse($after['enabled']);
        self::assertSame(45, $after['max_age_days']);
        self::assertSame([
            'controle_futur'       => ['A.5.2'],
            'antivirus'            => [],
            'weak_password_policy' => ['A.5.17'],
        ], $after['mapping']);

        self::assertSame(
            ['enabled' => true, 'max_age_days' => 30],
            array_diff_key(CgaAuditBlock::input(['reset_cga_audit_mapping' => '1'], $before), ['mapping' => 0])
        );
        self::assertSame([], CgaAuditBlock::input(['reset_cga_audit_mapping' => '1'], $before)['mapping']);
    }

    public function testRunRejectsUnreadableRowsAndUnknownStatuses(): void
    {
        self::assertNull(Rules::run(['date_creation' => null, 'statuses' => '{}']));
        self::assertNull(Rules::run(['date_creation' => '2026-03-01 08:00:00', 'statuses' => 'pas du json']));
        self::assertNull(Rules::run([]));
        $run = Rules::run([
            'date_creation' => '2026-03-01 08:00:00',
            'score'         => '142',
            'statuses'      => '{"antivirus":"ok","end_of_life":"inconnu","<b>":"ok","session_security":["ok"]}',
        ]);
        self::assertNotNull($run);
        self::assertSame(['antivirus' => 'ok'], $run['statuses']);
        self::assertSame(100, $run['score']);
    }

    public function testChecksOfTheControlAreListedWorstFirst(): void
    {
        $evidence = self::evidence('A.8.2', [self::photo('2026-03-30', [
            'default_credentials_still_active' => 'ok',
            'privileged_accounts_without_2fa'  => 'warning',
            'privileged_accounts_review'       => 'critical',
            'antivirus'                        => 'critical',
        ])]);
        self::assertNotNull($evidence);
        self::assertSame(['critical', 'warning', 'ok'], array_column($evidence['checks'], 'status'));
        self::assertNotContains('antivirus', array_column($evidence['checks'], 'key'));
        self::assertFalse($evidence['expired']);
        self::assertTrue($evidence['assessed']);
        self::assertSame('2026-04-29', $evidence['valid_until']);
        self::assertSame(70, $evidence['score']);
        self::assertSame('warning', $evidence['score_color']);
    }

    public function testNoAuditOrNoCheckOfTheControlGivesNothing(): void
    {
        self::assertNull(self::evidence('A.8.2', []));
        self::assertNull(self::evidence('A.5.1', [self::photo('2026-03-30', ['antivirus' => 'ok'])]));
        // Version de CGA qui n'a pas encore ce contrôle : absent, jamais « réussi ».
        self::assertNull(self::evidence('A.8.7', [self::photo('2026-03-30', ['end_of_life' => 'ok'])]));
    }

    public function testValidityLastDayIncludedThenExpired(): void
    {
        self::assertFalse(Rules::isExpired('2026-03-01 23:59:00', 30, self::TODAY));
        self::assertTrue(Rules::isExpired('2026-02-28 08:00:00', 30, self::TODAY));
    }

    public function testGapNeedsTwoCriticalAuditsInARowStillValid(): void
    {
        $critical = ['antivirus' => 'critical'];
        $two = [self::photo('2026-03-30', $critical), self::photo('2026-03-20', $critical)];
        self::assertTrue(Rules::gapDue('antivirus', $two, 30, self::TODAY));
        self::assertTrue((self::evidence('A.8.7', $two) ?? [])['checks'][0]['gap_due']);

        self::assertFalse(Rules::gapDue('antivirus', [], 30, self::TODAY));
        self::assertFalse(Rules::gapDue('antivirus', [$two[0]], 30, self::TODAY), 'un seul échec');
        self::assertFalse(Rules::gapDue(
            'antivirus',
            [self::photo('2026-03-30', ['antivirus' => 'ok']), $two[1]],
            30,
            self::TODAY
        ), 'corrigé');
        self::assertFalse(Rules::gapDue('antivirus', [
            $two[0], self::photo('2026-03-25', ['antivirus' => 'ok']), $two[1],
        ], 30, self::TODAY), 'pas de suite');
        self::assertFalse(Rules::gapDue('antivirus', $two, 30, '2026-06-30'), 'audit périmé');
        $warning = ['antivirus' => 'warning'];
        self::assertFalse(Rules::gapDue('antivirus', [
            self::photo('2026-03-30', $warning), self::photo('2026-03-20', $warning),
        ], 30, self::TODAY), 'à surveiller seulement');
    }

    public function testStreakGivesTheStartOfTheCurrentStatus(): void
    {
        $runs = [
            self::photo('2026-03-30', ['antivirus' => 'critical']),
            self::photo('2026-03-20', ['antivirus' => 'critical']),
            self::photo('2026-03-10', ['antivirus' => 'warning']),
            self::photo('2026-03-01', ['antivirus' => 'critical']),
        ];
        self::assertSame(['since' => '2026-03-20 08:00:00', 'runs' => 2], Rules::streak('antivirus', $runs));
        self::assertSame(['since' => '', 'runs' => 0], Rules::streak('absent', $runs));
    }

    public function testDriftWithoutAnyAppliedBlueprintProvesNothing(): void
    {
        $runs = [self::photo('2026-03-30', [Rules::DRIFT_CHECK => 'ok'], null)];
        $without = self::evidence('A.8.32', $runs, false);
        self::assertNotNull($without);
        self::assertFalse($without['assessed']);
        self::assertTrue($without['checks'][0]['no_blueprint']);
        self::assertSame(Rules::STATUS_NOT_APPLICABLE, $without['checks'][0]['status']);
        self::assertSame('secondary', $without['score_color']);

        $with = self::evidence('A.8.32', $runs, true);
        self::assertNotNull($with);
        self::assertTrue($with['assessed']);
        self::assertSame(Rules::STATUS_OK, $with['checks'][0]['status']);
    }
}
