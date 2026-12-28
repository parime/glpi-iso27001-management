<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Privacy;

use GlpiPlugin\Grcmanager\Services\Privacy\DataDisclosureRules as Rules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1899 : règles d'une communication de données à un tiers ou à une autorité (ISO/IEC 27701).
 */
final class DataDisclosureRulesTest extends TestCase
{
    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private static function disclosure(array $fields = []): array
    {
        return $fields + [
            'recipient_name'         => 'Autorité fictive',
            'legal_ground'           => 'binding_request',
            'data_categories'        => '["identity"]',
            'date_requested'         => '2026-02-02',
            'date_disclosed'         => '2026-02-10',
            'decision'               => 'approved',
            'users_id_validator'     => 2,
            'decision_date'          => '2026-02-05',
            'subjects_decision'      => 'informed',
            'date_subjects_informed' => '2026-02-11',
            'customer_decision'      => 'not_applicable',
        ];
    }

    public function testCompleteDisclosureHasNoProblemAndNoCheck(): void
    {
        self::assertSame([], Rules::problems(self::disclosure()));
        self::assertSame([], Rules::checks(self::disclosure(), true));
        self::assertSame(Rules::STATE_DISCLOSED, Rules::state(self::disclosure()));
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>}> */
    public static function problemCases(): iterable
    {
        yield 'sans destinataire' => [['recipient_name' => ' '], [Rules::PROBLEM_NO_RECIPIENT]];
        yield 'decision sans auteur ni date' => [
            ['users_id_validator' => 0, 'decision_date' => null],
            [Rules::PROBLEM_NO_VALIDATOR, Rules::PROBLEM_NO_DECISION_DATE],
        ];
        yield 'acceptation partielle sans motif' => [
            ['decision' => 'partial'], [Rules::PROBLEM_NO_DECISION_REASON],
        ];
        yield 'refus sans motif' => [
            ['decision' => 'refused', 'date_disclosed' => null], [Rules::PROBLEM_NO_DECISION_REASON],
        ];
        yield 'refus et donnees communiquees' => [
            ['decision' => 'refused', 'decision_reason' => 'Motif fictif'], [Rules::PROBLEM_REFUSED_BUT_DISCLOSED],
        ];
        yield 'communication avant la demande' => [
            ['date_disclosed' => '2026-02-01'], [Rules::PROBLEM_DISCLOSED_BEFORE_REQUEST],
        ];
        yield 'personnes informees sans date' => [
            ['date_subjects_informed' => ''], [Rules::PROBLEM_NO_SUBJECTS_DATE],
        ];
        yield 'personnes non informees sans motif' => [
            ['subjects_decision' => 'not_informed'], [Rules::PROBLEM_NO_SUBJECTS_REASON],
        ];
        yield 'client informe sans date' => [
            ['customer_decision' => 'informed'], [Rules::PROBLEM_NO_CUSTOMER_DATE],
        ];
        yield 'client non informe sans motif' => [
            ['customer_decision' => 'not_informed'], [Rules::PROBLEM_NO_CUSTOMER_REASON],
        ];
        yield 'decision en attente, rien exige' => [
            ['decision' => 'pending', 'users_id_validator' => 0, 'decision_date' => null], [],
        ];
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<string>         $expected
     */
    #[DataProvider('problemCases')]
    public function testProblems(array $fields, array $expected): void
    {
        self::assertSame($expected, Rules::problems(self::disclosure($fields)));
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>}> */
    public static function checkCases(): iterable
    {
        yield 'sans fondement ni donnees' => [
            ['legal_ground' => 'inconnu', 'data_categories' => ''], [Rules::CHECK_NO_GROUND, Rules::CHECK_NO_DATA],
        ];
        yield 'communiquees sans decision' => [['decision' => 'pending'], [Rules::CHECK_WITHOUT_DECISION]];
        yield 'communiquees avant la decision' => [
            ['decision_date' => '2026-02-15'], [Rules::CHECK_BEFORE_DECISION],
        ];
        yield 'informations a decider' => [
            ['subjects_decision' => 'pending', 'customer_decision' => 'pending'],
            [Rules::CHECK_SUBJECTS_PENDING, Rules::CHECK_CUSTOMER_PENDING],
        ];
        yield 'refus : aucune information attendue' => [
            [
                'decision' => 'refused', 'date_disclosed' => null, 'subjects_decision' => 'pending',
                'customer_decision' => 'pending',
            ],
            [],
        ];
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<string>         $expected
     */
    #[DataProvider('checkCases')]
    public function testChecks(array $fields, array $expected): void
    {
        self::assertSame($expected, Rules::checks(self::disclosure($fields), true));
    }

    public function testMissingActivityIsReported(): void
    {
        self::assertSame([Rules::CHECK_NO_ACTIVITY], Rules::checks(self::disclosure(), false));
    }

    public function testStates(): void
    {
        self::assertSame(Rules::STATE_PENDING, Rules::state([]));
        self::assertSame(Rules::STATE_TO_DISCLOSE, Rules::state(self::disclosure(['date_disclosed' => null])));
        self::assertSame(Rules::STATE_REFUSED, Rules::state(['decision' => 'refused']));
    }

    public function testRetentionCountsFromTheDisclosureOrTheRefusal(): void
    {
        self::assertFalse(Rules::isExpired(self::disclosure(), 0, '2060-01-01'), 'Aucune durée réglée.');
        self::assertFalse(Rules::isExpired(self::disclosure(), 5, '2031-02-10'));
        self::assertTrue(Rules::isExpired(self::disclosure(), 5, '2031-02-11'));
        $refused = self::disclosure(['decision' => 'refused', 'date_disclosed' => null]);
        self::assertTrue(Rules::isExpired($refused, 5, '2031-02-06'));
        $pending = self::disclosure(['decision' => 'pending', 'date_disclosed' => null]);
        self::assertFalse(Rules::isExpired($pending, 5, '2060-01-01'), 'Une fiche en cours n\'est pas signalée.');
        self::assertSame(0, Rules::normalizeRetention('abc'));
        self::assertSame(0, Rules::normalizeRetention(-3));
        self::assertSame(Rules::MAX_RETENTION_YEARS, Rules::normalizeRetention('900'));
    }

    public function testUnknownValuesFallBackToTheDefaults(): void
    {
        self::assertSame(Rules::RECIPIENT_OTHER, Rules::normalizeRecipientType('x'));
        self::assertSame('', Rules::normalizeGround(['contract']));
        self::assertSame('pending', Rules::normalizeDecision(null));
        self::assertSame('pending', Rules::normalizeSubjectsDecision('not_applicable'));
        self::assertSame('not_applicable', Rules::normalizeCustomerDecision(''));
    }

    public function testSummary(): void
    {
        $rows = [
            self::disclosure(),
            self::disclosure(['subjects_decision' => 'pending', 'customer_decision' => 'pending']),
            self::disclosure(['decision' => 'pending', 'date_disclosed' => null]),
        ];
        self::assertSame(['total' => 3, 'disclosed' => 2, 'pending' => 1, 'to_inform' => 1], Rules::summary($rows));
        self::assertSame(['total' => 0, 'disclosed' => 0, 'pending' => 0, 'to_inform' => 0], Rules::summary([]));
    }
}
