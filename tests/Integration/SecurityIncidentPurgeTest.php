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

use Computer;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Install\SecurityIncidentOrphanTables;
use GlpiPlugin\Grcmanager\SecurityIncidentEdrImport;
use GlpiPlugin\Grcmanager\SecurityIncidentIoc;
use PluginGrcmanagerSecurityIncident;
use PluginGrcmanagerSecurityIncident_Item;
use PluginGrcmanagerSecurityIncidentCost;
use PluginGrcmanagerSecurityIncidentTask;

/**
 * Issue #1942 : la purge d'un incident emporte toutes ses lignes liées, et la mise à jour retire
 * celles que les versions précédentes avaient laissées.
 */
final class SecurityIncidentPurgeTest extends GrcmanagerIntegrationTestCase
{
    private const FK = 'plugin_grcmanager_securityincidents_id';

    private function createIncident(string $name): int
    {
        $id = (int) (new PluginGrcmanagerSecurityIncident())->add(['name' => $name, 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** Une ligne de chacun des sept types que GLPI refusait de nettoyer. */
    private function insertChildren(int $incidentId): void
    {
        global $DB;

        foreach (SecurityIncidentOrphanTables::CHILDREN as $table) {
            $DB->insert($table, [self::FK => $incidentId]);
        }
    }

    /**
     * @param list<string> $tables
     * @return array<string, int>
     */
    private function countRows(array $tables, int $incidentId): array
    {
        $counts = [];
        foreach ($tables as $table) {
            $counts[$table] = countElementsInTable($table, [self::FK => $incidentId]);
        }

        return $counts;
    }

    public function testPurgeRemovesEveryLinkedRowWithoutWarning(): void
    {
        global $DB;

        $purged = $this->createIncident('PHPUnit 1942 purge');
        $kept = $this->createIncident('PHPUnit 1942 conserve');
        $others = [
            SecurityIncidentEdrImport::getAlertsTable(),
            PluginGrcmanagerSecurityIncident_Item::getTable(),
            PluginGrcmanagerSecurityIncidentCost::getTable(),
            PluginGrcmanagerSecurityIncidentTask::getTable(),
        ];
        $tables = [...SecurityIncidentOrphanTables::CHILDREN, ...$others];
        $computerId = (int) (new Computer())->add(['name' => 'PHPUnit 1942', 'entities_id' => 0]);
        foreach ([$purged, $kept] as $incidentId) {
            $this->insertChildren($incidentId);
            $values = [
                ['alert_id' => 'phpunit-1942-' . $incidentId],
                ['itemtype' => Computer::class, 'items_id' => $computerId],
                ['name' => 'PHPUnit 1942'],
                ['content' => 'PHPUnit 1942', 'date' => '2026-01-15 10:00:00'],
            ];
            foreach ($others as $index => $table) {
                $DB->insert($table, [self::FK => $incidentId] + $values[$index]);
            }
        }
        $one = array_fill_keys($tables, 1);
        $this->assertSame($one, $this->countRows($tables, $purged));

        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        }, E_USER_WARNING);
        try {
            $this->assertTrue((new PluginGrcmanagerSecurityIncident())->delete(['id' => $purged], true));
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $warnings);
        $this->assertSame(array_fill_keys($tables, 0), $this->countRows($tables, $purged));
        $this->assertSame($one, $this->countRows($tables, $kept), 'les lignes d\'un autre incident restent');
        $this->assertSame(1, countElementsInTable(AuditLog::getTable(), [
            self::FK   => $purged,
            'itemtype' => SecurityIncidentIoc::class,
            'action'   => 'remove_link',
        ]), 'la suppression est tracée dans le journal d\'audit');
    }

    public function testTrashKeepsTheLinkedRows(): void
    {
        $id = $this->createIncident('PHPUnit 1942 corbeille');
        $this->insertChildren($id);

        $this->assertTrue((new PluginGrcmanagerSecurityIncident())->delete(['id' => $id]));

        $this->assertSame(
            array_fill_keys(SecurityIncidentOrphanTables::CHILDREN, 1),
            $this->countRows(SecurityIncidentOrphanTables::CHILDREN, $id)
        );
    }

    public function testUpdateRemovesOnlyRowsWhoseIncidentIsGone(): void
    {
        global $DB;

        // Base commune aux tests : partir sans orphelin.
        SecurityIncidentOrphanTables::purgeOrphans();

        $active = $this->createIncident('PHPUnit 1942 actif');
        $trashed = $this->createIncident('PHPUnit 1942 à la corbeille');
        $gone = $this->createIncident('PHPUnit 1942 disparu');
        foreach ([$active, $trashed, $gone, 0] as $incidentId) {
            $this->insertChildren($incidentId);
        }
        // Plusieurs lots dans une même table.
        foreach (['a', 'b', 'c', 'd'] as $hash) {
            $DB->insert(SecurityIncidentIoc::getTable(), [self::FK => $gone, 'ioc_hash' => $hash]);
        }
        $this->assertTrue((new PluginGrcmanagerSecurityIncident())->delete(['id' => $trashed]));
        // Incident retiré sans passer par sa purge : l'état laissé par les versions précédentes.
        $DB->delete(PluginGrcmanagerSecurityIncident::getTable(), ['id' => $gone]);

        $tables = SecurityIncidentOrphanTables::CHILDREN;
        $this->assertSame(count($tables) + 4, SecurityIncidentOrphanTables::purgeOrphans(2));

        $one = array_fill_keys($tables, 1);
        $this->assertSame(array_fill_keys($tables, 0), $this->countRows($tables, $gone));
        $this->assertSame($one, $this->countRows($tables, $active));
        $this->assertSame($one, $this->countRows($tables, $trashed), 'un incident à la corbeille existe encore');
        foreach ($this->countRows($tables, 0) as $table => $count) {
            $this->assertGreaterThanOrEqual(1, $count, $table . ' : ligne sans incident, non touchée');
        }
        $this->assertSame(0, SecurityIncidentOrphanTables::purgeOrphans(2), 'rejouable sans effet');
    }
}
