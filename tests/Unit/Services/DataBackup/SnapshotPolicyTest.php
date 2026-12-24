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

namespace GlpiPlugin\Grcmanager\Tests\Services\DataBackup;

use GlpiPlugin\Grcmanager\Services\DataBackup\SnapshotPolicy;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1800 : une seule copie des tables avant migration, jamais écrasée après un échec.
 */
final class SnapshotPolicyTest extends TestCase
{
    public function testFreshInstallCopiesNothing(): void
    {
        $this->assertSame(SnapshotPolicy::ACTION_NONE, SnapshotPolicy::decide(false, null));
        $this->assertSame(SnapshotPolicy::ACTION_NONE, SnapshotPolicy::decide(false, SnapshotPolicy::STATUS_RUNNING));
    }

    public function testFirstMigrationAndMigrationAfterASuccessCreateTheCopy(): void
    {
        $this->assertSame(SnapshotPolicy::ACTION_CREATE, SnapshotPolicy::decide(true, null));
        $this->assertSame(SnapshotPolicy::ACTION_CREATE, SnapshotPolicy::decide(true, SnapshotPolicy::STATUS_DONE));
    }

    public function testNewAttemptAfterAFailureKeepsTheCopy(): void
    {
        $this->assertSame(SnapshotPolicy::ACTION_KEEP, SnapshotPolicy::decide(true, SnapshotPolicy::STATUS_RUNNING));
    }

    public function testCopyNamesStayWithinTheMysqlLimitAndRoundTrip(): void
    {
        $table = 'glpi_plugin_grcmanager_' . str_repeat('x', 41);
        $this->assertSame(64, strlen($table));
        $copy = SnapshotPolicy::copyName($table);
        $this->assertLessThanOrEqual(64, strlen($copy));
        $this->assertSame($table, SnapshotPolicy::originalName($copy));
        $this->assertNotSame(SnapshotPolicy::STATE_TABLE, SnapshotPolicy::copyName('glpi_plugin_grcmanager_state'));
    }

    public function testOtherTablesAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SnapshotPolicy::copyName('glpi_users');
    }

    public function testStateTablesAreNotCopies(): void
    {
        $this->assertTrue(SnapshotPolicy::isStateTable(SnapshotPolicy::STATE_TABLE));
        $this->assertTrue(SnapshotPolicy::isStateTable(SnapshotPolicy::SCHEMA_TABLE));
        $this->assertFalse(SnapshotPolicy::isStateTable(SnapshotPolicy::copyName('glpi_plugin_grcmanager_risks')));

        $this->expectException(InvalidArgumentException::class);
        SnapshotPolicy::originalName(SnapshotPolicy::STATE_TABLE);
    }
}
