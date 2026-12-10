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
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceSourceFolder;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceSourceRules;
use Session;

/**
 * Issue #1449 : réglages des sources surveillées des preuves (contexte plugin:grcmanager, supprimés
 * à la désinstallation avec les autres réglages du plugin) : dossier des preuves sous le dossier des
 * fichiers de GLPI, bibliothèques SharePoint autorisées, taille maximale d'un fichier, interrupteur
 * de la tâche automatique « evidencesourcewatch » (désactivée par défaut) et bilan du dernier passage.
 */
final class EvidenceSourceSettings
{
    public const CONTEXT = 'plugin:grcmanager';
    /** Dossier des preuves, relatif à GLPI_VAR_DIR (vide : aucun dossier du serveur). */
    public const DIR_KEY = 'evidence_source_dir';
    /** Bibliothèques SharePoint autorisées, une par ligne : « adresse du site | bibliothèque ». */
    public const LIBRARIES_KEY = 'evidence_source_libraries';
    /** Taille maximale d'un fichier retenu, en Mo. */
    public const MAX_MB_KEY = 'evidence_source_max_mb';
    /** Vérification automatique activée (désactivée par défaut). */
    public const ENABLED_KEY = 'evidence_source_enabled';
    /** Bilan du dernier passage (JSON : date, sources, propositions, erreurs). */
    public const LAST_RUN_KEY = 'evidence_source_last';

    public const CRON_NAME = 'evidencesourcewatch';

    /** Voir le réglage : lecture de la configuration du plugin. */
    public static function canView(): bool
    {
        return (bool) Session::haveRight(Installer::RIGHT_NAME, READ);
    }

    /** Régler un dossier du serveur : modification du plugin et de la configuration de GLPI. */
    public static function canEdit(): bool
    {
        return (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE)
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

    /** Chemin réel du dossier des preuves, null s'il n'est pas réglé, absent ou hors de GLPI_VAR_DIR. */
    public static function directory(): ?string
    {
        $relative = self::relativeDir();

        return $relative === '' ? null : EvidenceSourceFolder::resolve(self::base(), $relative);
    }

    /**
     * @return list<array{key: string, site: string, library: string}>
     */
    public static function libraries(): array
    {
        return EvidenceSourceRules::parseLibraries((string) (self::values()[self::LIBRARIES_KEY] ?? ''));
    }

    /**
     * @return array{key: string, site: string, library: string}|null
     */
    public static function library(string $site, string $library): ?array
    {
        $key = EvidenceSourceRules::libraryKey($site, $library);
        foreach (self::libraries() as $lib) {
            if ($lib['key'] === $key) {
                return $lib;
            }
        }

        return null;
    }

    public static function maxMb(): int
    {
        return EvidenceSourceRules::normalizeMaxMb((int) (self::values()[self::MAX_MB_KEY] ?? 0));
    }

    public static function maxBytes(): int
    {
        return self::maxMb() * 1024 * 1024;
    }

    public static function isEnabled(): bool
    {
        return (string) (self::values()[self::ENABLED_KEY] ?? '0') === '1';
    }

    /**
     * Enregistre les réglages. Le dossier est créé s'il manque.
     *
     * @return array{saved: bool, error: string, invalid: int, changes: array<string, mixed>}
     */
    public static function save(string $relative, string $libraries, int $maxMb, bool $enabled): array
    {
        $invalid = 0;
        $normalized = EvidenceSourceFolder::normalize($relative);
        if ($normalized === null) {
            return ['saved' => false, 'error' => 'path', 'invalid' => 0, 'changes' => []];
        }
        $parsed = EvidenceSourceRules::parseLibraries($libraries, $invalid);
        if ($normalized === '' && $parsed === [] && $enabled) {
            return ['saved' => false, 'error' => 'empty', 'invalid' => (int) $invalid, 'changes' => []];
        }
        if ($normalized !== '' && EvidenceSourceFolder::ensure(self::base(), $normalized) === null) {
            return ['saved' => false, 'error' => 'create', 'invalid' => (int) $invalid, 'changes' => []];
        }
        $before = [
            self::DIR_KEY       => self::relativeDir(),
            self::LIBRARIES_KEY => EvidenceSourceRules::formatLibraries(self::libraries()),
            self::MAX_MB_KEY    => (string) self::maxMb(),
            self::ENABLED_KEY   => self::isEnabled() ? '1' : '0',
        ];
        $after = [
            self::DIR_KEY       => $normalized,
            self::LIBRARIES_KEY => EvidenceSourceRules::formatLibraries($parsed),
            self::MAX_MB_KEY    => (string) EvidenceSourceRules::normalizeMaxMb($maxMb),
            self::ENABLED_KEY   => $enabled ? '1' : '0',
        ];
        Config::setConfigurationValues(self::CONTEXT, $after);

        return [
            'saved'   => true,
            'error'   => '',
            'invalid' => (int) $invalid,
            'changes' => array_diff_assoc($after, $before),
        ];
    }

    /**
     * @return array{date: string, sources: int, proposals: int, errors: int}
     */
    public static function lastRun(): array
    {
        $decoded = json_decode((string) (self::values()[self::LAST_RUN_KEY] ?? ''), true);
        $decoded = is_array($decoded) ? $decoded : [];

        return [
            'date'      => (string) ($decoded['date'] ?? ''),
            'sources'   => (int) ($decoded['sources'] ?? 0),
            'proposals' => (int) ($decoded['proposals'] ?? 0),
            'errors'    => (int) ($decoded['errors'] ?? 0),
        ];
    }

    /**
     * @param array{date: string, sources: int, proposals: int, errors: int} $run
     */
    public static function saveLastRun(array $run): void
    {
        Config::setConfigurationValues(self::CONTEXT, [self::LAST_RUN_KEY => json_encode($run)]);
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
        return Config::getConfigurationValues(self::CONTEXT, [
            self::DIR_KEY, self::LIBRARIES_KEY, self::MAX_MB_KEY, self::ENABLED_KEY, self::LAST_RUN_KEY,
        ]);
    }
}
