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

namespace GlpiPlugin\Grcmanager\Console;

use Glpi\Console\AbstractCommand;
use GlpiPlugin\Grcmanager\Install\DataBackup;
use GlpiPlugin\Grcmanager\Install\MigrationSnapshot;
use GlpiPlugin\Grcmanager\Services\DataBackup\SnapshotPolicy;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Issue #1860 : sauvegardes disponibles, avec la version de leurs données. Lecture seule : la
 * commande n'écrit rien. Les fichiers d'export du dossier des sauvegardes, puis la copie des tables
 * faite avant la dernière migration (version des données copiées, et version cible de la migration).
 */
final class BackupListCommand extends AbstractCommand
{
    protected function configure(): void
    {
        parent::configure();

        $this->setName('plugins:grcmanager:backup:list');
        $this->setDescription(__('List the plugin data backups and the version of their data', 'grcmanager'));
        $this->addOption(
            'dir',
            null,
            InputOption::VALUE_REQUIRED,
            __('Folder of the file (default: files/_plugins/grcmanager/backups)', 'grcmanager')
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $unknown = __('unknown', 'grcmanager');
        $dir = $input->getOption('dir');
        $output->writeln(sprintf(
            __('Version of the installed data: %s', 'grcmanager'),
            MigrationSnapshot::dataVersion() ?? $unknown
        ));

        $table = new Table($output);
        $table->setHeaders([
            __('Backup', 'grcmanager'),
            __('Date', 'grcmanager'),
            __('Data version', 'grcmanager'),
            __('Before the update to', 'grcmanager'),
            __('State', 'grcmanager'),
        ]);
        $count = 0;
        foreach (DataBackup::listFiles(is_string($dir) && $dir !== '' ? $dir : null) as $file) {
            $table->addRow([
                $file['name'],
                $file['created_at'],
                $file['data_version'] ?? $unknown,
                '',
                $file['readable'] ? __('Export file', 'grcmanager') : __('Unreadable file', 'grcmanager'),
            ]);
            $count++;
        }
        $state = MigrationSnapshot::state();
        if ($state !== null && (int) ($state['table_count'] ?? 0) > 0) {
            $from = (string) ($state['from_version'] ?? '');
            $table->addRow([
                sprintf(
                    __('Copy of the tables before the migration (%1$d tables, %2$d rows)', 'grcmanager'),
                    (int) ($state['table_count'] ?? 0),
                    (int) ($state['row_count'] ?? 0)
                ),
                (string) ($state['date_creation'] ?? ''),
                $from !== '' ? $from : $unknown,
                (string) ($state['to_version'] ?? ''),
                self::stateLabel((string) ($state['status'] ?? '')),
            ]);
            $count++;
        }
        if ($count === 0) {
            $output->writeln(__('No backup is available.', 'grcmanager'));

            return 0;
        }
        $table->render();

        return 0;
    }

    private static function stateLabel(string $status): string
    {
        return match ($status) {
            SnapshotPolicy::STATUS_RUNNING     => __('Migration in progress or failed', 'grcmanager'),
            SnapshotPolicy::STATUS_DONE        => __('Migration finished', 'grcmanager'),
            SnapshotPolicy::STATUS_ROLLED_BACK => __('Tables put back as in the copy', 'grcmanager'),
            default                            => __('unknown', 'grcmanager'),
        };
    }
}
