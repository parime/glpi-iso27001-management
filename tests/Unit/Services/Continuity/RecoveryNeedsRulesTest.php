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

use GlpiPlugin\Grcmanager\Services\Continuity\RecoveryNeedsRules as Rules;
use PHPUnit\Framework\TestCase;

/** Issue #1896 : règles des besoins de reprise d'un processus métier. */
final class RecoveryNeedsRulesTest extends TestCase
{
    /** @return array{hours: int, percent: ?int, description: string, staff: ?int, workstations: ?int} */
    private function level(int $hours, ?int $percent, ?int $staff = null, string $text = ''): array
    {
        return [
            'hours' => $hours, 'percent' => $percent, 'description' => $text, 'staff' => $staff, 'workstations' => null,
        ];
    }

    public function testStepsAreKnownDurationsSortedAndBounded(): void
    {
        $this->assertSame(Rules::DEFAULT_STEPS, Rules::normalizeSteps(null));
        $this->assertSame(Rules::DEFAULT_STEPS, Rules::normalizeSteps(['5', 'x', -4]));
        $this->assertSame([4, 72], Rules::normalizeSteps(['72', '4', '4', '7']));
        $this->assertCount(Rules::MAX_STEPS, Rules::normalizeSteps([1, 4, 8, 24, 48, 72, 168, 336, 720]));
    }

    public function testNumbersKeepZeroAndRefuseTheRest(): void
    {
        $this->assertSame(0, Rules::sanitizeNumber('0', 100));
        $this->assertSame(100, Rules::sanitizeNumber(' 100 ', 100));
        foreach (['', null, '101', '-1', '1.5', 'x', ['1'], '99999999999999'] as $value) {
            $this->assertNull(Rules::sanitizeNumber($value, 100));
        }
    }

    public function testLevelIssues(): void
    {
        $this->assertSame(['mbco_missing'], Rules::levelIssues(24, [], true));
        $this->assertSame(['mbco_missing'], Rules::levelIssues(24, [$this->level(4, 0, 3)], true), '0 %.');
        $this->assertSame([], Rules::levelIssues(24, [$this->level(4, 20, 2), $this->level(24, 50)], false));
        $this->assertSame([], Rules::levelIssues(24, [$this->level(24, 20)], true), 'Au palier de la DMIA : admis.');
        $late = [$this->level(4, 0), $this->level(72, 20)];
        $this->assertSame(['mbco_after_mtpd'], Rules::levelIssues(24, $late, true));
        $this->assertSame([], Rules::levelIssues(0, [$this->level(72, 20)], true), 'DMIA non définie.');
        $this->assertSame(
            ['mbco_decreasing', 'resources_missing'],
            Rules::levelIssues(24, [$this->level(72, 30), $this->level(24, null), $this->level(4, 50)], false)
        );
        $this->assertSame([], Rules::levelIssues(4, [$this->level(4, null, 1, 'Paie du mois')], false));
    }

    public function testTimingIssues(): void
    {
        $this->assertSame([], Rules::timingIssues(0, 24, 72), 'Palier non précisé : rien à comparer.');
        $this->assertSame([], Rules::timingIssues(24, 24, 24));
        $this->assertSame(['resource_after_mtpd'], Rules::timingIssues(72, 24, 0));
        $this->assertSame(['resource_slower'], Rules::timingIssues(4, 24, 8));
    }

    public function testSoleKeyPeopleHaveNoBackup(): void
    {
        $this->assertSame([7 => [1, 2]], Rules::soleKeyPeople([1 => [7], 2 => [7, 7], 3 => [8]], []));
        $this->assertSame([], Rules::soleKeyPeople([1 => [7], 2 => [7, 8]], []), 'Une autre personne prend la relève.');
        $this->assertSame([], Rules::soleKeyPeople([1 => [7], 2 => [7]], [2 => true]), 'Une équipe prend la relève.');
    }

    public function testSiteLoadIsTheSimultaneousPeak(): void
    {
        $this->assertSame(['hours' => 0, 'staff' => 0], Rules::siteLoad([]));
        // L'effectif de 4 h vaut encore à 24 h ; le second processus n'arrive qu'à 24 h.
        $this->assertSame(['hours' => 24, 'staff' => 8], Rules::siteLoad([
            ['from' => 0, 'staff' => [72 => 2, 4 => 5]],
            ['from' => 24, 'staff' => [4 => 3]],
        ]));
    }
}
