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

namespace GlpiPlugin\Grcmanager\Config\Block;

use Computer;
use Config;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConfigScanWatchSettings;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\ConfigurationCompliance;
use GlpiPlugin\Grcmanager\Services\Compliance\ConfigScanFolder;
use GlpiPlugin\Grcmanager\Services\Compliance\ConfigScanParser;
use Html;
use Session;

/**
 * Issue #933 : import automatique des résultats de conformité de configuration (OpenSCAP, Lynis)
 * depuis un dossier surveillé sous le dossier des fichiers de GLPI, par la tâche automatique
 * « configscanimport », désactivée par défaut. Voir : droit du plugin et lecture des ordinateurs ;
 * enregistrer le dossier : en plus, modification de la configuration de GLPI (chemin sur le serveur) ;
 * importer maintenant : modification du plugin.
 */
final class ConfigScanImportBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-configscan-watch';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        return 87;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_config_scan_import.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return ConfigurationCompliance::canView();
    }

    /** Régler un dossier du serveur : modification du plugin et de la configuration de GLPI. */
    public static function canEdit(): bool
    {
        return ConfigurationCompliance::canManage() && (bool) Session::haveRight(Config::$rightname, UPDATE);
    }

    public static function data(): array
    {
        $last = ConfigScanWatchSettings::lastRun();
        $relative = ConfigScanWatchSettings::relativeDir();

        return [
            'config_scan_watch' => [
                'relative'     => $relative,
                'default'      => ConfigScanFolder::DEFAULT_RELATIVE,
                'enabled'      => ConfigScanWatchSettings::isEnabled(),
                'found'        => $relative !== '' && ConfigScanWatchSettings::directory() !== null,
                'extensions'   => implode(', ', array_map(
                    static fn (string $ext): string => '.' . $ext,
                    ConfigScanParser::EXTENSIONS
                )),
                'max_files'    => ConfigScanFolder::MAX_FILES,
                'can_edit'     => self::canEdit(),
                'can_run'      => ConfigurationCompliance::canManage() && $relative !== '',
                'last_date'    => $last['date'] !== '' ? (string) Html::convDateTime($last['date']) : '',
                'last'         => $last,
                'last_error'   => ConfigurationCompliance::folderErrorMessage($last['error']),
                'page_url'     => ConfigurationCompliance::getSearchURL(),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (isset($_POST['save_configscan_watch'])) {
            Session::checkRight(ConfigurationCompliance::RIGHTNAME, UPDATE);
            Session::checkRight(Computer::$rightname, READ);
            Session::checkRight(Config::$rightname, UPDATE);
            self::save();
            MovedSettings::redirect(self::ANCHOR);

            return true;
        }
        if (isset($_POST['run_configscan_watch'])) {
            Session::checkRight(ConfigurationCompliance::RIGHTNAME, UPDATE);
            Session::checkRight(Computer::$rightname, READ);
            self::run();
            MovedSettings::redirect(self::ANCHOR);

            return true;
        }

        return false;
    }

    private static function save(): void
    {
        $saved = ConfigScanWatchSettings::save(
            (string) ($_POST['configscan_watch_dir'] ?? ''),
            !empty($_POST['configscan_watch_enabled'])
        );
        if (!$saved['saved']) {
            Session::addMessageAfterRedirect(htmlescape(match ($saved['error']) {
                'empty'  => __('Set the watched folder before enabling the automatic import.', 'grcmanager'),
                'create' => __(
                    'Not saved: the folder could not be created under the GLPI files folder. Check the rights of '
                        . 'the web server.',
                    'grcmanager'
                ),
                default  => __(
                    'Not saved: give a folder relative to the GLPI files folder, made of simple names (letters, '
                        . 'digits, dot, dash, underscore) separated by /, without "..".',
                    'grcmanager'
                ),
            }), false, ERROR);

            return;
        }
        if ($saved['changes'] !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $saved['changes']]);
        }
        ConfigurationCompliance::syncCronState(ConfigScanWatchSettings::isEnabled());
        Session::addMessageAfterRedirect(htmlescape(__('Watched folder settings saved.', 'grcmanager')));
    }

    private static function run(): void
    {
        $run = ConfigurationCompliance::importFolder();
        if ($run['error'] !== '' && $run['files'] === 0) {
            Session::addMessageAfterRedirect(
                htmlescape(ConfigurationCompliance::folderErrorMessage($run['error'])),
                false,
                ERROR
            );

            return;
        }
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('%1$d file(s) read: %2$d scan result(s) imported, %3$d file(s) rejected.', 'grcmanager'),
            $run['files'],
            $run['reports'],
            $run['rejected']
        )), false, $run['rejected'] > 0 || $run['error'] !== '' ? WARNING : INFO);
        if ($run['error'] !== '') {
            Session::addMessageAfterRedirect(
                htmlescape(ConfigurationCompliance::folderErrorMessage($run['error'])),
                false,
                WARNING
            );
        }
    }
}
