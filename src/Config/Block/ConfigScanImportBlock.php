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
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Compliance\ConfigScanFolder;
use GlpiPlugin\Grcmanager\Services\Compliance\ConfigScanParser;
use Html;
use Session;

/**
 * Issue #933 : import automatique des résultats de conformité de configuration (OpenSCAP, Lynis)
 * depuis un dossier surveillé sous le dossier des fichiers de GLPI, par la tâche automatique
 * « configscanimport », désactivée par défaut. Voir : droit du plugin et lecture des ordinateurs ;
 * enregistrer le dossier : en plus, modification de la configuration de GLPI (chemin sur le serveur).
 * Le bouton « Importer le dossier maintenant » est sur la page d'exploitation (réglages seulement ici).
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
        return ConfigScanWatchSettings::canView();
    }

    public static function canEdit(): bool
    {
        return ConfigScanWatchSettings::canEdit();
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
                'task_label'   => ConfigurationCompliance::cronInfo(ConfigurationCompliance::CRON_NAME)['description'] ?? '',
                'found'        => $relative !== '' && ConfigScanWatchSettings::directory() !== null,
                'extensions'   => implode(', ', array_map(
                    static fn (string $ext): string => '.' . $ext,
                    ConfigScanParser::EXTENSIONS
                )),
                'max_files'    => ConfigScanFolder::MAX_FILES,
                'can_edit'     => self::canEdit(),
                'last_date'    => $last['date'] !== '' ? (string) Html::convDateTime($last['date']) : '',
                'last'         => $last,
                'last_error'   => ConfigScanWatchSettings::folderErrorMessage($last['error']),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_configscan_watch'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        Session::checkRight(Computer::$rightname, READ);
        Session::checkRight(Config::$rightname, UPDATE);
        self::save();
        MovedSettings::redirect(self::ANCHOR);

        return true;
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
        ConfigScanWatchSettings::syncCronState(ConfigScanWatchSettings::isEnabled());
        Session::addMessageAfterRedirect(htmlescape(__('Watched folder settings saved.', 'grcmanager')));
    }
}
