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
use GlpiPlugin\Grcmanager\Install\SupplierReportTables as Tables;
use GlpiPlugin\Grcmanager\Services\Concurrency\SourceLock;
use GlpiPlugin\Grcmanager\Services\Risk\SupplierReportRules as Rules;
use GlpiPlugin\Grcmanager\SupplierReport;
use GlpiPlugin\Grcmanager\SupplierRisk;
use Supplier;

/**
 * Traitement unique d'un élément source : tout est annulé si l'action échoue, et le journal d'audit ne
 * garde que ce qui a eu lieu (et les refus).
 */
final class SourceLockTest extends GrcmanagerIntegrationTestCase
{
    private function report(): int
    {
        global $DB;

        $supplier = (int) (new Supplier())->add(['name' => 'PHPUnit lock supplier', 'entities_id' => 0]);
        $DB->insert(Tables::REPORTS, [
            'entities_id' => 0, 'suppliers_id' => $supplier, 'kind' => 'risk', 'name' => 'PHPUnit lock',
            'description' => 'PHPUnit', 'severity' => 'high', 'contact' => '', 'status' => Rules::STATUS_NEW,
            'date_creation' => date('Y-m-d H:i:s'),
        ]);

        return (int) $DB->insertId();
    }

    private static function reportStatus(int $id): string
    {
        global $DB;

        return (string) $DB->request(['FROM' => Tables::REPORTS, 'WHERE' => ['id' => $id]])->current()['status'];
    }

    private static function entries(string $action): int
    {
        return countElementsInTable(AuditLog::getTable(), ['action' => $action, 'itemtype' => 'PHPUnitLock']);
    }

    public function testReportStaysNewWhenTheRiskCannotBeCreated(): void
    {
        $id = $this->report();
        $before = countElementsInTable(SupplierRisk::getTable());
        $right = $_SESSION['glpiactiveprofile'][SupplierRisk::$rightname];
        $_SESSION['glpiactiveprofile'][SupplierRisk::$rightname] = $right & ~CREATE;
        try {
            $this->assertSame('denied', SupplierReport::decide($id, Rules::STATUS_RISK_CREATED, '')['error']);
        } finally {
            $_SESSION['glpiactiveprofile'][SupplierRisk::$rightname] = $right;
        }
        $this->assertSame(Rules::STATUS_NEW, self::reportStatus($id), 'Réservation annulée.');
        $this->assertSame($before, countElementsInTable(SupplierRisk::getTable()));

        // La déclaration peut donc encore être décidée, puis plus jamais.
        $this->assertNull(SupplierReport::decide($id, Rules::STATUS_RISK_CREATED, '')['error']);
        $this->assertNotNull(SupplierReport::decide($id, Rules::STATUS_RISK_CREATED, '')['error']);
        $this->assertSame($before + 1, countElementsInTable(SupplierRisk::getTable()));
    }

    public function testAnExceptionCancelsEverythingAndKeepsOnlyDeniedEntries(): void
    {
        global $DB;

        $id = $this->report();
        try {
            SourceLock::run(Tables::REPORTS, $id, static function () use ($DB, $id): bool {
                $DB->update(Tables::REPORTS, ['status' => Rules::STATUS_REJECTED], ['id' => $id]);
                AuditLog::record('update', 'PHPUnitLock');
                AuditLog::record('access_denied', 'PHPUnitLock', 0, 0, 'denied');

                throw new \RuntimeException('PHPUnit');
            });
            $this->fail('L\'exception doit remonter.');
        } catch (\RuntimeException $e) {
            $this->assertSame('PHPUnit', $e->getMessage());
        }
        $this->assertSame(Rules::STATUS_NEW, self::reportStatus($id));
        $this->assertSame(0, self::entries('update'));
        $this->assertSame(1, self::entries('access_denied'));
    }

    public function testEntriesAreWrittenOnceTheOuterTransactionIsDone(): void
    {
        $id = $this->report();
        $result = SourceLock::run(Tables::REPORTS, $id, function () use ($id): string {
            SourceLock::run(Tables::REPORTS, $id, static fn (): bool => AuditLog::record('create', 'PHPUnitLock'));
            SourceLock::run(Tables::REPORTS, $id, static function (): ?bool {
                AuditLog::record('restore', 'PHPUnitLock');

                return null;
            });
            $this->assertSame(0, self::entries('create'), 'Encore en attente.');

            return 'done';
        });
        $this->assertSame('done', $result);
        $this->assertSame(1, self::entries('create'));
        $this->assertSame(0, self::entries('restore'), 'Transaction intérieure annulée.');
        $this->assertNull(SourceLock::run(Tables::REPORTS, 0, static fn (): bool => true));
        $this->assertNull(SourceLock::run(Tables::REPORTS, 4000000000, static fn (): bool => true));
    }
}
