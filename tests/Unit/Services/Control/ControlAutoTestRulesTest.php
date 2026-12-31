<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Control;

use GlpiPlugin\Grcmanager\Services\Control\ControlAutoTestRules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\KriRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1440 : règles des tests automatiques des mesures (résultat, échec en cours, escalade).
 */
final class ControlAutoTestRulesTest extends TestCase
{
    public function testInputsAreNormalized(): void
    {
        self::assertSame(Rules::FAIL_ORANGE, Rules::normalizeFailLevel('orange'));
        self::assertSame(Rules::FAIL_RED, Rules::normalizeFailLevel('<script>'), 'Valeur inconnue : rouge.');
        self::assertSame(12.5, Rules::normalizeThreshold('12,5'));
        self::assertSame(1000.0, Rules::normalizeThreshold('1 000'));
        self::assertNull(Rules::normalizeThreshold(''));
        self::assertNull(Rules::normalizeThreshold('douze'));
        self::assertSame(Rules::DEFAULT_ESCALATION_DAYS, Rules::normalizeEscalationDays('abc'));
        self::assertSame(0, Rules::normalizeEscalationDays('-3'));
        self::assertSame(Rules::MAX_ESCALATION_DAYS, Rules::normalizeEscalationDays(9999));
        self::assertTrue(Rules::isResult(Rules::NOT_MEASURED));
        self::assertFalse(Rules::isResult('ok'));
    }

    public function testResultFollowsTheIndicatorStatus(): void
    {
        $higher = KriRules::HIGHER_IS_WORSE;
        self::assertSame(Rules::FAILED, Rules::result(12.0, KriRules::RED, Rules::FAIL_RED, null, $higher));
        self::assertSame(Rules::PASSED, Rules::result(6.0, KriRules::ORANGE, Rules::FAIL_RED, null, $higher));
        self::assertSame(Rules::FAILED, Rules::result(6.0, KriRules::ORANGE, Rules::FAIL_ORANGE, null, $higher));
        self::assertSame(Rules::PASSED, Rules::result(1.0, KriRules::GREEN, Rules::FAIL_ORANGE, null, $higher));
        self::assertSame(
            Rules::NOT_MEASURED,
            Rules::result(1.0, KriRules::NONE, Rules::FAIL_RED, null, $higher),
            'Indicateur sans seuil : la condition ne peut pas être jugée.'
        );
        self::assertSame(Rules::NOT_MEASURED, Rules::result(null, KriRules::RED, Rules::FAIL_RED, null, $higher));
    }

    public function testOwnThresholdFollowsTheDirectionAndIsReachedFromEquality(): void
    {
        $higher = KriRules::HIGHER_IS_WORSE;
        $lower = KriRules::LOWER_IS_WORSE;
        self::assertSame(Rules::FAILED, Rules::result(5.0, KriRules::GREEN, Rules::FAIL_THRESHOLD, 5.0, $higher));
        self::assertSame(Rules::PASSED, Rules::result(4.9, KriRules::RED, Rules::FAIL_THRESHOLD, 5.0, $higher));
        self::assertSame(Rules::FAILED, Rules::result(95.0, KriRules::GREEN, Rules::FAIL_THRESHOLD, 95.0, $lower));
        self::assertSame(Rules::PASSED, Rules::result(99.0, KriRules::GREEN, Rules::FAIL_THRESHOLD, 95.0, $lower));
        self::assertSame(
            Rules::NOT_MEASURED,
            Rules::result(5.0, KriRules::GREEN, Rules::FAIL_THRESHOLD, null, $higher)
        );
    }

    public function testFailingSinceStartsOnTheFirstFailureAndEndsOnAPass(): void
    {
        self::assertSame('2026-03-02', Rules::failingSince(null, Rules::FAILED, '2026-03-02'));
        self::assertSame('2026-03-02', Rules::failingSince('2026-03-02', Rules::FAILED, '2026-03-05'));
        self::assertSame('2026-03-02', Rules::failingSince('2026-03-02', Rules::NOT_MEASURED, '2026-03-06'));
        self::assertNull(Rules::failingSince('2026-03-02', Rules::PASSED, '2026-03-07'));
        self::assertNull(Rules::failingSince('', Rules::NOT_MEASURED, '2026-03-07'));
        self::assertSame(3, Rules::failingDays('2026-03-02', '2026-03-05'));
        self::assertSame(0, Rules::failingDays(null, '2026-03-05'));
        self::assertSame(0, Rules::failingDays('2026-03-09', '2026-03-05'), 'Date future : aucun jour.');
    }

    public function testOwnerFirstThenEscalationAfterTheDelay(): void
    {
        $step = Rules::notificationStep(Rules::FAILED, Rules::NOTIFIED_NONE, '2026-03-02', 7, '2026-03-02');
        self::assertSame(['event' => 'failed', 'notified' => Rules::NOTIFIED_OWNER], $step);

        $step = Rules::notificationStep(Rules::FAILED, Rules::NOTIFIED_OWNER, '2026-03-02', 7, '2026-03-08');
        self::assertSame(['event' => null, 'notified' => Rules::NOTIFIED_OWNER], $step, 'Six jours : rien.');

        $step = Rules::notificationStep(Rules::FAILED, Rules::NOTIFIED_OWNER, '2026-03-02', 7, '2026-03-09');
        self::assertSame(['event' => 'escalated', 'notified' => Rules::NOTIFIED_ESCALATED], $step);

        $step = Rules::notificationStep(Rules::FAILED, Rules::NOTIFIED_ESCALATED, '2026-03-02', 7, '2026-03-20');
        self::assertSame(['event' => null, 'notified' => Rules::NOTIFIED_ESCALATED], $step, 'Une seule escalade.');

        $step = Rules::notificationStep(Rules::FAILED, Rules::NOTIFIED_OWNER, '2026-01-01', 0, '2026-03-20');
        self::assertSame(['event' => null, 'notified' => Rules::NOTIFIED_OWNER], $step, '0 : jamais d\'escalade.');

        $step = Rules::notificationStep(Rules::NOT_MEASURED, Rules::NOTIFIED_OWNER, '2026-01-01', 7, '2026-03-20');
        self::assertSame(['event' => null, 'notified' => Rules::NOTIFIED_OWNER], $step, 'Non mesuré : rien ne change.');

        $step = Rules::notificationStep(Rules::PASSED, Rules::NOTIFIED_ESCALATED, null, 7, '2026-03-20');
        self::assertSame(['event' => 'recovered', 'notified' => Rules::NOTIFIED_NONE], $step, 'Retour au vert.');

        $step = Rules::notificationStep(Rules::PASSED, Rules::NOTIFIED_NONE, null, 7, '2026-03-20');
        self::assertSame(['event' => null, 'notified' => Rules::NOTIFIED_NONE], $step, 'Aucun échec signalé.');
    }

    /** Issue #2012 : résultat proposé, jamais plus favorable que l'historique. */
    public function testProposedTestResult(): void
    {
        $row = static fn (string $result): array => ['result' => $result];
        self::assertNull(Rules::proposedTestResult([]));
        self::assertNull(Rules::proposedTestResult([$row(Rules::NOT_MEASURED)]));
        self::assertSame('effective', Rules::proposedTestResult([$row(Rules::NOT_MEASURED), $row(Rules::PASSED)]));
        self::assertSame('partial', Rules::proposedTestResult([$row(Rules::PASSED), $row(Rules::FAILED)]));
        self::assertSame('ineffective', Rules::proposedTestResult([$row(Rules::FAILED), $row(Rules::PASSED)]));
    }

    /** Issue #2012 : tests en pause, non mesurés ou trop anciens ignorés. */
    public function testPassingShare(): void
    {
        $test = static fn (string $result, string $date, int $active = 1): array => [
            'is_active' => $active, 'last_result' => $result, 'last_check_date' => $date,
        ];
        self::assertNull(Rules::passingShare([], '2026-03-31'));
        self::assertNull(Rules::passingShare([
            $test(Rules::PASSED, '2026-03-30', 0),
            $test(Rules::NOT_MEASURED, '2026-03-30'),
            $test(Rules::PASSED, '2026-02-27'),
            ['is_active' => 1, 'last_result' => null, 'last_check_date' => null],
        ], '2026-03-31'));
        self::assertSame(['passed' => 1, 'total' => 2, 'share' => 0.5], Rules::passingShare([
            $test(Rules::PASSED, '2026-02-28'),
            $test(Rules::FAILED, '2026-03-31'),
        ], '2026-03-31'));
    }

    public function testSummaryCountsAndRate(): void
    {
        $summary = Rules::summarize([
            ['result' => Rules::PASSED], ['result' => Rules::PASSED], ['result' => Rules::PASSED],
            ['result' => Rules::FAILED], ['result' => Rules::NOT_MEASURED], ['result' => 'inconnu'],
        ]);
        self::assertSame(['passed' => 3, 'failed' => 1, 'not_measured' => 1, 'rate' => 75], $summary);
        self::assertNull(Rules::summarize([['result' => Rules::NOT_MEASURED]])['rate']);
    }
}
