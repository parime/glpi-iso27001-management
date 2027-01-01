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
use GlpiPlugin\Grcmanager\BackupCoverage;
use GlpiPlugin\Grcmanager\Config\BackupWatchSettings;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Services\Backup\BackupCoverageRules;
use GlpiPlugin\Grcmanager\Services\Compliance\ConfigScanFolder;
use Html;
use Session;

/**
 * Issue #1452 : import planifié des exports de sauvegarde (CSV) depuis un dossier surveillé sous le
 * dossier des fichiers de GLPI, par l'action automatique « backupcoverageimport », désactivée par
 * défaut. L'entité et l'outil des lignes importées sont fixés ici par l'administrateur, jamais par le
 * fichier. Voir : droits de la page de couverture des sauvegardes ; enregistrer : en plus,
 * modification de la rubrique Sécurité du parc (comme le connecteur Veeam) et de la configuration de
 * GLPI (chemin sur le serveur). Le bouton « Importer le dossier maintenant » est sur la page de
 * couverture des sauvegardes.
 */
final class BackupWatchBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-backup-watch';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        // Juste après le connecteur Veeam (60).
        return 61;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_backup_watch.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return BackupWatchSettings::canView();
    }

    public static function canEdit(): bool
    {
        return BackupWatchSettings::canEdit();
    }

    public static function data(): array
    {
        $last = BackupWatchSettings::lastRun();
        $relative = BackupWatchSettings::relativeDir();
        $entity = BackupWatchSettings::entityId();

        return [
            'backup_watch' => [
                'relative'     => $relative,
                'default'      => BackupWatchSettings::DEFAULT_RELATIVE,
                'enabled'      => BackupWatchSettings::isEnabled(),
                'task_label'   => BackupCoverage::cronInfo(BackupCoverage::CRON_NAME)['description'] ?? '',
                'found'        => $relative !== '' && BackupWatchSettings::directory() !== null,
                'entity'       => max(0, $entity),
                'entity_set'   => $entity >= 0,
                'source'       => BackupWatchSettings::source(),
                'sources'      => BackupCoverage::sourceLabels(),
                'extensions'   => implode(', ', array_map(
                    static fn (string $ext): string => '.' . $ext,
                    BackupWatchSettings::EXTENSIONS
                )),
                'max_files'    => ConfigScanFolder::MAX_FILES,
                'max_mb'       => intdiv(BackupCoverageRules::MAX_BYTES, 1024 * 1024),
                'can_edit'     => self::canEdit(),
                'last_date'    => $last['date'] !== '' ? (string) Html::convDateTime($last['date']) : '',
                'last'         => $last,
                'last_error'   => BackupWatchSettings::folderErrorMessage($last['error']),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_backup_watch'])) {
            return false;
        }
        Session::checkRight(BackupCoverage::RIGHTNAME, UPDATE);
        Session::checkRight(Computer::$rightname, READ);
        Session::checkRight(Config::$rightname, UPDATE);
        self::save();
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }

    private static function save(): void
    {
        $saved = BackupWatchSettings::save(
            (string) ($_POST['backup_watch_dir'] ?? ''),
            !empty($_POST['backup_watch_enabled']),
            (int) ($_POST['backup_watch_entities_id'] ?? -1),
            (string) ($_POST['backup_watch_source'] ?? '')
        );
        if (!$saved['saved']) {
            Session::addMessageAfterRedirect(htmlescape(match ($saved['error']) {
                'empty'  => __('Set the watched folder before enabling the automatic import.', 'grcmanager'),
                'create' => __(
                    'Not saved: the folder could not be created under the GLPI files folder. Check the rights of '
                        . 'the web server.',
                    'grcmanager'
                ),
                'entity' => __('Not saved: choose an entity you have access to.', 'grcmanager'),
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
        BackupWatchSettings::syncCronState(BackupWatchSettings::isEnabled());
        Session::addMessageAfterRedirect(htmlescape(__('Watched folder settings saved.', 'grcmanager')));
    }
}
