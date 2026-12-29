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

use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAssuranceConfig;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceCapacityRules as Rules;
use PHPUnit\Framework\TestCase;

/** Issue #1900 : utilisation, seuil, prévision de saturation et revue du plan de capacité. */
final class ServiceCapacityRulesTest extends TestCase
{
    private const TODAY = '2026-06-30';

    /**
     * @param array<string, float|int> $points date => quantité
     * @return array{status: string, date: string|null}
     */
    private static function forecast(array $points, float $capacity = 100): array
    {
        $list = [];
        foreach ($points as $date => $used) {
            $list[] = ['date' => $date, 'used' => (float) $used];
        }

        return Rules::forecast($list, $capacity, self::TODAY);
    }

    public function testAmount(): void
    {
        self::assertSame(12.5, Rules::amount('12,5'));
        self::assertSame(1500.0, Rules::amount('1 500'));
        self::assertSame(0.0, Rules::amount('0'));
        foreach (['', '-1', 'x', '1e9', null, [], '1234567890'] as $bad) {
            self::assertNull(Rules::amount($bad));
        }
    }

    public function testUsageIsRoundedDown(): void
    {
        self::assertSame(99.9, Rules::usage(99.99, 100));
        self::assertSame(100.0, Rules::usage(100, 100));
        self::assertSame(120.0, Rules::usage(12, 10));
        self::assertNull(Rules::usage(1, 0));
    }

    public function testState(): void
    {
        $state = static fn (?float $used, ?string $date): string
            => Rules::state($used, 100, 80, $date, self::TODAY, 3);
        self::assertSame(Rules::STATE_UNKNOWN, $state(null, null));
        self::assertSame(Rules::STATE_OK, $state(79.9, self::TODAY));
        self::assertSame(Rules::STATE_THRESHOLD, $state(80, self::TODAY));
        self::assertSame(Rules::STATE_FULL, $state(100, self::TODAY));
        self::assertSame(Rules::STATE_OK, $state(10, '2026-03-30'), 'Trois mois tout juste.');
        self::assertSame(Rules::STATE_OUTDATED, $state(100, '2026-03-29'));
        self::assertFalse(Rules::isAlert(Rules::STATE_OUTDATED));
    }

    public function testForecastExtendsTheTrend(): void
    {
        // Une unité par jour : 60 le 30 juin, 100 quarante jours plus tard.
        self::assertSame(
            ['status' => Rules::FORECAST_DATE, 'date' => '2026-08-09'],
            self::forecast(['2026-05-31' => 30, '2026-06-15' => 45, '2026-06-30' => 60])
        );
        // L'ordre des mesures est sans effet.
        self::assertSame(
            '2026-08-09',
            self::forecast(['2026-06-30' => 60, '2026-05-31' => 30, '2026-06-15' => 45])['date']
        );
    }

    public function testForecastNeedsEnoughMeasures(): void
    {
        $status = static fn (array $points): string => self::forecast($points)['status'];
        self::assertSame(Rules::FORECAST_NOT_ENOUGH, $status([]));
        self::assertSame(Rules::FORECAST_NOT_ENOUGH, $status(['2026-05-01' => 1, '2026-06-30' => 50]));
        self::assertSame(
            Rules::FORECAST_NOT_ENOUGH,
            $status(['2026-06-01' => 1, '2026-06-15' => 20, '2026-06-30' => 50]),
            'Vingt-neuf jours ne suffisent pas.'
        );
        self::assertSame(
            Rules::FORECAST_NOT_ENOUGH,
            $status(['2024-01-01' => 1, '2024-06-01' => 20, '2026-06-30' => 50]),
            'Les mesures de plus de douze mois ne comptent pas.'
        );
    }

    public function testForecastWithoutDate(): void
    {
        $status = static fn (int $a, int $b, int $c, float $capacity = 100): string => self::forecast(
            ['2026-04-01' => $a, '2026-05-15' => $b, '2026-06-30' => $c],
            $capacity
        )['status'];
        self::assertSame(Rules::FORECAST_STABLE, $status(50, 50, 50));
        self::assertSame(Rules::FORECAST_STABLE, $status(50, 40, 30));
        self::assertSame(Rules::FORECAST_REACHED, $status(80, 90, 100));
        self::assertSame(Rules::FORECAST_FAR, $status(100, 200, 300, 100000));
    }

    public function testForecastIsNeverInThePast(): void
    {
        // Pic redescendu : la droite croise la capacité avant aujourd'hui.
        $forecast = self::forecast([
            '2026-04-01' => 10, '2026-05-10' => 95, '2026-05-20' => 99, '2026-06-01' => 99, '2026-06-30' => 98,
        ]);
        self::assertSame(Rules::FORECAST_DATE, $forecast['status']);
        self::assertGreaterThanOrEqual(self::TODAY, (string) $forecast['date']);
    }

    public function testNeedsAction(): void
    {
        self::assertTrue(Rules::needsAction(Rules::STATE_THRESHOLD, null, self::TODAY, 6));
        self::assertTrue(Rules::needsAction(Rules::STATE_OK, '2026-12-30', self::TODAY, 6));
        self::assertFalse(Rules::needsAction(Rules::STATE_OK, '2026-12-31', self::TODAY, 6));
        self::assertFalse(Rules::needsAction(Rules::STATE_UNKNOWN, null, self::TODAY, 6));
    }

    public function testNextReviewAndInputs(): void
    {
        self::assertNull(Rules::nextReview('', 12));
        self::assertNull(Rules::nextReview(null, 12));
        self::assertSame('2027-02-28', Rules::nextReview('2026-08-31', 6));
        self::assertSame('other', Rules::kind('x'));
        self::assertSame('storage', Rules::kind('storage'));
        self::assertNull(Rules::day('2026-02-30'));
        self::assertSame('2026-02-28', Rules::day('2026-02-28'));
    }

    public function testSettingsStayInTheirBounds(): void
    {
        foreach (ServiceAssuranceConfig::NUMBERS as $key => [$min, $max, $default]) {
            self::assertSame($default, ServiceAssuranceConfig::number($key, 'x'));
            self::assertSame($min, ServiceAssuranceConfig::number($key, -5));
            self::assertSame($max, ServiceAssuranceConfig::number($key, 100000));
        }
    }
}
