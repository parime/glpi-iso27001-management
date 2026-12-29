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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Governance;

use GlpiPlugin\Grcmanager\Services\Governance\IsmsCommunicationRules as Rules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1866 : règles pures du plan de communication (échéances, occurrences à créer, clôture, preuve).
 */
final class IsmsCommunicationRulesTest extends TestCase
{
    /** @return list<string> */
    private static function first(int $number, ?string $first, string $unit, int $count = 1): array
    {
        $dates = [];
        foreach (Rules::schedule($first, $unit, $count) as $date) {
            $dates[] = $date;
            if (count($dates) === $number) {
                break;
            }
        }

        return $dates;
    }

    /** @return array<string, array{list<string>, ?string, string, int}> */
    public static function schedules(): array
    {
        return [
            'sans date'             => [[], null, 'month', 1],
            'date invalide'         => [[], '2026-02-30', 'month', 1],
            'une fois'              => [['2026-03-10'], '2026-03-10', '', 1],
            'unite inconnue'        => [['2026-03-10'], '2026-03-10', 'siecle', 1],
            'jours'                 => [['2026-01-30', '2026-02-09', '2026-02-19'], '2026-01-30', 'day', 10],
            'semaines'              => [['2026-01-05', '2026-01-19', '2026-02-02'], '2026-01-05', 'week', 2],
            'le 31 revient'         => [['2026-01-31', '2026-02-28', '2026-03-31'], '2026-01-31', 'month', 1],
            'trimestre'             => [['2026-01-15', '2026-04-15', '2026-07-15'], '2026-01-15', 'month', 3],
            'annee bissextile'      => [['2028-02-29', '2029-02-28', '2030-02-28'], '2028-02-29', 'year', 1],
            // 31 janvier 2026 : samedi ; 28 fevrier : samedi ; dernier jour ouvre.
            'fin de mois'           => [['2026-01-30', '2026-02-27', '2026-03-31'], '2026-01-10', 'month_end', 1],
            'fin de mois deja passee' => [['2026-02-27', '2026-03-31', '2026-04-30'], '2026-01-31', 'month_end', 1],
            'fin de trimestre'      => [['2026-03-31', '2026-06-30', '2026-09-30'], '2026-01-10', 'quarter_end', 1],
        ];
    }

    /** @param list<string> $expected */
    #[DataProvider('schedules')]
    public function testSchedule(array $expected, ?string $first, string $unit, int $count): void
    {
        $this->assertSame($expected, self::first(3, $first, $unit, $count));
    }

    public function testDatesToCreateAreIdempotentAndLimitedToTheNextOne(): void
    {
        $plan = [
            'date_first' => '2026-01-05', 'period_unit' => 'week', 'period_count' => 1,
            'generate_from' => '2026-02-01',
        ];
        // Rien avant l'activation, tous les retards, une seule échéance à venir malgré 30 jours de délai.
        $dates = Rules::datesToCreate($plan, [], '2026-02-10', 30);
        $this->assertSame(['2026-02-02', '2026-02-09', '2026-02-16'], $dates);

        // Relancé le même jour : rien de plus.
        $existing = array_fill_keys($dates, Rules::STATUS_OPEN);
        $this->assertSame([], Rules::datesToCreate($plan, $existing, '2026-02-10', 30));

        // Celle à venir déjà réalisée : la suivante est préparée ; une annulée ne revient pas.
        $existing['2026-02-16'] = Rules::STATUS_DONE;
        $existing['2026-02-09'] = Rules::STATUS_CANCELLED;
        $this->assertSame(['2026-02-23'], Rules::datesToCreate($plan, $existing, '2026-02-10', 30));

        // Hors du délai de rappel : rien.
        $this->assertSame([], Rules::datesToCreate(
            ['date_first' => '2026-06-01', 'period_unit' => 'year', 'generate_from' => '2026-01-01'],
            [],
            '2026-02-10',
            30
        ));
        // Le jour même est attendu, même avec un délai nul.
        $this->assertSame(['2026-02-10'], Rules::datesToCreate(
            ['date_first' => '2026-02-10', 'period_unit' => 'year', 'generate_from' => '2026-02-10'],
            [],
            '2026-02-10',
            0
        ));
    }

    public function testSingleCommunicationAndLongInterruption(): void
    {
        // Une communication unique passée est attendue, même créée après sa date.
        $once = ['date_first' => '2026-01-05', 'period_unit' => '', 'generate_from' => '2026-02-01'];
        $this->assertSame(['2026-01-05'], Rules::datesToCreate($once, [], '2026-02-10', 30));
        $this->assertSame([], Rules::datesToCreate($once, ['2026-01-05' => 'done'], '2026-02-10', 30));
        $this->assertSame([], Rules::datesToCreate(['period_unit' => ''], [], '2026-02-10', 30));

        $daily = ['date_first' => '2020-01-01', 'period_unit' => 'day', 'generate_from' => '2025-01-01'];
        $this->assertCount(Rules::MAX_PER_RUN, Rules::datesToCreate($daily, [], '2026-02-10', 30));
    }

    public function testNextDate(): void
    {
        $plan = ['date_first' => '2026-01-15', 'period_unit' => 'month', 'period_count' => 1];
        $this->assertSame('2026-02-15', Rules::nextDate($plan, [], '2026-02-10'));
        $this->assertSame('2026-03-15', Rules::nextDate($plan, ['2026-02-15' => 'done'], '2026-02-10'));
        $this->assertNull(Rules::nextDate(['date_first' => '2026-01-15', 'period_unit' => ''], [], '2026-02-10'));
        $this->assertNull(Rules::nextDate([], [], '2026-02-10'));
    }

    public function testActivationNeedsASenderAndAFirstDateWhenRecurring(): void
    {
        $this->assertSame(
            [Rules::ERROR_SENDER, Rules::ERROR_FIRST_DATE],
            Rules::missing(['period_unit' => 'month'])
        );
        $this->assertSame([], Rules::missing(['users_id' => 4, 'period_unit' => '']));
        $complete = ['users_id' => 4, 'period_unit' => 'month', 'date_first' => '2026-01-01'];
        $this->assertSame([], Rules::missing($complete));
    }

    public function testADateIsRequiredToProveACommunication(): void
    {
        $today = '2026-02-10';
        $this->assertSame(Rules::ERROR_DATE, Rules::doneError('', $today, true, true));
        $this->assertSame(Rules::ERROR_DATE, Rules::doneError(null, $today, true, true));
        $this->assertSame(Rules::ERROR_DATE, Rules::doneError(['x'], $today, true, true));
        $this->assertSame(Rules::ERROR_DATE, Rules::doneError('2026-02-31', $today, true, true));
        $this->assertSame(Rules::ERROR_FUTURE, Rules::doneError('2026-02-11', $today, true, true));
        $this->assertSame(Rules::ERROR_ATTACHMENT, Rules::doneError('2026-02-10', $today, false, true));
        $this->assertSame('', Rules::doneError('2026-02-10', $today, false, false));
        $this->assertSame('', Rules::doneError('2026-02-01', $today, true, true));
    }

    public function testStatesAndSummary(): void
    {
        $today = '2026-02-10';
        $row = static fn (string $due, string $status, ?string $done = null, int $documents = 1): array => [
            'date_due' => $due, 'status' => $status, 'date_done' => $done, 'documents' => $documents,
        ];
        $this->assertSame(Rules::STATE_TODO, Rules::state($row('2026-02-10', 'open'), $today));
        $this->assertSame(Rules::STATE_LATE, Rules::state($row('2026-02-09', 'open'), $today));
        $this->assertSame(Rules::STATE_DONE_ON_TIME, Rules::state($row('2026-02-09', 'done', '2026-02-09'), $today));
        $this->assertSame(Rules::STATE_DONE_LATE, Rules::state($row('2026-02-09', 'done', '2026-02-10'), $today));
        // Réalisée sans date : jamais « à temps ».
        $this->assertSame(Rules::STATE_DONE_LATE, Rules::state($row('2026-02-09', 'done'), $today));

        $summary = Rules::summarize([
            $row('2026-01-10', 'done', '2026-01-09'),
            $row('2026-01-11', 'done', '2026-01-20', 0),
            $row('2026-01-12', 'open'),
            $row('2024-01-12', 'open'),
            $row('2026-03-01', 'open'),
            $row('2026-01-13', 'cancelled'),
            $row('2024-01-10', 'done', '2024-01-10'),
            $row('2026-01-14', 'done'),
        ], Rules::evidenceStart($today), $today);
        $this->assertSame([
            'expected' => 5, 'done' => 2, 'on_time' => 1, 'late_done' => 1, 'overdue' => 2, 'upcoming' => 1,
            'without_document' => 1, 'on_time_rate' => 20,
        ], $summary);
        $this->assertNull(Rules::summarize([], '2025-01-01', $today)['on_time_rate']);
    }

    public function testNormalisation(): void
    {
        $this->assertSame('internal', Rules::direction('x'));
        $this->assertSame('external', Rules::direction('external'));
        $this->assertSame('other', Rules::channel(null));
        $this->assertSame('open', Rules::status(3));
        foreach ([Rules::STATE_TODO, Rules::STATE_LATE, Rules::STATE_CANCELLED] as $state) {
            $this->assertNotSame('', Rules::stateStyle($state)['icon']);
        }
    }
}
