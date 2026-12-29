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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\Install\SupplierPortalTables;
use GlpiPlugin\Grcmanager\Install\WhistleblowingTables;
use GlpiPlugin\Grcmanager\Services\Concurrency\ThrottleCounter;

/** Compteurs de débit et sel de la fenêtre : résultat exact avec des processus simultanés. */
final class ParallelThrottleTest extends ParallelIntegrationTestCase
{
    private const TABLE = SupplierPortalTables::THROTTLES;

    private string $key = '';

    private string $bucket = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->key = 'phpunit|' . bin2hex(random_bytes(8));
        $this->bucket = hash('sha256', 'grcmanager-portal|' . $this->key);
    }

    protected function tearDown(): void
    {
        global $DB;

        $DB->delete(self::TABLE, ['bucket' => $this->bucket]);
        parent::tearDown();
    }

    private function hits(): int
    {
        global $DB;

        $rows = iterator_to_array($DB->request([
            'FROM' => self::TABLE, 'WHERE' => ['bucket' => $this->bucket],
        ]), false);
        $this->assertCount(1, $rows);

        return (int) $rows[0]['hits'];
    }

    public function testTheLimitIsExactWhenTheCounterDoesNotExistYet(): void
    {
        $allowed = $this->parallel(8, 'throttle', [
            'key' => $this->key, 'limit' => 50, 'hits' => 20,
        ]);
        $this->assertSame(50, array_sum($allowed));
        $this->assertSame(160, $this->hits());
    }

    public function testOneNewWindowIsOpenedWhenThePreviousOneIsOver(): void
    {
        global $DB;

        $DB->insert(self::TABLE, [
            'bucket' => $this->bucket, 'hits' => 500, 'window_start' => date('Y-m-d H:i:s', time() - 7200),
        ]);
        $allowed = $this->parallel(8, 'throttle', [
            'key' => $this->key, 'limit' => 50, 'hits' => 20,
        ]);
        $this->assertSame(50, array_sum($allowed));
        $this->assertSame(160, $this->hits());
    }

    public function testTheSaltIsRenewedOnceAndNoNewCounterIsLost(): void
    {
        global $DB;

        $DB->delete(WhistleblowingTables::THROTTLES, ['id' => ['>', 0]]);
        foreach ([true, false] as $hadSalt) {
            $DB->delete(WhistleblowingTables::SALTS, ['id' => ['>', 0]]);
            if ($hadSalt) {
                $DB->insert(WhistleblowingTables::SALTS, [
                    'salt' => str_repeat('a', 64), 'window_start' => date('Y-m-d H:00:00', time() - 7200),
                ]);
            }
            $salts = $this->parallel(8, 'salt', []);
            $this->assertCount(1, array_unique($salts), 'Le même sel pour tous.');
            $this->assertSame(1, countElementsInTable(WhistleblowingTables::SALTS));
            $counters = iterator_to_array($DB->request(['FROM' => WhistleblowingTables::THROTTLES]), false);
            $this->assertCount(1, $counters);
            $this->assertSame(8, (int) $counters[0]['hits']);
            $DB->delete(WhistleblowingTables::THROTTLES, ['id' => ['>', 0]]);
        }
    }

    public function testCountAndRetryAfterFollowTheWindow(): void
    {
        $now = date('Y-m-d H:i:s');
        $this->assertSame(0, ThrottleCounter::count(self::TABLE, $this->bucket, $now, 60));
        $this->assertSame(1, ThrottleCounter::retryAfter(self::TABLE, $this->bucket, $now, 60));
        $this->assertSame(
            ['hits' => 1, 'allowed' => true],
            ThrottleCounter::hit(self::TABLE, $this->bucket, $now, 1, 60)
        );
        $this->assertSame(
            ['hits' => 2, 'allowed' => false],
            ThrottleCounter::hit(self::TABLE, $this->bucket, $now, 1, 60)
        );
        $this->assertSame(2, ThrottleCounter::count(self::TABLE, $this->bucket, $now, 60));
        $this->assertSame(60, ThrottleCounter::retryAfter(self::TABLE, $this->bucket, $now, 60));

        $later = date('Y-m-d H:i:s', (int) strtotime($now) + 60);
        $this->assertSame(0, ThrottleCounter::count(self::TABLE, $this->bucket, $later, 60));
        $this->assertSame(1, ThrottleCounter::hit(self::TABLE, $this->bucket, $later, 1, 60)['hits']);
    }
}
