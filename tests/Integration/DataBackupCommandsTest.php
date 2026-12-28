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

use GlpiPlugin\Grcmanager\Console\BackupExportCommand;
use GlpiPlugin\Grcmanager\Console\BackupListCommand;
use GlpiPlugin\Grcmanager\Console\BackupRestoreCommand;
use GlpiPlugin\Grcmanager\Install\DataBackup;
use GlpiPlugin\Grcmanager\Install\MigrationSnapshot;
use GlpiPlugin\Grcmanager\Services\DataBackup\BackupFileWriter;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Issue #1800 : commandes console d'export et de restauration (simulation, écriture, refus).
 * Dans la transaction du test ; les libellés affichés ne sont pas vérifiés (traduits).
 */
final class DataBackupCommandsTest extends GrcmanagerIntegrationTestCase
{
    private const RISKS = 'glpi_plugin_grcmanager_risks';

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = GLPI_TMP_DIR . '/grc-backup-cmd-' . bin2hex(random_bytes(4));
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

    private function riskCount(string $title): int
    {
        global $DB;

        return (int) $DB->request([
            'COUNT' => 'cpt',
            'FROM'  => self::RISKS,
            'WHERE' => ['title' => $title],
        ])->current()['cpt'];
    }

    public function testExportCommandWritesTheFileInTheGivenFolder(): void
    {
        $tester = new CommandTester(new BackupExportCommand());
        $tester->execute(['--dir' => $this->dir]);

        $this->assertSame(0, $tester->getStatusCode());
        $files = glob($this->dir . '/*.jsonl.gz') ?: [];
        $this->assertCount(1, $files);
        $this->assertStringContainsString($files[0], $tester->getDisplay());
    }

    public function testListCommandShowsEachFileWithTheVersionOfItsData(): void
    {
        MigrationSnapshot::recordDataVersion('2.119.0');
        $export = DataBackup::export($this->dir, [self::RISKS]);

        $tester = new CommandTester(new BackupListCommand());
        $tester->execute(['--dir' => $this->dir]);
        $this->assertSame(0, $tester->getStatusCode());
        $display = $tester->getDisplay();
        $this->assertStringContainsString(basename($export['path']), $display);
        $this->assertStringContainsString('2.119.0', $display);

        // Dossier vide : la commande ne signale aucune erreur.
        $empty = new CommandTester(new BackupListCommand());
        $empty->execute(['--dir' => $this->dir . '/missing']);
        $this->assertSame(0, $empty->getStatusCode());
    }

    public function testRestoreCommandSimulatesFirstThenWrites(): void
    {
        global $DB;

        $DB->insert(self::RISKS, ['title' => 'Command restore test', 'date_creation' => '2026-01-01 00:00:00']);
        $export = DataBackup::export($this->dir, [self::RISKS]);
        $DB->delete(self::RISKS, ['title' => 'Command restore test']);

        $simulation = new CommandTester(new BackupRestoreCommand());
        $simulation->execute(['file' => $export['path']]);
        $this->assertSame(0, $simulation->getStatusCode());
        $this->assertStringContainsString(self::RISKS, $simulation->getDisplay());
        $this->assertSame(0, $this->riskCount('Command restore test'), 'The simulation must not write anything');

        $restore = new CommandTester(new BackupRestoreCommand());
        $restore->execute(['file' => $export['path'], '--apply' => true]);
        $this->assertSame(0, $restore->getStatusCode());
        $this->assertSame(1, $this->riskCount('Command restore test'));
    }

    public function testRestoreCommandStopsOnABlockingProblemUnlessTheVersionIsAccepted(): void
    {
        $path = $this->dir . '/old.jsonl.gz';
        mkdir($this->dir);
        $writer = new BackupFileWriter($path, ['plugin' => 'grcmanager', 'plugin_version' => '0.0.1']);
        $writer->beginTable(self::RISKS, DataBackup::MODE_REPLACE, ['id', 'title']);
        $writer->finish();

        $refused = new CommandTester(new BackupRestoreCommand());
        $refused->execute(['file' => $path, '--apply' => true]);
        $this->assertSame(1, $refused->getStatusCode());

        $accepted = new CommandTester(new BackupRestoreCommand());
        $accepted->execute(['file' => $path, '--allow-version-mismatch' => true]);
        $this->assertSame(0, $accepted->getStatusCode());
    }
}
