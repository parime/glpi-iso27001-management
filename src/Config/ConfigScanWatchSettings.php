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
use GlpiPlugin\Grcmanager\Services\Compliance\ConfigScanFolder;

/**
 * Issue #933 : réglages de l'import automatique depuis un dossier surveillé (contexte
 * plugin:grcmanager, supprimés à la désinstallation avec les autres réglages du plugin).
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
     * @return array<string, mixed>
     */
    private static function values(): array
    {
        return Config::getConfigurationValues(self::CONTEXT, [self::DIR_KEY, self::ENABLED_KEY, self::LAST_RUN_KEY]);
    }
}
