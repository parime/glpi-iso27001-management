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

use Config;
use CronTask;
use Entity;
use GlpiPlugin\Grcmanager\BackupCoverage;
use GlpiPlugin\Grcmanager\Services\Backup\BackupCoverageRules;
use GlpiPlugin\Grcmanager\Services\Compliance\ConfigScanFolder;
use Session;

/**
 * Issue #1452 : import planifié des exports de sauvegarde depuis un dossier surveillé (sur le modèle
 * de #933). Réglages dans le contexte plugin:grcmanager (supprimés à la désinstallation avec les
 * autres réglages du plugin) : dossier sous GLPI_VAR_DIR, interrupteur, entité et outil de
 * sauvegarde des lignes importées (fixés par l'administrateur, jamais par le fichier), bilan du
 * dernier passage, état de l'action automatique « backupcoverageimport ».
 */
final class BackupWatchSettings
{
    public const CONTEXT = 'plugin:grcmanager';
    /** Dossier surveillé, relatif à GLPI_VAR_DIR (vide : aucun). */
    public const DIR_KEY = 'backup_watch_dir';
    /** Import automatique activé (désactivé par défaut). */
    public const ENABLED_KEY = 'backup_watch_enabled';
    /** Entité des lignes importées. */
    public const ENTITY_KEY = 'backup_watch_entity';
    /** Outil de sauvegarde des lignes importées (BackupCoverageRules::SOURCES). */
    public const SOURCE_KEY = 'backup_watch_source';
    /** Bilan du dernier passage (JSON : date, fichiers, machines, rejetés, erreur). */
    public const LAST_RUN_KEY = 'backup_watch_last';

    /** Dossier proposé par défaut, sous GLPI_VAR_DIR. */
    public const DEFAULT_RELATIVE = '_plugins/grcmanager/backups';

    /** Extensions lues dans le dossier. */
    public const EXTENSIONS = ['csv', 'txt'];

    /** Voir le réglage : mêmes droits que la page de couverture des sauvegardes. */
    public static function canView(): bool
    {
        return BackupCoverage::canView();
    }

    /**
     * Régler un dossier du serveur : modification de la couverture des sauvegardes (rubrique des
     * actifs) et de la configuration de GLPI.
     */
    public static function canEdit(): bool
    {
        return self::canView() && (bool) Session::haveRight(BackupCoverage::RIGHTNAME, UPDATE)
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

    /** Entité des lignes importées, -1 si elle n'est pas réglée. */
    public static function entityId(): int
    {
        $value = (string) (self::values()[self::ENTITY_KEY] ?? '');

        return preg_match('/^\d+$/', $value) === 1 ? (int) $value : -1;
    }

    public static function source(): string
    {
        return BackupCoverageRules::normalizeSource(self::values()[self::SOURCE_KEY] ?? 'other');
    }

    /** Chemin réel du dossier surveillé, null s'il n'est pas réglé, absent ou hors de GLPI_VAR_DIR. */
    public static function directory(): ?string
    {
        $relative = self::relativeDir();

        return $relative === '' ? null : ConfigScanFolder::resolve(self::base(), $relative);
    }

    /**
     * Enregistre le dossier, l'interrupteur, l'entité et l'outil. Le dossier est créé s'il manque.
     * L'entité doit exister et faire partie des entités de l'utilisateur qui enregistre.
     *
     * @return array{saved: bool, error: string, changes: array<string, mixed>}
     */
    public static function save(string $relative, bool $enabled, int $entityId, string $source): array
    {
        $normalized = ConfigScanFolder::normalize($relative);
        if ($normalized === null) {
            return ['saved' => false, 'error' => 'path', 'changes' => []];
        }
        if ($normalized === '' && $enabled) {
            return ['saved' => false, 'error' => 'empty', 'changes' => []];
        }
        if ($entityId < 0 || !(new Entity())->getFromDB($entityId) || !Session::haveAccessToEntity($entityId)) {
            return ['saved' => false, 'error' => 'entity', 'changes' => []];
        }
        if ($normalized !== '' && ConfigScanFolder::ensure(self::base(), $normalized) === null) {
            return ['saved' => false, 'error' => 'create', 'changes' => []];
        }
        $before = [
            self::DIR_KEY     => self::relativeDir(),
            self::ENABLED_KEY => self::isEnabled() ? '1' : '0',
            self::ENTITY_KEY  => (string) self::entityId(),
            self::SOURCE_KEY  => self::source(),
        ];
        $after = [
            self::DIR_KEY     => $normalized,
            self::ENABLED_KEY => $enabled ? '1' : '0',
            self::ENTITY_KEY  => (string) $entityId,
            self::SOURCE_KEY  => BackupCoverageRules::normalizeSource($source),
        ];
        Config::setConfigurationValues(self::CONTEXT, $after);

        return ['saved' => true, 'error' => '', 'changes' => array_diff_assoc($after, $before)];
    }

    /**
     * @return array{date: string, files: int, hosts: int, rejected: int, error: string}
     */
    public static function lastRun(): array
    {
        $decoded = json_decode((string) (self::values()[self::LAST_RUN_KEY] ?? ''), true);
        $decoded = is_array($decoded) ? $decoded : [];

        return [
            'date'     => (string) ($decoded['date'] ?? ''),
            'files'    => (int) ($decoded['files'] ?? 0),
            'hosts'    => (int) ($decoded['hosts'] ?? 0),
            'rejected' => (int) ($decoded['rejected'] ?? 0),
            'error'    => (string) ($decoded['error'] ?? ''),
        ];
    }

    /**
     * @param array{date: string, files: int, hosts: int, rejected: int, error: string} $run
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
            'entity'         => __(
                'The entity of the watched folder no longer exists: save the settings again.',
                'grcmanager'
            ),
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

    /** L'action automatique suit l'interrupteur (désactivée par défaut). */
    public static function syncCronState(bool $enabled): void
    {
        $task = new CronTask();
        if ($task->getFromDBByCrit(['name' => BackupCoverage::CRON_NAME])) {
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
        return Config::getConfigurationValues(
            self::CONTEXT,
            [self::DIR_KEY, self::ENABLED_KEY, self::ENTITY_KEY, self::SOURCE_KEY, self::LAST_RUN_KEY]
        );
    }
}
