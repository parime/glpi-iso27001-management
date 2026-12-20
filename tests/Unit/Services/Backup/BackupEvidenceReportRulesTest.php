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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Backup;

use GlpiPlugin\Grcmanager\Services\Backup\BackupCoverageRules;
use GlpiPlugin\Grcmanager\Services\Backup\BackupEvidenceReportRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1645 : règles pures du rapport de preuve des sauvegardes par groupe de processus.
 */
final class BackupEvidenceReportRulesTest extends TestCase
{
    public function testVariantDefaultsToInternal(): void
    {
        $this->assertSame(Rules::VARIANT_EXTERNAL, Rules::normalizeVariant('external'));
        $this->assertSame(Rules::VARIANT_INTERNAL, Rules::normalizeVariant('internal'));
        $this->assertSame(Rules::VARIANT_INTERNAL, Rules::normalizeVariant(''));
        $this->assertSame(Rules::VARIANT_INTERNAL, Rules::normalizeVariant(['external']));
    }

    public function testCategoryAndProcessFilters(): void
    {
        $this->assertSame(Rules::ALL_CATEGORIES, Rules::normalizeCategory(''));
        $this->assertSame(Rules::ALL_CATEGORIES, Rules::normalizeCategory('abc'));
        $this->assertSame(Rules::ALL_CATEGORIES, Rules::normalizeCategory('-7'));
        $this->assertSame(0, Rules::normalizeCategory('0'));
        $this->assertSame(4, Rules::normalizeCategory('4'));

        $this->assertSame([2, 5], Rules::normalizeProcessIds(['5', 'x', '-1', '2', '5', 0]));
        $this->assertSame([3], Rules::normalizeProcessIds('3'));
        $this->assertSame([], Rules::normalizeProcessIds(null));

        $this->assertTrue(Rules::inScope(1, 4, Rules::ALL_CATEGORIES, []));
        $this->assertTrue(Rules::inScope(1, 4, 4, []));
        $this->assertFalse(Rules::inScope(1, 4, 0, []));
        $this->assertTrue(Rules::inScope(1, 0, 0, []));
        $this->assertTrue(Rules::inScope(1, 4, Rules::ALL_CATEGORIES, [1, 2]));
        $this->assertFalse(Rules::inScope(3, 4, Rules::ALL_CATEGORIES, [1, 2]));

        $this->assertTrue(Rules::includesAssetsWithoutProcess(Rules::ALL_CATEGORIES, []));
        $this->assertFalse(Rules::includesAssetsWithoutProcess(4, []));
        $this->assertFalse(Rules::includesAssetsWithoutProcess(Rules::ALL_CATEGORIES, [1]));
    }

    public function testRestoreSummaryCountsStatesAndEvidence(): void
    {
        $rows = [
            ['restore' => BackupCoverageRules::RESTORE_RECENT, 'restore_test_id' => 10],
            ['restore' => BackupCoverageRules::RESTORE_RECENT, 'restore_test_id' => 11],
            ['restore' => BackupCoverageRules::RESTORE_FAILED, 'restore_test_id' => 12],
            ['restore' => BackupCoverageRules::RESTORE_NEVER],
            ['restore' => 'documented'],
        ];
        $this->assertSame(
            ['recent' => 2, 'old' => 0, 'failed' => 1, 'never' => 2, 'documented' => 2],
            Rules::restoreSummary($rows, [10 => true, 12 => true])
        );
    }

    public function testUniqueAssetsKeepsOneRowPerAsset(): void
    {
        $unique = Rules::uniqueAssets([
            [['key' => 'Computer:1'], ['key' => 'Computer:2']],
            [['key' => 'Computer:2'], ['key' => 'NetworkEquipment:1']],
        ]);
        $this->assertSame(['Computer:1', 'Computer:2', 'NetworkEquipment:1'], array_column($unique, 'key'));
    }
}
