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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Grundschutz;

use GlpiPlugin\Grcmanager\Services\Grundschutz\GrundschutzRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1873 : exigences applicables à un objet cible, avancement et échéances. Données inventées.
 */
final class GrundschutzRulesTest extends TestCase
{
    /** @return array<int, array<string, mixed>> */
    private static function requirements(): array
    {
        $row = static fn (string $module, string $obligation, string $level, string $cats, int $removed = 0): array => [
            'module' => $module, 'obligation' => $obligation, 'security_level' => $level,
            'target_categories' => $cats, 'is_removed' => $removed,
        ];

        return [
            1 => $row('A', 'must', 'normal', '["Alpha"]'),
            2 => $row('A', 'should', 'high', '["Alpha","Beta"]'),
            3 => $row('B', 'may', 'normal', '["Beta"]'),
            4 => $row('B', 'must', 'normal', ''),
            5 => $row('A', 'must', 'normal', '["Alpha"]', 1),
        ];
    }

    public function testRequirementsFollowCategoriesModulesAndLevel(): void
    {
        $ids = static fn (array $object): array => array_keys(Rules::applicable(self::requirements(), $object));
        $this->assertSame([1], $ids(['categories' => '["Alpha"]', 'security_level' => 'normal']));
        $this->assertSame([1, 2], $ids(['categories' => '["Alpha"]', 'security_level' => 'high']));
        $this->assertSame([4], $ids(['covers_general' => 1]));
        $this->assertSame(
            [3, 4],
            $ids(['categories' => '["Alpha","Beta"]', 'covers_general' => 1, 'modules' => '["B"]'])
        );
        $this->assertSame([], $ids([]));
    }

    public function testSummaryLeavesUnassessedOptionalRequirementsOut(): void
    {
        $requirements = self::requirements();
        unset($requirements[5]);
        $checks = [
            1 => ['status' => 'compliant', 'documents_id' => 3],
            2 => ['status' => 'partial', 'date_due' => '2026-01-01'],
            4 => ['status' => 'non_compliant', 'date_due' => '2026-02-01'],
        ];
        $summary = Rules::summary($requirements, $checks, '2026-01-15');
        $this->assertSame(
            [3, 3, 3, 1, 50, 1, 1],
            [$summary['total'], $summary['applicable'], $summary['assessed'], $summary['proven'], $summary['rate'],
                $summary['must_gaps'], $summary['late']]
        );
        $with = Rules::summary($requirements, $checks + [3 => ['status' => 'non_compliant']], '2026-01-15');
        $this->assertSame([4, 38], [$with['applicable'], $with['rate']]);
        $total = Rules::total([$summary, $with, Rules::summary([], [], '2026-01-15')]);
        $this->assertSame(
            ['applicable' => 7, 'assessed' => 7, 'must_gaps' => 2, 'late' => 2, 'rate' => 43],
            $total
        );
        $this->assertNull(Rules::total([])['rate']);
    }

    public function testStatesAndDates(): void
    {
        $this->assertSame(['todo', 'late'], Rules::states(['date_due' => '2026-01-01'], '2026-01-02'));
        $this->assertSame(['todo'], Rules::states(['date_due' => '2026-01-02'], '2026-01-02'));
        $this->assertSame(
            ['done'],
            Rules::states(['status' => 'not_applicable', 'date_due' => '2026-01-01'], '2026-01-02')
        );
        $this->assertSame('2026-02-28', Rules::date(' 2026-02-28 '));
        $this->assertSame('', Rules::date(null));
        $this->assertNull(Rules::date('2026-02-30'));
        $this->assertNull(Rules::date('demain'));
    }
}
