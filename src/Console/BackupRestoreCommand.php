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
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Issue #1800 : restauration d'un export des données du plugin, après réinstallation. Simulation
 * par défaut : rien n'est écrit sans --apply.
 */
final class BackupRestoreCommand extends AbstractCommand
{
    protected function configure(): void
    {
        parent::configure();

        $this->setName('plugins:grcmanager:backup:restore');
        $this->setDescription(__('Restore a plugin data export (simulation unless --apply)', 'grcmanager'));
        $this->addArgument('file', InputArgument::REQUIRED, __('Export file (.jsonl.gz)', 'grcmanager'));
        $this->addOption(
            'apply',
            null,
            InputOption::VALUE_NONE,
            __('Write the data (without this option, only a simulation is made)', 'grcmanager')
        );
        $this->addOption(
            'allow-version-mismatch',
            null,
            InputOption::VALUE_NONE,
            __('Accept a file written by another version of the plugin', 'grcmanager')
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $apply = (bool) $input->getOption('apply');
        $report = DataBackup::restore(
            (string) $input->getArgument('file'),
            $apply,
            null,
            (bool) $input->getOption('allow-version-mismatch')
        );

        $table = new Table($output);
        $table->setHeaders([
            __('Table', 'grcmanager'),
            __('Mode', 'grcmanager'),
            __('Rows in the file', 'grcmanager'),
            __('Rows replaced', 'grcmanager'),
            __('Already there or id taken (skipped)', 'grcmanager'),
            __('Rows written', 'grcmanager'),
        ]);
        $written = 0;
        foreach ($report['tables'] as $name => $line) {
            $table->addRow([
                $name,
                $line['mode'] === DataBackup::MODE_MERGE
                    ? __('Add missing rows', 'grcmanager')
                    : __('Replace', 'grcmanager'),
                $line['rows'],
                $line['deleted'],
                $line['conflicts'],
                $line['inserted'],
            ]);
            $written += $line['inserted'];
        }
        $table->render();

        foreach ($report['warnings'] as $warning) {
            $output->writeln('<comment>' . sprintf(__('Warning: %s', 'grcmanager'), $warning) . '</comment>');
        }
        foreach ($report['blocking'] as $problem) {
            $output->writeln('<error>' . sprintf(__('Blocking problem: %s', 'grcmanager'), $problem) . '</error>');
        }
        if ($report['blocking'] !== []) {
            $output->writeln(__('Nothing was written.', 'grcmanager'));

            return 1;
        }
        if (!$report['applied']) {
            $output->writeln(
                __('Simulation only: nothing was written. Run again with --apply to write.', 'grcmanager')
            );

            return 0;
        }
        $output->writeln('<info>' . sprintf(__('Restore done: %d rows written.', 'grcmanager'), $written) . '</info>');

        return 0;
    }
}
