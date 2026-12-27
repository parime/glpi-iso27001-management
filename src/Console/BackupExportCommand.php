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
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Issue #1800 : export des données du plugin à la demande (le même export est fait d'office avant
 * la désinstallation). Commande trouvée par GLPI dans src/Console/ (fichier *Command.php), quand le
 * plugin est activé.
 */
final class BackupExportCommand extends AbstractCommand
{
    protected function configure(): void
    {
        parent::configure();

        $this->setName('plugins:grcmanager:backup:export');
        $this->setDescription(
            __('Export the plugin data to a file (also done automatically before uninstalling)', 'grcmanager')
        );
        $this->addOption(
            'dir',
            null,
            InputOption::VALUE_REQUIRED,
            __('Folder of the file (default: files/_plugins/grcmanager/backups)', 'grcmanager')
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $dir = $input->getOption('dir');
        $result = DataBackup::export(is_string($dir) && $dir !== '' ? $dir : null);
        $output->writeln(sprintf(
            __('Data exported: %1$d tables, %2$d rows, %3$s bytes in %4$s s.', 'grcmanager'),
            $result['tables'],
            $result['rows'],
            number_format($result['bytes'], 0, '.', ' '),
            $result['seconds']
        ));
        $output->writeln(sprintf(__('File: %s', 'grcmanager'), $result['path']));

        return 0;
    }
}
