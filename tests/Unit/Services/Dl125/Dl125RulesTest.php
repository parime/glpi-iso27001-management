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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Dl125;

use GlpiPlugin\Grcmanager\Services\Dl125\Dl125CatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Dl125\Dl125Rules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1255 : règles du registre NIS2 Portugal (catégorie, synthèse, ordre, création, entité du
 * registre).
 */
final class Dl125RulesTest extends TestCase
{
    public function testCategoryIsNormalized(): void
    {
        foreach (['essential', 'important', 'public_a', 'public_b'] as $category) {
            self::assertSame($category, Rules::normalizeCategory($category));
        }
        self::assertSame('', Rules::normalizeCategory('critical'));
        self::assertSame('', Rules::normalizeCategory(['essential']));
    }

    public function testSummaryCountsApplicableDoneOverdueAndUnassigned(): void
    {
        $rows = [
            ['code' => 'DL125-ART08-1', 'applicability' => 'yes', 'implementation_status' => 'implemented',
                'users_id' => 2],
            ['code' => 'DL125-ART27-1A', 'applicability' => 'partial', 'implementation_status' => 'in_progress',
                'users_id' => 0, 'due_date' => '2026-01-01'],
            ['code' => 'DL125-ART27-1B', 'applicability' => 'no', 'implementation_status' => 'not_started',
                'users_id' => 0],
        ];
        $summary = Rules::summary($rows, '2026-12-01');
        self::assertSame(3, $summary['total']);
        self::assertSame(2, $summary['applicable']);
        self::assertSame(1, $summary['done']);
        self::assertSame(1, $summary['overdue']);
        self::assertSame(1, $summary['unassigned']);
    }

    public function testInCatalogKeepsTheCategoryRequirementsInOrder(): void
    {
        $rows = [
            ['code' => 'DL125-ART33-GA-HUM'], ['code' => 'DL125-ART40-1'], ['code' => 'DL125-ART27-1A'],
            ['code' => 'DL125-ART08-1'], ['code' => 'x'],
        ];
        self::assertSame(
            ['DL125-ART08-1', 'DL125-ART27-1A', 'DL125-ART40-1'],
            array_column(Rules::inCatalog($rows, Catalog::CATEGORY_IMPORTANT), 'code')
        );
        self::assertSame(
            ['DL125-ART08-1', 'DL125-ART40-1', 'DL125-ART33-GA-HUM'],
            array_column(Rules::inCatalog($rows, Catalog::CATEGORY_PUBLIC_A), 'code')
        );
        self::assertSame([], Rules::inCatalog($rows, ''));
    }

    public function testMissingCodesCompleteTheWholeCatalog(): void
    {
        self::assertCount(34, Rules::missingCodes([]));
        self::assertCount(33, Rules::missingCodes(['DL125-ART08-1']));
        self::assertSame([], Rules::missingCodes(Catalog::codes()));
    }

    public function testRegisterEntityIsTheClosestClassifiedOne(): void
    {
        $categories = [3 => 'public_a', 1 => 'important', 9 => 'bogus'];
        self::assertSame(3, Rules::registerEntity([5, 3, 1, 0], $categories));
        self::assertSame(1, Rules::registerEntity([9, 1, 0], $categories));
        self::assertNull(Rules::registerEntity([9, 0], $categories));
    }
}
