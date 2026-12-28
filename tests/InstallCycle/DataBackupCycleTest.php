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

namespace GlpiPlugin\Grcmanager\Tests\InstallCycle;

use GlpiPlugin\Grcmanager\Console\BackupRollbackCommand;
use GlpiPlugin\Grcmanager\Install\DataBackup;
use GlpiPlugin\Grcmanager\Install\MigrationSnapshot;
use GlpiPlugin\Grcmanager\Install\UninstallBackup;
use GlpiPlugin\Grcmanager\Services\DataBackup\SnapshotPolicy;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Issue #1800 : copie des tables avant migration (gardée après un échec, retour arrière), refus de
 * désinstaller sans export, désinstallation puis restauration de l'export après réinstallation.
 *
 * Suite « install-cycle » : hors transaction, les copies de tables sont des ordres de structure.
 */
final class DataBackupCycleTest extends TestCase
{
    private const RISKS = 'glpi_plugin_grcmanager_risks';

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 2) . '/hook.php';
    }

    private static function addRisk(string $title): void
    {
        global $DB;

        $DB->insert(self::RISKS, ['title' => $title, 'date_creation' => '2026-01-01 00:00:00']);
    }

    private static function rowCount(string $table, array $where = []): int
    {
        global $DB;

        $criteria = ['COUNT' => 'cpt', 'FROM' => $table];
        if ($where !== []) {
            $criteria['WHERE'] = $where;
        }

        return (int) $DB->request($criteria)->current()['cpt'];
    }

    public function testCopyBeforeMigrationIsKeptAfterAFailureAndCanBeRolledBack(): void
    {
        global $DB;

        // Dernière migration réussie : la suivante remplace la copie.
        MigrationSnapshot::markMigrationTablesDone(PLUGIN_GRCMANAGER_VERSION);
        self::addRisk('Before the copy');
        $tables = DataBackup::pluginTables();
        $risks = self::rowCount(self::RISKS);

        $first = MigrationSnapshot::beforeMigrationTables(PLUGIN_GRCMANAGER_VERSION);
        $this->assertSame(SnapshotPolicy::ACTION_CREATE, $first['action']);
        // Structure notée pour chaque table, contenu copié pour les tables non vides seulement.
        $this->assertSame(count($tables), $first['tables']);
        $this->assertGreaterThan(0, $first['copied']);
        $this->assertLessThanOrEqual(count($tables), $first['copied']);
        $this->assertCount($first['copied'], MigrationSnapshot::copyTables());
        $this->assertSame($risks, self::rowCount(SnapshotPolicy::copyName(self::RISKS)));
        $this->assertSame(SnapshotPolicy::STATUS_RUNNING, MigrationSnapshot::state()['status'] ?? null);

        // La migration a échoué (l'état reste « running ») et a laissé des données : le nouvel essai
        // garde la copie d'avant l'échec.
        self::addRisk('Written by the failed migration');
        $retry = MigrationSnapshot::beforeMigrationTables(PLUGIN_GRCMANAGER_VERSION);
        $this->assertSame(SnapshotPolicy::ACTION_KEEP, $retry['action']);
        $this->assertSame($risks, self::rowCount(SnapshotPolicy::copyName(self::RISKS)));

        $simulation = MigrationSnapshot::rollbackTables(false, false);
        $this->assertFalse($simulation['applied']);
        $this->assertSame($risks, $simulation['restore'][self::RISKS]);
        $this->assertSame($risks + 1, self::rowCount(self::RISKS), 'The simulation must not write anything');

        // Même chose par la commande console : simulation, puis écriture.
        $command = new CommandTester(new BackupRollbackCommand());
        $command->execute([]);
        $this->assertSame(0, $command->getStatusCode());
        $this->assertStringContainsString(self::RISKS, $command->getDisplay());
        $this->assertSame($risks + 1, self::rowCount(self::RISKS), 'The simulation must not write anything');

        $pluginState = $DB->request([
            'SELECT' => ['state'],
            'FROM'   => 'glpi_plugins',
            'WHERE'  => ['directory' => 'grcmanager'],
        ])->current()['state'] ?? null;
        $command = new CommandTester(new BackupRollbackCommand());
        $command->execute(['--apply' => true]);
        $this->assertSame(0, $command->getStatusCode());
        // La commande passe le plugin « à mettre à jour » : état d'origine remis pour la suite.
        if ($pluginState !== null) {
            $DB->update('glpi_plugins', ['state' => $pluginState], ['directory' => 'grcmanager']);
        }
        $DB->clearSchemaCache();
        $this->assertSame($risks, self::rowCount(self::RISKS));
        $this->assertSame(0, self::rowCount(self::RISKS, ['title' => 'Written by the failed migration']));
        $this->assertSame($tables, DataBackup::pluginTables());
        // Issue #1860 : données revenues à la version d'avant la migration, notée comme telle ; la
        // migration suivante en part et remplace la copie.
        $state = MigrationSnapshot::state();
        $this->assertSame(SnapshotPolicy::STATUS_ROLLED_BACK, $state['status'] ?? null);
        $from = (string) ($state['from_version'] ?? '');
        $this->assertSame($from !== '' ? $from : null, MigrationSnapshot::dataVersion());
        MigrationSnapshot::recordDataVersion('2.119.0');
        $next = MigrationSnapshot::beforeMigrationTables(PLUGIN_GRCMANAGER_VERSION);
        $this->assertSame(SnapshotPolicy::ACTION_CREATE, $next['action']);
        $this->assertSame('2.119.0', MigrationSnapshot::state()['from_version'] ?? null);
        $this->assertNull(MigrationSnapshot::dataVersion(), 'Unknown while the migration runs');

        // Nouvel essai réussi : la copie pourra être remplacée à la migration suivante.
        MigrationSnapshot::markMigrationTablesDone(PLUGIN_GRCMANAGER_VERSION);
        $this->assertSame(SnapshotPolicy::STATUS_DONE, MigrationSnapshot::state()['status'] ?? null);
        MigrationSnapshot::recordDataVersion(PLUGIN_GRCMANAGER_VERSION);
    }

    public function testUninstallIsRefusedWhenTheExportFails(): void
    {
        $tables = DataBackup::pluginTables();
        $file = tempnam(GLPI_TMP_DIR, 'grc');
        $this->assertIsString($file);
        try {
            UninstallBackup::exportOrRefuse($file . '/backups');
            $this->fail('The uninstallation must be refused when the export fails');
        } catch (RuntimeException $e) {
            $this->assertNotSame('', $e->getMessage());
        } finally {
            unlink($file);
        }
        $this->assertSame($tables, DataBackup::pluginTables());
    }

    public function testUninstallExportsTheDataAndTheExportIsRestoredAfterReinstalling(): void
    {
        global $DB;

        self::addRisk('Kept through uninstall');
        $risks = self::rowCount(self::RISKS);
        $configs = self::rowCount('glpi_configs', ['context' => 'plugin:grcmanager']);
        $before = glob(DataBackup::directory() . '/*.jsonl.gz') ?: [];

        $this->assertTrue(plugin_grcmanager_uninstall());
        $files = array_values(array_diff(glob(DataBackup::directory() . '/*.jsonl.gz') ?: [], $before));
        $this->assertCount(1, $files, 'One export file written by the uninstallation');
        $this->assertSame([], MigrationSnapshot::copyTables(), 'Copies removed with the plugin');
        // Issue #1860 : version des données retirée avec le plugin, notée de nouveau à l'installation.
        $this->assertSame(0, self::rowCount('glpi_configs', ['context' => MigrationSnapshot::CONFIG_CONTEXT]));

        $DB->clearSchemaCache();
        $this->assertTrue(plugin_grcmanager_install());
        $this->assertSame(PLUGIN_GRCMANAGER_VERSION, MigrationSnapshot::dataVersion());
        $this->assertSame(0, self::rowCount(self::RISKS, ['title' => 'Kept through uninstall']));

        $simulation = DataBackup::restore($files[0], false);
        $this->assertSame([], $simulation['blocking']);
        $this->assertFalse($simulation['applied']);
        $this->assertSame(0, self::rowCount(self::RISKS, ['title' => 'Kept through uninstall']));

        $restore = DataBackup::restore($files[0], true);
        $this->assertTrue($restore['applied']);
        $this->assertSame($risks, self::rowCount(self::RISKS));
        $this->assertSame(1, self::rowCount(self::RISKS, ['title' => 'Kept through uninstall']));
        $this->assertSame($configs, self::rowCount('glpi_configs', ['context' => 'plugin:grcmanager']));

        unlink($files[0]);
    }
}
