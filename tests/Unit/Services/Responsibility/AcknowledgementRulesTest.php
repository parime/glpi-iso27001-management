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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Responsibility;

use GlpiPlugin\Grcmanager\Services\Responsibility\AcknowledgementRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1414 : prise de connaissance des responsabilités, sur des affectations fictives.
 */
final class AcknowledgementRulesTest extends TestCase
{
    /**
     * @return array{activities_id: int, role: string}
     */
    private function a(int $activity, string $role): array
    {
        return ['activities_id' => $activity, 'role' => $role];
    }

    public function testPairsAreSortedWithoutDuplicates(): void
    {
        $pairs = Rules::pairs([
            $this->a(12, 'informed'),
            $this->a(3, 'responsible'),
            // Même rôle en direct et par un groupe : une seule ligne.
            $this->a(3, 'responsible'),
            $this->a(3, 'accountable'),
            $this->a(0, 'responsible'),
            $this->a(5, 'owner'),
        ]);
        $this->assertSame(['3:accountable', '3:responsible', '12:informed'], $pairs);
        $this->assertSame([], Rules::pairs([]));
    }

    public function testFingerprintOnlyDependsOnActivitiesAndRoles(): void
    {
        $one = Rules::fingerprint([$this->a(3, 'responsible'), $this->a(12, 'informed')]);
        $this->assertSame(64, strlen($one));
        $this->assertSame(
            $one,
            Rules::fingerprint([$this->a(12, 'informed'), $this->a(3, 'responsible'), $this->a(3, 'responsible')])
        );
        $this->assertNotSame($one, Rules::fingerprint([$this->a(3, 'accountable'), $this->a(12, 'informed')]));
        $this->assertNotSame($one, Rules::fingerprint([$this->a(3, 'responsible')]));
        $this->assertSame('', Rules::fingerprint([]));
    }

    public function testStatusComparesTheLastConfirmedVersion(): void
    {
        $current = Rules::fingerprint([$this->a(3, 'responsible')]);
        $this->assertSame(Rules::STATUS_PENDING, Rules::status($current, null));
        $this->assertSame(Rules::STATUS_PENDING, Rules::status($current, ''));
        $this->assertSame(Rules::STATUS_ACKNOWLEDGED, Rules::status($current, $current));
        $this->assertSame(
            Rules::STATUS_CHANGED,
            Rules::status($current, Rules::fingerprint([$this->a(4, 'responsible')]))
        );
    }

    public function testRateAndLevel(): void
    {
        $this->assertNull(Rules::rate(0, 0));
        $this->assertSame(66, Rules::rate(2, 3));
        $this->assertSame(100, Rules::rate(5, 3));
        $this->assertSame('none', Rules::level(null));
        $this->assertSame('good', Rules::level(90));
        $this->assertSame('fair', Rules::level(50));
        $this->assertSame('low', Rules::level(49));
    }

    public function testDiffListsAddedAndRemovedAssignments(): void
    {
        $diff = Rules::diff(['3:responsible', '12:informed'], ['3:accountable', '12:informed']);
        $this->assertSame(['3:accountable'], $diff['added']);
        $this->assertSame(['3:responsible'], $diff['removed']);
    }
}
