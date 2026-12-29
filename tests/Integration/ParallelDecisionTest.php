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

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Install\SupplierReportTables;
use GlpiPlugin\Grcmanager\Install\WhistleblowingTables;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\Incident\AuditChain;
use GlpiPlugin\Grcmanager\SupplierReport;
use GlpiPlugin\Grcmanager\SupplierRisk;
use Supplier;

/**
 * Une décision ou une création à partir d'un élément source ne se fait qu'une fois, même demandée par
 * plusieurs processus au même instant, et le journal d'audit reste une chaîne unique.
 */
final class ParallelDecisionTest extends ParallelIntegrationTestCase
{
    /** @return array<string, mixed> dernière entrée du journal avant l'essai */
    private static function lastEntry(): array
    {
        global $DB;

        return $DB->request(['FROM' => AuditLog::getTable(), 'ORDER' => 'id DESC', 'LIMIT' => 1])->current()
            ?? ['id' => 0, 'hash' => AuditChain::GENESIS];
    }

    /** @param array<string, mixed> $last */
    private function assertChainContinues(array $last): void
    {
        global $DB;

        $rows = iterator_to_array($DB->request([
            'FROM' => AuditLog::getTable(), 'WHERE' => ['id' => ['>', $last['id']]], 'ORDER' => 'id ASC',
        ]), false);
        $this->assertTrue(AuditChain::verify($rows, (string) $last['hash'])['valid'], 'Chaîne unique.');
    }

    public function testSimultaneousDecisionsCreateOneRisk(): void
    {
        global $DB;

        $name = 'PHPUnit decision ' . bin2hex(random_bytes(6));
        $supplier = new Supplier();
        $suppliersId = (int) $supplier->add(['name' => $name, 'entities_id' => 0]);
        $DB->insert(SupplierReportTables::REPORTS, [
            'entities_id' => 0, 'suppliers_id' => $suppliersId, 'kind' => 'risk', 'name' => $name,
            'description' => 'PHPUnit', 'severity' => 'high', 'contact' => '', 'status' => 'new',
            'date_creation' => date('Y-m-d H:i:s'),
        ]);
        $id = (int) $DB->insertId();
        $last = self::lastEntry();
        try {
            $errors = $this->parallel(6, 'supplier-report', ['id' => $id]);

            $risks = iterator_to_array($DB->request([
                'SELECT' => ['id'], 'FROM' => SupplierRisk::getTable(), 'WHERE' => ['title' => $name],
            ]), false);
            $this->assertCount(1, $risks, 'Un seul risque créé.');
            $this->assertCount(1, array_keys($errors, null, true), 'Une seule décision acceptée.');
            $report = $DB->request(['FROM' => SupplierReportTables::REPORTS, 'WHERE' => ['id' => $id]])->current();
            $this->assertSame((int) $risks[0]['id'], (int) $report['plugin_grcmanager_supplierrisks_id']);
            $this->assertSame(1, countElementsInTable(AuditLog::getTable(), [
                'id' => ['>', $last['id']], 'itemtype' => SupplierReport::class, 'items_id' => $id,
            ]), 'Une seule entrée au journal.');
            $this->assertChainContinues($last);
        } finally {
            foreach ((new SupplierRisk())->find(['title' => $name]) as $row) {
                (new SupplierRisk())->delete(['id' => $row['id']], true);
            }
            $DB->delete(SupplierReportTables::REPORTS, ['id' => $id]);
            $supplier->delete(['id' => $suppliersId], true);
        }
    }

    public function testSimultaneousClicksCreateOneRiskFromAnAlertReport(): void
    {
        global $DB;

        $name = 'PHPUnit alert ' . bin2hex(random_bytes(6));
        $DB->insert(WhistleblowingTables::REPORTS, [
            'entities_id' => 0, 'name' => $name, 'content' => 'PHPUnit', 'code_hash' => hash('sha256', $name),
            'date_creation' => date('Y-m-d'),
        ]);
        $id = (int) $DB->insertId();
        try {
            $ids = $this->parallel(5, 'whistleblow-risk', ['id' => $id, 'name' => $name]);
            $this->assertCount(1, array_filter($ids));
            $this->assertSame(1, countElementsInTable(Risk::getTable(), ['title' => $name]));
        } finally {
            foreach ((new Risk())->find(['title' => $name]) as $row) {
                (new Risk())->delete(['id' => $row['id']], true);
            }
            $DB->delete(WhistleblowingTables::REPORTS, ['id' => $id]);
        }
    }

    public function testSimultaneousEntriesStayInOneChain(): void
    {
        $last = self::lastEntry();
        $written = $this->parallel(8, 'audit', ['action' => 'verify', 'entries' => 15]);
        $this->assertSame(120, array_sum($written));
        $this->assertSame(120, countElementsInTable(AuditLog::getTable(), ['id' => ['>', $last['id']]]));
        $this->assertChainContinues($last);
    }
}
