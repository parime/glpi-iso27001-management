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

namespace GlpiPlugin\Grcmanager\Config;

use Computer;
use Config;
use CronTask;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Compliance\ConfigScanFolder;
use Session;

/**
 * Issue #933 : réglages de l'import automatique depuis un dossier surveillé (contexte
 * plugin:grcmanager, supprimés à la désinstallation avec les autres réglages du plugin), droits du
 * réglage, messages d'un passage et état de l'action automatique « configscanimport ». La page de
 * configuration n'utilise que cette classe, jamais l'écran d'exploitation.
 */
final class ConfigScanWatchSettings
{
    public const CONTEXT = 'plugin:grcmanager';
    /** Dossier surveillé, relatif à GLPI_VAR_DIR (vide : aucun). */
    public const DIR_KEY = 'configscan_watch_dir';
    /** Import automatique activé (désactivé par défaut). */
    public const ENABLED_KEY = 'configscan_watch_enabled';
    /** Bilan du dernier passage (JSON : date, fichiers, résultats, erreur). */
    public const LAST_RUN_KEY = 'configscan_watch_last';
    /** Action automatique d'import (déclarée par la conformité de configuration). */
    public const CRON_NAME = 'configscanimport';

    /** Voir le réglage : mêmes droits que la conformité de configuration. */
    public static function canView(): bool
    {
        return (bool) Session::haveRight(Installer::RIGHT_NAME, READ) && (bool) Computer::canView();
    }

    /** Régler un dossier du serveur : modification du plugin et de la configuration de GLPI. */
    public static function canEdit(): bool
    {
        return self::canView() && (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE)
            && (bool) Session::haveRight(Config::$rightname, UPDATE);
    }


    public static function base(): string
    {
        return defined('GLPI_VAR_DIR') ? (string) GLPI_VAR_DIR : '';
    }

    public static function relativeDir(): string
    {
        return (string) (self::values()[self::DIR_KEY] ?? '');
    }

    public static function isEnabled(): bool
    {
        return (string) (self::values()[self::ENABLED_KEY] ?? '0') === '1';
    }

    /** Chemin réel du dossier surveillé, null s'il n'est pas réglé, absent ou hors de GLPI_VAR_DIR. */
    public static function directory(): ?string
    {
        $relative = self::relativeDir();

        return $relative === '' ? null : ConfigScanFolder::resolve(self::base(), $relative);
    }

    /**
     * Enregistre le dossier et l'interrupteur. Le dossier est créé s'il manque.
     *
     * @return array{saved: bool, error: string, changes: array<string, mixed>}
     */
    public static function save(string $relative, bool $enabled): array
    {
        $normalized = ConfigScanFolder::normalize($relative);
        if ($normalized === null) {
            return ['saved' => false, 'error' => 'path', 'changes' => []];
        }
        if ($normalized === '' && $enabled) {
            return ['saved' => false, 'error' => 'empty', 'changes' => []];
        }
        if ($normalized !== '' && ConfigScanFolder::ensure(self::base(), $normalized) === null) {
            return ['saved' => false, 'error' => 'create', 'changes' => []];
        }
        $before = [self::DIR_KEY => self::relativeDir(), self::ENABLED_KEY => self::isEnabled() ? '1' : '0'];
        $after = [self::DIR_KEY => $normalized, self::ENABLED_KEY => $enabled ? '1' : '0'];
        Config::setConfigurationValues(self::CONTEXT, $after);

        return ['saved' => true, 'error' => '', 'changes' => array_diff_assoc($after, $before)];
    }

    /**
     * @return array{date: string, files: int, reports: int, rejected: int, error: string}
     */
    public static function lastRun(): array
    {
        $decoded = json_decode((string) (self::values()[self::LAST_RUN_KEY] ?? ''), true);
        $decoded = is_array($decoded) ? $decoded : [];

        return [
            'date'     => (string) ($decoded['date'] ?? ''),
            'files'    => (int) ($decoded['files'] ?? 0),
            'reports'  => (int) ($decoded['reports'] ?? 0),
            'rejected' => (int) ($decoded['rejected'] ?? 0),
            'error'    => (string) ($decoded['error'] ?? ''),
        ];
    }

    /**
     * @param array{date: string, files: int, reports: int, rejected: int, error: string} $run
     */
    public static function saveLastRun(array $run): void
    {
        Config::setConfigurationValues(self::CONTEXT, [self::LAST_RUN_KEY => json_encode($run)]);
    }

    /**
     * Message d'un passage de l'import automatique ('' sans erreur).
     */
    public static function folderErrorMessage(string $error): string
    {
        return match ($error) {
            'not_configured' => __('No watched folder is set.', 'grcmanager'),
            'folder'         => __(
                'The watched folder cannot be found or created under the GLPI files folder.',
                'grcmanager'
            ),
            'move'           => __(
                'A file could not be moved to the imported or rejected folder: check the rights of the web server '
                    . 'on the watched folder.',
                'grcmanager'
            ),
            default          => '',
        };
    }

    /** Libellé de l'action automatique, dans la liste de GLPI comme dans les réglages. */
    public static function taskLabel(): string
    {
        return __('Configuration compliance: imports the scan results dropped in the watched folder', 'grcmanager');
    }

    /** L'action automatique suit l'interrupteur (désactivée par défaut). */
    public static function syncCronState(bool $enabled): void
    {
        $task = new CronTask();
        if ($task->getFromDBByCrit(['name' => self::CRON_NAME])) {
            $state = $enabled ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE;
            $current = (int) $task->fields['state'];
            if ($current !== $state && !($enabled && $current === CronTask::STATE_RUNNING)) {
                $task->update(['id' => $task->getID(), 'state' => $state]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function values(): array
    {
        return Config::getConfigurationValues(self::CONTEXT, [self::DIR_KEY, self::ENABLED_KEY, self::LAST_RUN_KEY]);
    }
}
