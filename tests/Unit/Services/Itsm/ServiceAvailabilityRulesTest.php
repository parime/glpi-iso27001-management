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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Itsm;

use DateTimeImmutable;
use DateTimeZone;
use GlpiPlugin\Grcmanager\Services\Itsm\Intervals;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAvailabilityRules as Rules;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceHours;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Issue #1900 : heures de service, arrêts et disponibilité mensuelle, aux bornes. */
final class ServiceAvailabilityRulesTest extends TestCase
{
    private const HOUR = 3600;

    private static function zone(): DateTimeZone
    {
        return new DateTimeZone('Europe/Paris');
    }

    private static function at(string $date): int
    {
        return (new DateTimeImmutable($date, self::zone()))->getTimestamp();
    }

    /** @return array{start: int, end: int|null, planned: bool} */
    private static function stop(string $start, ?string $end, bool $planned = false): array
    {
        return ['start' => self::at($start), 'end' => $end === null ? null : self::at($end), 'planned' => $planned];
    }

    /**
     * @param list<array{start: int, end: int|null, planned: bool}> $outages
     * @param list<array{day: int, begin: string, end: string}>|null $segments
     * @param list<array{begin: string, end: string, perpetual: bool}> $closures
     * @return array{service: int, planned: int, agreed: int, down: int, rate: int|null}
     */
    private static function month(string $month, array $outages, ?array $segments = null, array $closures = []): array
    {
        [$from, $to] = Rules::bounds($month, self::zone());

        return Rules::compute(
            ServiceHours::windows($segments, $closures, $from, $to, self::zone()),
            $outages,
            $from,
            $to
        );
    }

    /** @return list<array{day: int, begin: string, end: string}> du lundi au vendredi, 8 h à 18 h */
    private static function office(): array
    {
        return array_map(
            static fn (int $day): array => ['day' => $day, 'begin' => '08:00:00', 'end' => '18:00:00'],
            range(1, 5)
        );
    }

    public function testClockChangeMakesMonthsShorterOrLonger(): void
    {
        self::assertSame(743 * self::HOUR, self::month('2026-03', [])['service'], 'Une heure de moins en mars.');
        self::assertSame(745 * self::HOUR, self::month('2026-10', [])['service'], 'Une heure de plus en octobre.');
        self::assertSame(720 * self::HOUR, self::month('2026-04', [])['service']);
    }

    public function testServiceHoursAcrossTheClockChange(): void
    {
        $night = [['day' => 0, 'begin' => '00:00:00', 'end' => '06:00:00']];
        $sunday = static fn (string $day): int => Intervals::seconds(ServiceHours::windows(
            $night,
            [],
            self::at($day . ' 00:00'),
            self::at($day . ' 23:59'),
            self::zone()
        ));
        self::assertSame(5 * self::HOUR, $sunday('2026-03-29'));
        self::assertSame(7 * self::HOUR, $sunday('2026-10-25'));
        self::assertSame(6 * self::HOUR, $sunday('2026-11-01'));
    }

    public function testOutageAcrossTheClockChangeCountsRealTime(): void
    {
        self::assertSame(2 * self::HOUR, self::month('2026-03', [
            self::stop('2026-03-29 01:00', '2026-03-29 04:00'),
        ])['down']);
        self::assertSame(4 * self::HOUR, self::month('2026-10', [
            self::stop('2026-10-25 01:00', '2026-10-25 04:00'),
        ])['down']);
    }

    public function testCalendarSegmentsUntilMidnightAndOverlapping(): void
    {
        $day = static fn (array $segments): int => Intervals::seconds(ServiceHours::windows(
            $segments,
            [],
            self::at('2026-06-01 00:00'),
            self::at('2026-06-02 00:00'),
            self::zone()
        ));
        self::assertSame(24 * self::HOUR, $day([['day' => 1, 'begin' => '00:00:00', 'end' => '24:00:00']]));
        self::assertSame(10 * self::HOUR, $day([
            ['day' => 1, 'begin' => '08:00:00', 'end' => '14:00:00'],
            ['day' => 1, 'begin' => '12:00:00', 'end' => '18:00:00'],
        ]), 'Des plages qui se chevauchent comptent une fois.');
        self::assertSame(0, $day([]), 'Un calendrier sans plage ne donne aucune heure de service.');
    }

    public function testClosures(): void
    {
        $yearly = ['begin' => '2020-05-01', 'end' => '2020-05-01', 'perpetual' => true];
        $once = ['begin' => '2026-05-14', 'end' => '2026-05-15', 'perpetual' => false];
        // Mai 2026 : 21 jours ouvrés, dont le vendredi 1er, le jeudi 14 et le vendredi 15.
        self::assertSame(210 * self::HOUR, self::month('2026-05', [], self::office())['service']);
        self::assertSame(180 * self::HOUR, self::month('2026-05', [], self::office(), [$yearly, $once])['service']);
        self::assertFalse(ServiceHours::isClosed('2027-05-14', [$once]));
        self::assertTrue(ServiceHours::isClosed('2027-05-01', [$yearly]));
    }

    public function testOnlyServiceHoursCount(): void
    {
        // Du vendredi 5 juin 17 h au lundi 8 juin 9 h : une heure le vendredi, une heure le lundi.
        $figures = self::month('2026-06', [self::stop('2026-06-05 17:00', '2026-06-08 09:00')], self::office());
        self::assertSame(220 * self::HOUR, $figures['agreed']);
        self::assertSame(2 * self::HOUR, $figures['down']);
        self::assertSame(intdiv(218 * Rules::FULL, 220), $figures['rate']);
    }

    public function testOutageAcrossTwoMonthsIsSplit(): void
    {
        $outage = self::stop('2026-04-30 22:00', '2026-05-01 03:00');
        self::assertSame(2 * self::HOUR, self::month('2026-04', [$outage])['down']);
        self::assertSame(3 * self::HOUR, self::month('2026-05', [$outage])['down']);
        self::assertSame(0, self::month('2026-06', [$outage])['down']);
    }

    public function testOutageEndingOrStartingExactlyAtTheBoundary(): void
    {
        self::assertSame(0, self::month('2026-05', [self::stop('2026-04-30 22:00', '2026-05-01 00:00')])['down']);
        self::assertSame(0, self::month('2026-04', [self::stop('2026-05-01 00:00', '2026-05-01 01:00')])['down']);
    }

    public function testOngoingOutageRunsUntilTheEndOfThePeriod(): void
    {
        $outage = self::stop('2026-04-30 12:00', null);
        self::assertSame(12 * self::HOUR, self::month('2026-04', [$outage])['down']);
        // Mois en cours : jusqu'à maintenant seulement.
        [$from] = Rules::bounds('2026-05', self::zone());
        $now = self::at('2026-05-02 06:00');
        self::assertSame(30 * self::HOUR, Rules::compute([[$from, $now]], [$outage], $from, $now)['down']);
        self::assertSame(0, Rules::compute([[$from, $now]], [$outage], $from, $now)['rate']);
    }

    public function testOverlappingOutagesCountOnce(): void
    {
        self::assertSame(4 * self::HOUR, self::month('2026-06', [
            self::stop('2026-06-02 08:00', '2026-06-02 11:00'),
            self::stop('2026-06-02 10:00', '2026-06-02 12:00'),
            self::stop('2026-06-02 09:00', '2026-06-02 09:30'),
        ])['down']);
    }

    public function testPlannedOutagesLeaveTheAgreedTimeAndWinOverUnplannedOnes(): void
    {
        $figures = self::month('2026-06', [
            self::stop('2026-06-02 08:00', '2026-06-02 12:00', true),
            self::stop('2026-06-02 10:00', '2026-06-02 11:00', true),
            self::stop('2026-06-02 11:00', '2026-06-02 14:00'),
        ]);
        self::assertSame(4 * self::HOUR, $figures['planned']);
        self::assertSame(716 * self::HOUR, $figures['agreed']);
        self::assertSame(2 * self::HOUR, $figures['down']);
    }

    public function testNoAgreedTimeGivesNoRate(): void
    {
        self::assertNull(self::month('2026-06', [], [])['rate']);
        self::assertNull(self::month('2026-06', [self::stop('2026-06-01 00:00', '2026-07-01 00:00', true)])['rate']);
    }

    public function testRatesAreRoundedDown(): void
    {
        self::assertSame(Rules::FULL, Rules::rate(1000, 0));
        self::assertSame(99999, Rules::rate(2592000, 1), 'Une seconde de panne ne donne jamais 100 %.');
        self::assertSame(0, Rules::rate(10, 10));
    }

    public function testAMonthNobodyConfirmedIsUnknown(): void
    {
        $measure = static fn (?int $rate, ?int $target, bool $stale = false): array
            => ['rate' => $rate, 'target' => $target, 'stale' => $stale];
        self::assertSame(Rules::STATE_UNKNOWN, Rules::state(null, true));
        self::assertSame(Rules::STATE_IN_PROGRESS, Rules::state(null, false));
        self::assertSame(Rules::STATE_RECONFIRM, Rules::state($measure(100000, 99500, true), true));
        self::assertSame(Rules::STATE_NO_SERVICE, Rules::state($measure(null, 99500), true));
        self::assertSame(Rules::STATE_NO_TARGET, Rules::state($measure(99000, null), true));
        self::assertSame(Rules::STATE_ON_TARGET, Rules::state($measure(99500, 99500), true));
        self::assertSame(Rules::STATE_OFF_TARGET, Rules::state($measure(99499, 99500), true));
    }

    /** @return array<string, array{mixed, int|null}> */
    public static function rates(): array
    {
        return [
            'point'    => ['99.95', 99950],
            'virgule'  => [' 99,95 ', 99950],
            'base'     => ['99.950', 99950],
            'tronqué'  => ['99.9999', 99999],
            'entier'   => ['100', 100000],
            'zéro'     => ['0', 0],
            'trop'     => ['100.001', null],
            'négatif'  => ['-1', null],
            'texte'    => ['beaucoup', null],
            'vide'     => ['', null],
            'nul'      => [null, null],
            'tableau'  => [['99'], null],
        ];
    }

    #[DataProvider('rates')]
    public function testParseRate(mixed $raw, ?int $expected): void
    {
        self::assertSame($expected, Rules::parseRate($raw));
        if ($expected !== null) {
            self::assertSame($expected, Rules::parseRate(Rules::toDecimal($expected)));
        }
    }

    public function testTrendsSkipUnconfirmedMonths(): void
    {
        self::assertSame(['up', '', 'down', 'same', ''], Rules::trends([99900, null, 99000, 99500, 99500]));
        self::assertSame([], Rules::trends([]));
    }

    public function testMonths(): void
    {
        self::assertSame('2026-02', Rules::month('2026-02'));
        self::assertNull(Rules::month('2026-13'));
        self::assertNull(Rules::month(['2026-01']));
        $now = self::at('2026-03-31 12:00');
        self::assertSame(['2026-03', '2026-02', '2026-01', '2025-12'], Rules::lastMonths(4, $now, self::zone()));
        self::assertTrue(Rules::isComplete('2026-02', $now, self::zone()));
        self::assertFalse(Rules::isComplete('2026-03', $now, self::zone()));
        self::assertTrue(Rules::isComplete('2026-03', self::at('2026-04-01 00:00'), self::zone()));
    }

    public function testDateTime(): void
    {
        self::assertSame('2026-03-01 08:05:00', Rules::dateTime('2026-03-01T08:05'));
        self::assertSame('2026-03-01 08:05:09', Rules::dateTime('2026-03-01 08:05:09'));
        foreach (['', '2026-02-30T08:00', '2026-03-01T25:00', '1999-01-01T00:00', 'x', null, []] as $bad) {
            self::assertNull(Rules::dateTime($bad));
        }
    }

    public function testOutageRefusals(): void
    {
        $now = 1000000;
        self::assertNull(Rules::outageRefusal(10, 20, false, $now));
        self::assertNull(Rules::outageRefusal($now, null, false, $now), 'Arrêt en cours.');
        self::assertNull(Rules::outageRefusal($now + 10, $now + 20, true, $now), 'Arrêt planifié à venir.');
        self::assertSame(Rules::REFUSED_START, Rules::outageRefusal(null, 20, false, $now));
        self::assertSame(Rules::REFUSED_ORDER, Rules::outageRefusal(20, 20, false, $now));
        self::assertSame(Rules::REFUSED_FUTURE, Rules::outageRefusal($now + 1, null, false, $now));
        self::assertSame(Rules::REFUSED_FUTURE, Rules::outageRefusal(10, $now + 1, false, $now));
        self::assertSame(Rules::REFUSED_PLANNED_END, Rules::outageRefusal(10, null, true, $now));
        self::assertSame(
            Rules::REFUSED_TOO_LONG,
            Rules::outageRefusal(0, Rules::MAX_OUTAGE + 1, false, Rules::MAX_OUTAGE + 2)
        );
    }

    public function testAffectedMonths(): void
    {
        $now = self::at('2026-06-15 12:00');
        $months = static fn (?array $before, ?array $after): array
            => Rules::affectedMonths($before, $after, $now, self::zone());
        $outage = self::stop('2026-04-30 22:00', '2026-05-01 03:00');
        self::assertSame(['2026-04', '2026-05'], $months(null, $outage));
        self::assertSame(['2026-04', '2026-05'], $months($outage, null));
        self::assertSame(['2026-05'], $months($outage, self::stop('2026-04-30 22:00', '2026-05-01 04:00')));
        self::assertSame([], $months($outage, $outage));
        self::assertSame(
            ['2026-06'],
            $months(self::stop('2026-04-30 22:00', null), self::stop('2026-04-30 22:00', '2026-06-10 00:00')),
            'Clore un arrêt en cours ne touche pas les mois qu’il couvrait déjà en entier.'
        );
        self::assertSame(
            ['2026-04'],
            $months(null, self::stop('2026-04-30 22:00', '2026-05-01 00:00')),
            'Une fin à minuit ne touche pas le mois suivant.'
        );
        self::assertSame([], $months(null, null));
    }
}
