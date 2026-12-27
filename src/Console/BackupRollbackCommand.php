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
use GlpiPlugin\Grcmanager\Install\MigrationSnapshot;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Issue #1800 : retour arrière sur la copie des tables faite avant la dernière migration.
 * Simulation par défaut : rien n'est modifié sans --apply. Disponible tant que le plugin est
 * activé ; s'il ne s'active plus, la procédure SQL de docs/DATA_BACKUP.md fait la même chose.
 */
final class BackupRollbackCommand extends AbstractCommand
{
    protected function configure(): void
    {
        parent::configure();

        $this->setName('plugins:grcmanager:backup:rollback');
        $this->setDescription(__(
            'Put the plugin tables back as they were before the last migration (simulation unless --apply)',
            'grcmanager'
        ));
        $this->addOption(
            'apply',
            null,
            InputOption::VALUE_NONE,
            __('Write the data (without this option, only a simulation is made)', 'grcmanager')
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $report = MigrationSnapshot::rollbackTables((bool) $input->getOption('apply'));
        $state = $report['state'] ?? [];
        $unknown = __('unknown', 'grcmanager');
        $from = (string) ($state['from_version'] ?? '') !== '' ? (string) $state['from_version'] : $unknown;
        $output->writeln(sprintf(
            __('Copy made on %1$s, before the migration from version %2$s to %3$s (state: %4$s).', 'grcmanager'),
            (string) ($state['date_creation'] ?? $unknown),
            $from,
            (string) ($state['to_version'] ?? $unknown),
            (string) ($state['status'] ?? $unknown)
        ));

        $table = new Table($output);
        $table->setHeaders([__('Table', 'grcmanager'), __('Rows in the copy', 'grcmanager')]);
        foreach ($report['restore'] as $name => $rows) {
            $table->addRow([$name, $rows]);
        }
        $table->render();
        if ($report['drop'] !== []) {
            $output->writeln(sprintf(
                __('Tables created since the copy, to delete: %s', 'grcmanager'),
                implode(', ', $report['drop'])
            ));
        }
        if (!$report['applied']) {
            $output->writeln(
                __('Simulation only: nothing was written. Run again with --apply to write.', 'grcmanager')
            );

            return 0;
        }
        $output->writeln('<info>' . sprintf(
            __(
                'Rollback done. GLPI now asks to update the plugin: update it, or put back the files of version %s.',
                'grcmanager'
            ),
            $from
        ) . '</info>');

        return 0;
    }
}
