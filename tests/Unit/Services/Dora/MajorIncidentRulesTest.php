<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Dora;

use GlpiPlugin\Grcmanager\Services\Dora\MajorIncidentRules as Rules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1894 : règlement délégué (UE) 2024/1772, articles 6 et 8 à 10. Chaque seuil est testé juste en
 * dessous, à la valeur exacte et juste au-dessus.
 */
final class MajorIncidentRulesTest extends TestCase
{
    private const YES = Rules::YES;
    private const NO = Rules::NO;
    private const UNKNOWN = Rules::UNKNOWN;

    /** Toutes les réponses connues, aucun seuil atteint, service critique touché. */
    private const CALM = [
        'critical_functions' => 'yes', 'critical_services' => 'no', 'critical_access' => 'no',
        'clients_affected' => 0, 'counterparts_affected' => 0, 'transactions_affected' => 0,
        'transactions_value' => 0.0, 'relevant_clients' => 'no',
        'rep_media' => 'no', 'rep_complaints' => 'no', 'rep_regulatory' => 'no', 'rep_loss' => 'no',
        'duration_minutes' => 30, 'downtime_minutes' => 0, 'states_complete' => true,
        'data_availability' => 'no', 'data_authenticity' => 'no', 'data_integrity' => 'no',
        'data_confidentiality' => 'no', 'data_harm' => 'no', 'data_access' => 'no', 'cost_total' => 0.0,
    ];

    /**
     * @return iterable<string, array{array<string, mixed>, string, string, string}>
     */
    public static function thresholds(): iterable
    {
        $clients = static fn (int $part, int $all): array => ['clients_affected' => $part, 'clients_total' => $all];
        $peers = static fn (int $part, int $all): array => [
            'counterparts_affected' => $part, 'counterparts_total' => $all,
        ];
        $number = static fn (int $part, int $day): array => [
            'transactions_affected' => $part, 'transactions_daily' => $day,
        ];
        $value = static fn (float $part, float $day): array => [
            'transactions_value' => $part, 'transactions_daily_value' => $day,
        ];
        $states = static fn (string ...$codes): array => ['member_states' => $codes];

        // Article 9.1 a) : plus de 10 % des clients du service.
        yield '9.1 a) 9,99 %' => [$clients(999, 10000), 'clients', 'clients_percent', self::NO];
        yield '9.1 a) 10 %' => [$clients(1000, 10000), 'clients', 'clients_percent', self::NO];
        yield '9.1 a) 10,01 %' => [$clients(1001, 10000), 'clients', 'clients_percent', self::YES];
        yield '9.1 a) 10 % de 7 n\'est pas entier' => [$clients(1, 7), 'clients', 'clients_percent', self::YES];
        yield '9.1 a) part saisie 10 %' => [['clients_percent' => 10.0], 'clients', 'clients_percent', self::NO];
        yield '9.1 a) part saisie 10,01 %' => [['clients_percent' => 10.01], 'clients', 'clients_percent', self::YES];
        yield '9.1 a) total inconnu' => [['clients_affected' => 5], 'clients', 'clients_percent', self::UNKNOWN];
        yield '9.1 a) total nul' => [$clients(5, 0), 'clients', 'clients_percent', self::UNKNOWN];
        yield '9.1 a) aucun client' => [['clients_affected' => 0], 'clients', 'clients_percent', self::NO];
        // Article 9.1 b) : plus de 100 000 clients.
        yield '9.1 b) 99 999' => [['clients_affected' => 99999], 'clients', 'clients_number', self::NO];
        yield '9.1 b) 100 000' => [['clients_affected' => 100000], 'clients', 'clients_number', self::NO];
        yield '9.1 b) 100 001' => [['clients_affected' => 100001], 'clients', 'clients_number', self::YES];
        yield '9.1 b) inconnu' => [[], 'clients', 'clients_number', self::UNKNOWN];
        // Article 9.1 c) : plus de 30 % des contreparties.
        yield '9.1 c) 29 %' => [$peers(29, 100), 'clients', 'counterparts_percent', self::NO];
        yield '9.1 c) 30 %' => [$peers(30, 100), 'clients', 'counterparts_percent', self::NO];
        yield '9.1 c) 31 %' => [$peers(31, 100), 'clients', 'counterparts_percent', self::YES];
        // Article 9.1 d) et e) : plus de 10 % d'une journée moyenne, en nombre ou en valeur.
        yield '9.1 d) 10 %' => [$number(100, 1000), 'clients', 'transactions_percent', self::NO];
        yield '9.1 d) 10,1 %' => [$number(101, 1000), 'clients', 'transactions_percent', self::YES];
        yield '9.1 d) plusieurs jours' => [$number(5000, 1000), 'clients', 'transactions_percent', self::YES];
        yield '9.1 e) 10 %' => [$value(33.33, 333.30), 'clients', 'transactions_value_percent', self::NO];
        yield '9.1 e) un centime de plus' => [
            $value(33.34, 333.30), 'clients', 'transactions_value_percent', self::YES,
        ];
        // Article 9.3 a) : plus de 24 heures.
        yield '9.3 a) 23 h 59' => [['duration_minutes' => 1439], 'duration', 'duration', self::NO];
        yield '9.3 a) 24 h' => [['duration_minutes' => 1440], 'duration', 'duration', self::NO];
        yield '9.3 a) 24 h 01' => [['duration_minutes' => 1441], 'duration', 'duration', self::YES];
        yield '9.3 a) 3 h, en cours' => [
            ['duration_minutes' => 180, 'duration_ongoing' => true], 'duration', 'duration', self::UNKNOWN,
        ];
        yield '9.3 a) 25 h, en cours' => [
            ['duration_minutes' => 1500, 'duration_ongoing' => true], 'duration', 'duration', self::YES,
        ];
        // Article 9.3 b) : plus de 2 heures, pour un service qui soutient une fonction critique.
        $down = static fn (int $minutes, ?string $critical): array => [
            'downtime_minutes' => $minutes, 'critical_functions' => $critical,
        ];
        yield '9.3 b) 1 h 59' => [$down(119, 'yes'), 'duration', 'downtime', self::NO];
        yield '9.3 b) 2 h' => [$down(120, 'yes'), 'duration', 'downtime', self::NO];
        yield '9.3 b) 2 h 01' => [$down(121, 'yes'), 'duration', 'downtime', self::YES];
        yield '9.3 b) fonction non critique' => [$down(500, 'no'), 'duration', 'downtime', self::NO];
        yield '9.3 b) fonction inconnue' => [$down(500, null), 'duration', 'downtime', self::UNKNOWN];
        // Article 9.4 : deux États membres ou plus.
        yield '9.4 un État, liste ouverte' => [$states('FR'), 'geography', 'member_states', self::UNKNOWN];
        yield '9.4 un État, liste complète' => [
            $states('FR') + ['states_complete' => true], 'geography', 'member_states', self::NO,
        ];
        yield '9.4 deux États' => [$states('FR', 'DE'), 'geography', 'member_states', self::YES];
        // Article 9.6 : plus de 100 000 EUR.
        yield '9.6 99 999,99' => [['cost_total' => 99999.99], 'economic', 'cost_total', self::NO];
        yield '9.6 100 000' => [['cost_total' => 100000], 'economic', 'cost_total', self::NO];
        yield '9.6 100 000,01' => [['cost_total' => 100000.01], 'economic', 'cost_total', self::YES];
    }

    /** @param array<string, mixed> $answers */
    #[DataProvider('thresholds')]
    public function testEachThresholdIsStrict(array $answers, string $criterion, string $condition, string $state): void
    {
        $result = Rules::evaluate($answers);

        $this->assertSame($state, $result['criteria'][$criterion]['conditions'][$condition]['state']);
    }

    public function testNothingAnsweredIsUnknownEverywhere(): void
    {
        $result = Rules::evaluate([]);

        $this->assertSame(Rules::UNKNOWN, $result['verdict']);
        $this->assertSame(Rules::REASON_MISSING, $result['reason']);
        foreach ($result['criteria'] as $key => $criterion) {
            $this->assertSame(Rules::UNKNOWN, $criterion['state'], $key);
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function verdicts(): iterable
    {
        yield 'aucun seuil' => [[], Rules::NOT_MAJOR, Rules::REASON_NOT_ENOUGH];
        yield 'un seul seuil' => [['rep_media' => 'yes'], Rules::NOT_MAJOR, Rules::REASON_NOT_ENOUGH];
        yield 'deux conditions du même critère' => [
            ['rep_media' => 'yes', 'rep_loss' => 'yes'], Rules::NOT_MAJOR, Rules::REASON_NOT_ENOUGH,
        ];
        yield 'deux seuils' => [
            ['rep_media' => 'yes', 'cost_total' => 100001], Rules::MAJOR, Rules::REASON_TWO_THRESHOLDS,
        ];
        yield 'deux seuils sans service critique' => [
            ['critical_functions' => 'no', 'rep_media' => 'yes', 'cost_total' => 100001],
            Rules::NOT_MAJOR, Rules::REASON_NO_CRITICAL_SERVICE,
        ];
        yield 'deux seuils, service critique inconnu' => [
            ['critical_functions' => null, 'rep_media' => 'yes', 'cost_total' => 100001],
            Rules::UNKNOWN, Rules::REASON_MISSING,
        ];
        yield 'accès malveillant seul (8.1 a)' => [
            ['critical_access' => 'yes', 'data_access' => 'yes'], Rules::MAJOR, Rules::REASON_ACCESS,
        ];
        yield 'accès malveillant sans service critique' => [
            ['critical_functions' => 'no', 'data_access' => 'yes'],
            Rules::NOT_MAJOR, Rules::REASON_NO_CRITICAL_SERVICE,
        ];
        yield 'données touchées et préjudice : un seul seuil' => [
            ['data_integrity' => 'yes', 'data_harm' => 'yes'], Rules::NOT_MAJOR, Rules::REASON_NOT_ENOUGH,
        ];
        yield 'données touchées, préjudice et média' => [
            ['data_integrity' => 'yes', 'data_harm' => 'yes', 'rep_media' => 'yes'],
            Rules::MAJOR, Rules::REASON_TWO_THRESHOLDS,
        ];
        yield 'données touchées sans préjudice' => [
            ['data_integrity' => 'yes', 'rep_media' => 'yes'], Rules::NOT_MAJOR, Rules::REASON_NOT_ENOUGH,
        ];
        yield 'un seuil atteint, un inconnu' => [
            ['rep_media' => 'yes', 'cost_total' => null], Rules::UNKNOWN, Rules::REASON_MISSING,
        ];
        yield 'aucun seuil, un seul inconnu : ne change rien' => [
            ['cost_total' => null], Rules::NOT_MAJOR, Rules::REASON_NOT_ENOUGH,
        ];
        yield 'aucun seuil, deux inconnus' => [
            ['cost_total' => null, 'rep_media' => null], Rules::UNKNOWN, Rules::REASON_MISSING,
        ];
        yield 'accès malveillant inconnu' => [['data_access' => null], Rules::UNKNOWN, Rules::REASON_MISSING];
    }

    /** @param array<string, mixed> $changes */
    #[DataProvider('verdicts')]
    public function testCombination(array $changes, string $verdict, string $reason): void
    {
        $result = Rules::evaluate($changes + self::CALM);

        $this->assertSame([$verdict, $reason], [$result['verdict'], $result['reason']]);
    }

    /**
     * Article 8.2.
     *
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function recurring(): iterable
    {
        $all = ['recurring_count' => 2, 'recurring_cause' => 'yes', 'recurring_exempt' => 'no'];
        yield 'toutes les conditions' => [$all, Rules::MAJOR, Rules::REASON_TWO_THRESHOLDS];
        yield 'une seule fois' => [
            ['recurring_count' => 1] + $all, Rules::UNKNOWN, Rules::REASON_ASSESS_ALONE,
        ];
        yield 'cause différente' => [
            ['recurring_cause' => 'no'] + $all, Rules::UNKNOWN, Rules::REASON_ASSESS_ALONE,
        ];
        yield 'entité dispensée' => [
            ['recurring_exempt' => 'yes'] + $all, Rules::UNKNOWN, Rules::REASON_ASSESS_ALONE,
        ];
        yield 'cause inconnue' => [
            ['recurring_cause' => null] + $all, Rules::UNKNOWN, Rules::REASON_RECURRENCE_MISSING,
        ];
        yield 'seuils non atteints ensemble' => [
            ['rep_media' => 'no'] + $all, Rules::NOT_MAJOR, Rules::REASON_NOT_ENOUGH,
        ];
    }

    /** @param array<string, mixed> $changes */
    #[DataProvider('recurring')]
    public function testRecurringIncidentsAreAssessedTogether(array $changes, string $verdict, string $reason): void
    {
        $result = Rules::evaluate($changes + [
            'scope' => Rules::SCOPE_RECURRING, 'rep_media' => 'yes', 'cost_total' => 100001,
        ] + self::CALM);

        $this->assertSame([$verdict, $reason], [$result['verdict'], $result['reason']]);
    }

    public function testInternalThresholdsCanOnlyBeStricter(): void
    {
        $limits = Rules::limits(['cost_eur' => 50000, 'duration_hours' => 48, 'clients_percent' => -1, 'x' => 1]);
        $this->assertSame(['cost_eur' => 50000] + Rules::THRESHOLDS, ['cost_eur' => $limits['cost_eur']] + $limits);
        $this->assertSame(24, $limits['duration_hours']);

        $answers = ['cost_total' => 60000, 'rep_media' => 'yes'] + self::CALM;
        $this->assertSame(Rules::NOT_MAJOR, Rules::evaluate($answers)['verdict']);
        $this->assertSame(Rules::MAJOR, Rules::evaluate($answers, ['cost_eur' => 50000])['verdict']);
    }

    /**
     * Article 10.
     *
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function threats(): iterable
    {
        $all = ['threat_functions' => 'yes', 'threat_probability' => 'yes', 'threat_geography' => 'yes'];
        yield 'rien de connu' => [[], Rules::UNKNOWN];
        yield 'trois conditions' => [$all, Rules::SIGNIFICANT];
        yield 'probabilité faible' => [['threat_probability' => 'no'] + $all, Rules::NOT_SIGNIFICANT];
        yield 'probabilité inconnue' => [array_diff_key($all, ['threat_probability' => 1]), Rules::UNKNOWN];
        yield 'aucun effet possible' => [
            ['threat_geography' => 'no', 'threat_clients' => 'no', 'threat_critical' => 'no'] + $all,
            Rules::NOT_SIGNIFICANT,
        ];
        yield 'effets en partie inconnus' => [['threat_geography' => 'no'] + $all, Rules::UNKNOWN];
    }

    /** @param array<string, string> $answers */
    #[DataProvider('threats')]
    public function testSignificantCyberThreat(array $answers, string $verdict): void
    {
        $this->assertSame($verdict, Rules::evaluateThreat($answers)['verdict']);
    }
}
