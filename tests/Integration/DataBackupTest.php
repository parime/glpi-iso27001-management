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

use GlpiPlugin\Grcmanager\Install\DataBackup;
use GlpiPlugin\Grcmanager\Install\MigrationSnapshot;
use GlpiPlugin\Grcmanager\Services\DataBackup\BackupFileReader;
use GlpiPlugin\Grcmanager\Services\DataBackup\BackupFileWriter;
use RuntimeException;

/**
 * Issue #1800 : export des données du plugin et restauration (simulation, puis écriture réelle).
 * Sur un sous-ensemble de tables, dans la transaction du test.
 */
final class DataBackupTest extends GrcmanagerIntegrationTestCase
{
    private const RISKS = 'glpi_plugin_grcmanager_risks';

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = GLPI_TMP_DIR . '/grc-backup-test-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
        parent::tearDown();
    }

    private function addRisk(string $title): int
    {
        global $DB;

        $DB->insert(self::RISKS, ['title' => $title, 'date_creation' => '2026-01-01 00:00:00']);

        return (int) $DB->insertId();
    }

    private function riskExists(string $title): bool
    {
        global $DB;

        return $DB->request(['FROM' => self::RISKS, 'WHERE' => ['title' => $title]])->count() > 0;
    }

    private function riskCount(): int
    {
        global $DB;

        return (int) $DB->request(['COUNT' => 'cpt', 'FROM' => self::RISKS])->current()['cpt'];
    }

    public function testExportWritesEveryRowOfTheRequestedTables(): void
    {
        $this->addRisk('Backup export test');
        $result = DataBackup::export($this->dir, [self::RISKS, 'glpi_configs']);

        $this->assertFileExists($result['path']);
        $this->assertStringEndsWith('.jsonl.gz', $result['path']);
        $this->assertSame(2, $result['tables']);
        $reader = new BackupFileReader($result['path']);
        $this->assertSame('grcmanager', $reader->header()['plugin']);
        $this->assertSame(PLUGIN_GRCMANAGER_VERSION, $reader->header()['plugin_version']);
        // Issue #1860 : version des données à côté de celle du code.
        $this->assertSame(MigrationSnapshot::dataVersion() ?? '', $reader->header()['data_version']);
        $rows = [];
        foreach ($reader->tables() as $section) {
            $rows[$section['table']] = iterator_count($section['rows']);
        }
        $this->assertSame($this->riskCount(), $rows[self::RISKS]);
        $this->assertArrayHasKey('glpi_configs', $rows);
    }

    public function testExportIntoAnUnwritableFolderFailsWithoutLeavingAFile(): void
    {
        $file = tempnam(GLPI_TMP_DIR, 'grc');
        $this->assertIsString($file);
        try {
            $this->expectException(RuntimeException::class);
            DataBackup::export($file . '/backups', [self::RISKS]);
        } finally {
            unlink($file);
        }
    }

    public function testRestoreSimulatesFirstThenWritesTheExportedRows(): void
    {
        $this->addRisk('Before export');
        $before = $this->riskCount();
        $export = DataBackup::export($this->dir, [self::RISKS]);

        global $DB;
        $DB->delete(self::RISKS, ['title' => 'Before export']);
        $this->addRisk('After export');

        $simulation = DataBackup::restore($export['path'], false, [self::RISKS]);
        $this->assertFalse($simulation['applied']);
        $this->assertSame([], $simulation['blocking']);
        $this->assertSame($before, $simulation['tables'][self::RISKS]['rows']);
        $this->assertSame(0, $simulation['tables'][self::RISKS]['conflicts']);
        $this->assertTrue($this->riskExists('After export'), 'The simulation must not write anything');
        $this->assertFalse($this->riskExists('Before export'));

        $restore = DataBackup::restore($export['path'], true, [self::RISKS]);
        $this->assertTrue($restore['applied']);
        $this->assertSame($before, $restore['tables'][self::RISKS]['inserted']);
        $this->assertTrue($this->riskExists('Before export'));
        $this->assertFalse($this->riskExists('After export'));
        $this->assertSame($before, $this->riskCount());
    }

    public function testRestoreRefusesATableThatIsNotPluginData(): void
    {
        $path = $this->dir . '/forged.jsonl.gz';
        mkdir($this->dir);
        $writer = new BackupFileWriter($path, [
            'plugin'         => 'grcmanager',
            'plugin_version' => PLUGIN_GRCMANAGER_VERSION,
        ]);
        $writer->beginTable('glpi_users', 'replace', ['id', 'name']);
        $writer->row([999999, 'forged']);
        $writer->finish();

        global $DB;
        $users = $DB->request(['COUNT' => 'cpt', 'FROM' => 'glpi_users'])->current()['cpt'];
        $report = DataBackup::restore($path, true);

        $this->assertFalse($report['applied']);
        $this->assertCount(1, $report['blocking']);
        $this->assertSame($users, $DB->request(['COUNT' => 'cpt', 'FROM' => 'glpi_users'])->current()['cpt']);
    }

    public function testRestoreOfAnotherVersionNeedsAnExplicitOption(): void
    {
        $path = $this->dir . '/old.jsonl.gz';
        mkdir($this->dir);
        $writer = new BackupFileWriter($path, ['plugin' => 'grcmanager', 'plugin_version' => '0.0.1']);
        $writer->beginTable(self::RISKS, 'replace', ['id', 'title']);
        $writer->finish();

        $this->assertNotSame([], DataBackup::restore($path, false, [self::RISKS])['blocking']);
        $allowed = DataBackup::restore($path, false, [self::RISKS], true);
        $this->assertSame([], $allowed['blocking']);
        $this->assertNotSame([], $allowed['warnings']);
    }

    public function testDataVersionIsRecordedInAReservedContextAndForgotten(): void
    {
        global $DB;

        MigrationSnapshot::recordDataVersion('2.119.0');
        $this->assertSame('2.119.0', MigrationSnapshot::dataVersion());
        // Hors du contexte des réglages, qui est exporté et restauré avec eux.
        $this->assertSame(0, $DB->request([
            'COUNT' => 'cpt',
            'FROM'  => 'glpi_configs',
            'WHERE' => ['context' => 'plugin:grcmanager', 'name' => MigrationSnapshot::DATA_VERSION],
        ])->current()['cpt']);

        $export = DataBackup::export($this->dir, [self::RISKS]);
        $header = (new BackupFileReader($export['path']))->header();
        $this->assertSame('2.119.0', $header['data_version']);
        $this->assertSame(PLUGIN_GRCMANAGER_VERSION, $header['plugin_version']);

        MigrationSnapshot::forgetDataVersion();
        $this->assertSame(0, $DB->request([
            'COUNT' => 'cpt',
            'FROM'  => 'glpi_configs',
            'WHERE' => ['context' => MigrationSnapshot::CONFIG_CONTEXT],
        ])->current()['cpt']);
    }

    public function testRestoreComparesTheDataVersionOfTheFile(): void
    {
        mkdir($this->dir);
        // Données d'une version antérieure, écrites par le code de la version installée (mise à jour
        // non lancée) : refusé sans l'option.
        $old = $this->dir . '/old-data.jsonl.gz';
        $writer = new BackupFileWriter($old, [
            'plugin'         => 'grcmanager',
            'plugin_version' => PLUGIN_GRCMANAGER_VERSION,
            'data_version'   => '0.0.1',
        ]);
        $writer->beginTable(self::RISKS, DataBackup::MODE_REPLACE, ['id', 'title']);
        $writer->finish();
        $this->assertNotSame([], DataBackup::restore($old, false, [self::RISKS])['blocking']);

        // Version des données inconnue (migration échouée) : refusé aussi.
        $unknown = $this->dir . '/unknown-data.jsonl.gz';
        $writer = new BackupFileWriter($unknown, [
            'plugin'         => 'grcmanager',
            'plugin_version' => PLUGIN_GRCMANAGER_VERSION,
            'data_version'   => '',
        ]);
        $writer->beginTable(self::RISKS, DataBackup::MODE_REPLACE, ['id', 'title']);
        $writer->finish();
        $this->assertNotSame([], DataBackup::restore($unknown, false, [self::RISKS])['blocking']);

        // Données de la version installée, écrites par un code plus récent : accepté.
        $same = $this->dir . '/same-data.jsonl.gz';
        $writer = new BackupFileWriter($same, [
            'plugin'         => 'grcmanager',
            'plugin_version' => '99.0.0',
            'data_version'   => PLUGIN_GRCMANAGER_VERSION,
        ]);
        $writer->beginTable(self::RISKS, DataBackup::MODE_REPLACE, ['id', 'title']);
        $writer->finish();
        $this->assertSame([], DataBackup::restore($same, false, [self::RISKS])['blocking']);
    }

    public function testRestoreRecordsTheInstalledVersionAsDataVersion(): void
    {
        $this->addRisk('Restore records the version');
        $export = DataBackup::export($this->dir, [self::RISKS]);
        MigrationSnapshot::recordDataVersion('0.0.1');

        $this->assertTrue(DataBackup::restore($export['path'], true, [self::RISKS], true)['applied']);
        $this->assertSame(PLUGIN_GRCMANAGER_VERSION, MigrationSnapshot::dataVersion());
    }

    public function testListFilesGivesTheDataVersionOfEachFile(): void
    {
        MigrationSnapshot::recordDataVersion('2.119.0');
        $export = DataBackup::export($this->dir, [self::RISKS]);
        file_put_contents($this->dir . '/grcmanager-broken.jsonl.gz', 'not a backup');

        $files = [];
        foreach (DataBackup::listFiles($this->dir) as $file) {
            $files[$file['name']] = $file;
        }
        $this->assertCount(2, $files);
        $name = basename($export['path']);
        $this->assertTrue($files[$name]['readable']);
        $this->assertSame('2.119.0', $files[$name]['data_version']);
        $this->assertSame(PLUGIN_GRCMANAGER_VERSION, $files[$name]['plugin_version']);
        $this->assertSame($export['bytes'], $files[$name]['bytes']);
        $this->assertFalse($files['grcmanager-broken.jsonl.gz']['readable']);
        $this->assertNull($files['grcmanager-broken.jsonl.gz']['data_version']);
        $this->assertSame([], DataBackup::listFiles($this->dir . '/missing'));
    }

    public function testCoreRowsOfThePluginAreInTheExportScope(): void
    {
        $scope = DataBackup::coreScope();
        foreach (['glpi_configs', 'glpi_profilerights', 'glpi_logs', 'glpi_documents_items', 'glpi_rules'] as $table) {
            $this->assertArrayHasKey($table, $scope);
        }
        $this->assertSame(DataBackup::MODE_MERGE, $scope['glpi_logs']['mode']);
    }
}
