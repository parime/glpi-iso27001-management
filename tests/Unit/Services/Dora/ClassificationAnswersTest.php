<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Dora;

use GlpiPlugin\Grcmanager\Services\Dora\ClassificationAnswers as Answers;
use PHPUnit\Framework\TestCase;

/** Issue #1894 : saisie de l'évaluation DORA. */
final class ClassificationAnswersTest extends TestCase
{
    public function testEmptyAndUnknownAnswersAreNotKept(): void
    {
        $result = Answers::normalize(Answers::INCIDENT, [
            'rep_media' => 'unknown', 'clients_affected' => '', 'cost_total' => '  ', 'duration_minutes_h' => '',
            'duration_minutes_m' => '', 'member_states' => [], 'states_complete' => '0', 'scope' => 'single',
        ]);

        $this->assertSame(['answers' => [], 'invalid' => []], $result);
    }

    public function testValuesAreTyped(): void
    {
        $result = Answers::normalize(Answers::INCIDENT, [
            'rep_media' => 'yes', 'clients_affected' => '0', 'cost_total' => '100 000,01',
            'duration_minutes_h' => '24', 'duration_minutes_m' => '1', 'downtime_minutes_m' => '45',
            'member_states' => ['FR', 'DE', 'FR', 'US', ['x']], 'functions' => ['3', '0', 'x', '3'],
            'occurred_at' => '2026-12-28T10:30', 'numbers_estimated' => '1', 'threat_active' => 'yes', 'hack' => '1',
        ], ['FR', 'DE']);

        $this->assertSame([], $result['invalid']);
        $this->assertSame([
            'functions' => [3], 'clients_affected' => 0, 'numbers_estimated' => true, 'rep_media' => 'yes',
            'occurred_at' => '2026-12-28 10:30:00', 'duration_minutes' => 1441, 'downtime_minutes' => 45,
            'member_states' => ['FR', 'DE'], 'cost_total' => 100000.01,
        ], $result['answers']);
    }

    public function testUnreadableValuesAreNamedInsteadOfBecomingUnknown(): void
    {
        $result = Answers::normalize(Answers::INCIDENT, [
            'rep_media' => 'maybe', 'clients_affected' => '-1', 'counterparts_affected' => '12.5',
            'clients_percent' => '100.01', 'transactions_percent' => '450', 'cost_total' => 'beaucoup',
            'duration_minutes_m' => '60', 'occurred_at' => 'pas une date',
        ]);

        $this->assertSame(['transactions_percent' => 450.0], $result['answers']);
        $this->assertSame([
            'clients_affected', 'clients_percent', 'counterparts_affected', 'rep_media', 'occurred_at',
            'duration_minutes', 'cost_total',
        ], $result['invalid']);
    }

    public function testAPartCannotExceedTheWholeExceptForTransactions(): void
    {
        $result = Answers::normalize(Answers::INCIDENT, [
            'clients_affected' => '11', 'clients_total' => '10',
            'transactions_affected' => '11', 'transactions_daily' => '10',
        ]);

        $this->assertSame(['clients_affected'], $result['invalid']);
    }

    public function testDurationFollowsTheOfficialTemplate(): void
    {
        $this->assertSame('00:00:00', Answers::duration(0));
        $this->assertSame('01:00:01', Answers::duration(1441));
        $this->assertSame('02:05:07', Answers::duration(2 * 1440 + 5 * 60 + 7));
    }
}
