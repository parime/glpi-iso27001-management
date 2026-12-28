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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Privacy;

use GlpiPlugin\Grcmanager\Services\Privacy\RetentionPeriod as Period;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1907 : durées de conservation et calcul des échéances, aux bornes du calendrier.
 */
final class RetentionPeriodTest extends TestCase
{
    /** @return iterable<string, array{string, int, string, string|null}> */
    public static function dueDates(): iterable
    {
        yield 'un jour, fin d\'année' => ['2025-12-31', 1, 'day', '2026-01-01'];
        yield 'plus de 365 jours' => ['2024-01-01', 366, 'day', '2025-01-01'];
        yield '31 janvier + 1 mois, année ordinaire' => ['2025-01-31', 1, 'month', '2025-02-28'];
        yield '31 janvier + 1 mois, année bissextile' => ['2024-01-31', 1, 'month', '2024-02-29'];
        yield '31 mars + 1 mois' => ['2025-03-31', 1, 'month', '2025-04-30'];
        yield '30 novembre + 3 mois' => ['2025-11-30', 3, 'month', '2026-02-28'];
        yield '15 décembre + 1 mois' => ['2025-12-15', 1, 'month', '2026-01-15'];
        yield '18 mois' => ['2025-07-31', 18, 'month', '2027-01-31'];
        yield '29 février + 1 an' => ['2024-02-29', 1, 'year', '2025-02-28'];
        yield '29 février + 4 ans' => ['2024-02-29', 4, 'year', '2028-02-29'];
        yield '29 février + 76 ans, 2100 non bissextile' => ['2024-02-29', 76, 'year', '2100-02-28'];
        yield '28 février + 1 an vers une année bissextile' => ['2023-02-28', 1, 'year', '2024-02-28'];
        yield '50 ans' => ['1999-12-31', 50, 'year', '2049-12-31'];
        yield 'sans plafond : hors du calendrier, en années' => ['2025-01-01', 2147483647, 'year', null];
        yield 'sans plafond : hors du calendrier, en jours' => ['2025-01-01', 2147483647, 'day', null];
        yield 'sans plafond : hors du calendrier, en jours, sous la limite' => ['2025-01-01', 3652059, 'day', null];
    }

    #[DataProvider('dueDates')]
    public function testDueDate(string $start, int $value, string $unit, ?string $expected): void
    {
        self::assertSame($expected, Period::dueDate($start, $value, $unit));
    }

    /** @return iterable<string, array{string, int, string, string|null}> */
    public static function latestStarts(): iterable
    {
        yield 'jours' => ['2024-03-01', 1, 'day', '2024-02-29'];
        yield 'mois, fin de février : tout le 28 au 31 janvier' => ['2025-02-28', 1, 'month', '2025-01-31'];
        yield 'mois, 28 février bissextile : pas encore le 29 janvier' => ['2024-02-28', 1, 'month', '2024-01-28'];
        yield 'mois, 29 février' => ['2024-02-29', 1, 'month', '2024-01-31'];
        yield 'mois, 31 mars' => ['2025-03-31', 1, 'month', '2025-02-28'];
        yield 'an, 28 février : le 29 février compris' => ['2025-02-28', 1, 'year', '2024-02-29'];
        yield 'an, 27 février' => ['2025-02-27', 1, 'year', '2024-02-27'];
        yield 'an, 29 février' => ['2024-02-29', 1, 'year', '2023-02-28'];
        yield 'avant le calendrier, en années' => ['2025-01-01', 2000, 'year', null];
        yield 'avant le calendrier, en jours' => ['2025-01-01', 2147483647, 'day', null];
    }

    #[DataProvider('latestStarts')]
    public function testLatestDueStart(string $today, int $value, string $unit, ?string $expected): void
    {
        self::assertSame($expected, Period::latestDueStart($today, $value, $unit));
    }

    /**
     * Les deux calculs disent la même chose : pour chaque jour de 2023 et 2024, une donnée est à échéance
     * si et seulement si son point de départ ne dépasse pas la borne utilisée par la requête.
     */
    public function testTheBoundMatchesTheDueDateForEveryDay(): void
    {
        foreach ([[1, 'month'], [6, 'month'], [1, 'year'], [400, 'day']] as [$value, $unit]) {
            foreach (['2024-02-28', '2024-02-29', '2025-02-28', '2024-12-31', '2024-04-30'] as $today) {
                $latest = Period::latestDueStart($today, $value, $unit);
                $day = new \DateTimeImmutable('2023-01-01');
                for ($i = 0; $i < 731; $i++) {
                    $start = $day->modify("+$i days")->format('Y-m-d');
                    self::assertSame(
                        Period::dueDate($start, $value, $unit) <= $today,
                        $start <= $latest,
                        "$start, $value $unit, $today"
                    );
                }
            }
        }
    }

    public function testValuesAreWholePositiveNumbersWithoutUpperLimit(): void
    {
        self::assertNull(Period::normalizeValue(''));
        self::assertNull(Period::normalizeValue('  '));
        self::assertNull(Period::normalizeValue(null));
        self::assertSame(1, Period::normalizeValue('1'));
        self::assertSame(1826, Period::normalizeValue(' 1826 '));
        self::assertSame(2147483647, Period::normalizeValue('2147483647'));
        foreach (['0', '-1', '1.5', '1e3', 'cinq', '2147483648', '99999999999999999999'] as $value) {
            self::assertFalse(Period::normalizeValue($value), $value);
        }
        self::assertNull(Period::normalizeValue(['1']));
    }

    public function testReferenceLinksAreWebAddresses(): void
    {
        foreach (['', 'https://www.cnil.fr/fr', 'http://example.org/a?b=c'] as $url) {
            self::assertTrue(Period::isValidUrl($url), $url);
        }
        foreach (['javascript:alert(1)', 'data:text/html,x', '//example.org', 'www.cnil.fr', 'https://'] as $url) {
            self::assertFalse(Period::isValidUrl($url), $url);
        }
    }

    public function testUnknownChoicesFallBackToTheDefault(): void
    {
        self::assertSame('month', Period::oneOf('month', Period::UNITS, 'year'));
        self::assertSame('year', Period::oneOf('week', Period::UNITS, 'year'));
        self::assertSame('review', Period::oneOf(['delete'], Period::ACTIONS, 'review'));
    }
}
