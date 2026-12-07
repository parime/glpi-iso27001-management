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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Monitoring;

use GlpiPlugin\Grcmanager\Services\Monitoring\AvailabilityRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #945 : disponibilité des hôtes mesurée par l'outil de supervision, indépendante du pilote.
 */
final class AvailabilityRulesTest extends TestCase
{
    private const FROM = 1_800_000_000 - 1_800_000_000 % 3600;

    /**
     * @return array{clock: int, num: int, min: float, max: float}
     */
    private static function hour(int $index, int $num, float $min, float $max): array
    {
        return ['clock' => self::FROM + $index * 3600, 'num' => $num, 'min' => $min, 'max' => $max];
    }

    public function testStateBucketsUpDownMixedAndUnknownHours(): void
    {
        $to = self::FROM + 4 * 3600;
        $buckets = [self::hour(0, 60, 1, 1), self::hour(1, 60, 0, 0), self::hour(2, 60, 0, 1)];

        // Heure mêlée sans historique : moitié, comptée comme estimée ; la 4e heure sans valeur ne compte pas.
        $estimated = AvailabilityRules::fromStateBuckets($buckets, [], self::FROM, $to);
        $this->assertSame(50.0, $estimated['rate']);
        $this->assertSame(3 * 3600, $estimated['seconds']);
        $this->assertSame(3600, $estimated['estimated_seconds']);

        // Historique de l'heure mêlée : 45 valeurs à 1 sur 60.
        $samples = [];
        for ($i = 0; $i < 60; $i++) {
            $samples[] = ['clock' => self::FROM + 2 * 3600 + $i * 60, 'value' => $i < 45 ? 1.0 : 0.0];
        }
        $fractions = AvailabilityRules::hourFractions($samples);
        $this->assertSame([self::FROM + 2 * 3600 => 0.75], $fractions);
        $exact = AvailabilityRules::fromStateBuckets($buckets, $fractions, self::FROM, $to);
        $this->assertSame(58.33, $exact['rate']);
        $this->assertSame(0, $exact['estimated_seconds']);

        // Seule la partie de l'heure dans la période compte.
        $half = AvailabilityRules::fromStateBuckets([self::hour(0, 60, 1, 1)], [], self::FROM + 1800, $to);
        $this->assertSame(1800, $half['seconds']);
        $this->assertNull(AvailabilityRules::fromStateBuckets([], [], self::FROM, $to)['rate']);
    }

    public function testPresenceBucketsCountMissingHoursAsOutages(): void
    {
        $to = self::FROM + 4 * 3600;
        // Une valeur par minute attendue ; une heure à moitié, une heure sans rien.
        $buckets = [self::hour(0, 60, 1, 1), self::hour(1, 30, 1, 1), self::hour(3, 60, 1, 1)];
        $result = AvailabilityRules::fromPresenceBuckets($buckets, self::FROM, $to);
        $this->assertSame(62.5, $result['rate']);
        $this->assertSame(4 * 3600, $result['seconds']);

        // Les heures avant la première valeur ne comptent pas (élément créé en cours de période).
        $late = AvailabilityRules::fromPresenceBuckets([self::hour(2, 60, 1, 1)], self::FROM, $to);
        $this->assertSame(50.0, $late['rate']);
        $this->assertSame(2 * 3600, $late['seconds']);
        $this->assertNull(AvailabilityRules::fromPresenceBuckets([], self::FROM, $to)['rate']);
    }

    public function testNormalizeRowAndAssetAvailability(): void
    {
        $this->assertNull(AvailabilityRules::normalizeRow(['hostid' => '', 'rate' => 99]));
        $this->assertNull(AvailabilityRules::normalizeRow(['hostid' => '1', 'rate' => 'n/a']));
        $this->assertSame(
            ['hostid' => 'srv-01', 'rate' => 100.0, 'method' => 'tool', 'seconds' => 0, 'estimated_seconds' => 0],
            AvailabilityRules::normalizeRow(['hostid' => 'srv-01', 'rate' => 120, 'method' => 'other', 'seconds' => -5])
        );

        $measured = AvailabilityRules::assetAvailability([
            ['host' => 'a', 'rate' => 99.5, 'method' => 'icmp'],
            ['host' => 'b', 'rate' => 98.25, 'method' => 'agent'],
        ], 100.0);
        $this->assertSame(['rate' => 98.25, 'source' => 'measured', 'method' => 'agent'], $measured);
        $this->assertSame(
            ['rate' => 97.0, 'source' => 'problems', 'method' => ''],
            AvailabilityRules::assetAvailability([], 97.0)
        );
        $this->assertSame(
            ['rate' => null, 'source' => '', 'method' => ''],
            AvailabilityRules::assetAvailability([], null)
        );
        $this->assertSame(self::FROM, AvailabilityRules::lastFullHour(self::FROM + 3599));
    }
}
