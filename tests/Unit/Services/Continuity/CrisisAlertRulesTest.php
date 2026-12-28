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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Continuity;

use GlpiPlugin\Grcmanager\Services\Continuity\CrisisAlertRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1897 : règles de l'alerte de crise et de son appel en cascade.
 */
final class CrisisAlertRulesTest extends TestCase
{
    private const START = '2026-03-10 09:00:00';

    /**
     * @return array<string, mixed>
     */
    private static function row(
        int $chain,
        int $level,
        int $usersId,
        string $state,
        ?string $notified = null,
        ?string $confirmed = null
    ): array {
        return [
            'chain' => $chain, 'level' => $level, 'users_id' => $usersId, 'state' => $state,
            'notified_at' => $notified, 'confirmed_at' => $confirmed,
        ];
    }

    public function testDelayIsBounded(): void
    {
        $this->assertSame(Rules::DEFAULT_DELAY, Rules::sanitizeDelay(null));
        $this->assertSame(Rules::DEFAULT_DELAY, Rules::sanitizeDelay('abc'));
        $this->assertSame(Rules::MIN_DELAY, Rules::sanitizeDelay('0'));
        $this->assertSame(Rules::MAX_DELAY, Rules::sanitizeDelay(99999));
        $this->assertSame(30, Rules::sanitizeDelay('30'));
    }

    public function testExpiry(): void
    {
        $this->assertFalse(Rules::isExpired(self::START, '2026-03-11 08:59:59'));
        $this->assertTrue(Rules::isExpired(self::START, '2026-03-11 09:00:00'));
    }

    public function testLevelsDropDuplicatesAndEmptyLevelsAndAreBounded(): void
    {
        $this->assertSame([[1, 2], [3]], Rules::levels([[1, 2, 1, 0], [], [2], [3, 1]]));
        $this->assertSame([], Rules::levels([[0], []]));
        $this->assertCount(Rules::MAX_DEPUTIES + 1, Rules::levels([[1], [2], [3], [4], [5], [6], [7], [8]]));
        $this->assertSame(3, Rules::countPeople([[[1, 2], [3]], [[1]]]));
    }

    public function testNewChainCallsItsFirstLevel(): void
    {
        $chain = Rules::chains([
            self::row(4, 0, 1, Rules::PENDING), self::row(4, 1, 2, Rules::PENDING),
        ], 15, self::START)[4];
        $this->assertSame(Rules::CHAIN_DUE, $chain['status']);
        $this->assertSame(0, $chain['next_level']);
    }

    public function testDeputyIsDueOnlyAfterTheDelay(): void
    {
        $rows = [self::row(0, 0, 1, Rules::NOTIFIED, self::START), self::row(0, 1, 2, Rules::PENDING)];
        $before = Rules::chains($rows, 15, '2026-03-10 09:14:59')[0];
        $this->assertSame(Rules::CHAIN_WAITING, $before['status']);
        $this->assertSame('2026-03-10 09:15:00', $before['due_at']);
        $after = Rules::chains($rows, 15, '2026-03-10 09:15:00')[0];
        $this->assertSame(Rules::CHAIN_DUE, $after['status']);
        $this->assertSame(1, $after['next_level']);
    }

    public function testUnavailableOrUnreachablePrincipalDoesNotWait(): void
    {
        foreach ([Rules::UNAVAILABLE, Rules::UNREACHABLE] as $state) {
            $chain = Rules::chains([
                self::row(0, 0, 1, $state, self::START), self::row(0, 1, 2, Rules::PENDING),
            ], 15, self::START)[0];
            $this->assertSame(Rules::CHAIN_DUE, $chain['status'], $state);
        }
        // Groupe : un membre indisponible n'appelle pas le suppléant tant qu'un autre peut répondre.
        $group = Rules::chains([
            self::row(0, 0, 1, Rules::UNAVAILABLE, self::START), self::row(0, 0, 2, Rules::NOTIFIED, self::START),
            self::row(0, 1, 3, Rules::PENDING),
        ], 15, self::START)[0];
        $this->assertSame(Rules::CHAIN_WAITING, $group['status']);
    }

    public function testAnyConfirmationStopsTheCascade(): void
    {
        foreach (Rules::CONFIRMED as $state) {
            $chain = Rules::chains([
                self::row(0, 0, 1, Rules::UNAVAILABLE, self::START),
                self::row(0, 1, 2, $state, '2026-03-10 09:20:00', '2026-03-10 09:25:00'),
                self::row(0, 2, 3, Rules::PENDING),
            ], 15, '2026-03-10 12:00:00')[0];
            $this->assertSame(Rules::CHAIN_COVERED, $chain['status'], $state);
            $this->assertSame('2026-03-10 09:25:00', $chain['confirmed_at']);
        }
    }

    public function testCascadeStopsWhenNobodyIsLeft(): void
    {
        $chain = Rules::chains([
            self::row(0, 0, 1, Rules::NOTIFIED, self::START),
            self::row(0, 1, 2, Rules::NOTIFIED, '2026-03-10 09:15:00'),
        ], 15, '2026-03-10 09:30:00')[0];
        $this->assertSame(Rules::CHAIN_EXHAUSTED, $chain['status']);
        $this->assertNull($chain['next_level']);
    }

    public function testMobilisationNeedsEveryChain(): void
    {
        $rows = [
            self::row(0, 0, 1, Rules::AVAILABLE, self::START, '2026-03-10 09:04:00'),
            self::row(1, 0, 2, Rules::UNAVAILABLE, self::START),
            self::row(1, 1, 3, Rules::NOTIFIED, '2026-03-10 09:05:00'),
            self::row(1, 2, 4, Rules::PENDING),
        ];
        $summary = Rules::summary($rows, self::START, 15, '2026-03-10 09:06:00');
        $this->assertSame(
            [3, 1, 1, 1, 2, 1],
            [$summary['people'], $summary['confirmed'], $summary['unavailable'], $summary['waiting'],
                $summary['chains'], $summary['covered']]
        );
        $this->assertNull($summary['mobilisation']);
        $this->assertSame(4, $summary['average']);

        $rows[2] = self::row(1, 1, 3, Rules::RECEIVED, '2026-03-10 09:05:00', '2026-03-10 09:12:00');
        $summary = Rules::summary($rows, self::START, 15, '2026-03-10 09:13:00');
        $this->assertSame(12, $summary['mobilisation']);
        $this->assertSame(6, $summary['average'], 'Depuis l\'appel de chacun : 4 et 7 minutes.');
    }

    public function testSamePersonInTwoChainsCountsOnceAndDeletedAccountsStayCounted(): void
    {
        $confirmed = '2026-03-10 09:02:00';
        $summary = Rules::summary([
            self::row(0, 0, 1, Rules::AVAILABLE, self::START, $confirmed),
            self::row(1, 0, 1, Rules::AVAILABLE, self::START, $confirmed),
            self::row(2, 0, 0, Rules::AVAILABLE, self::START, $confirmed),
            self::row(3, 0, 0, Rules::AVAILABLE, self::START, $confirmed),
            self::row(3, 0, 9, Rules::UNREACHABLE),
        ], self::START, 15, self::START);
        $this->assertSame(3, $summary['people']);
        $this->assertSame(2, $summary['mobilisation']);
        $this->assertNull(Rules::summary([], self::START, 15, self::START)['mobilisation']);
    }
}
