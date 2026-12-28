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

namespace GlpiPlugin\Grcmanager\Services\DataBackup;

/**
 * Issue #1800 : règles de la copie des tables avant une migration, PHP pur.
 *
 * Une seule copie est gardée. Elle est remplacée au début d'une migration seulement si la migration
 * précédente s'est terminée (état « done ») : après un échec (état « running » resté en place), la
 * copie prise avant cet échec est la seule image saine des données, un nouvel essai ne l'écrase pas.
 */
final class SnapshotPolicy
{
    public const STATUS_RUNNING = 'running';
    public const STATUS_DONE = 'done';
    /**
     * Issue #1860 : tables remises dans l'état de la copie (retour arrière) ; données identiques à
     * la copie, à la version d'avant la migration : la migration suivante peut la remplacer.
     */
    public const STATUS_ROLLED_BACK = 'rolledback';

    public const ACTION_NONE = 'none';
    public const ACTION_CREATE = 'create';
    public const ACTION_KEEP = 'keep';

    /** Préfixe des copies : hors de `glpi_plugin_grcmanager_`, jamais prises pour des tables du plugin. */
    public const COPY_PREFIX = 'grcbak_';
    public const PLUGIN_PREFIX = 'glpi_plugin_grcmanager_';
    /** Table d'état de la copie (double « _ » : aucun nom de table du plugin ne peut y conduire). */
    public const STATE_TABLE = 'grcbak__state';
    /** Structure de chaque table du plugin (SHOW CREATE TABLE) au moment de la copie. */
    public const SCHEMA_TABLE = 'grcbak__tables';

    /**
     * @param bool $pluginTablesExist faux sur une installation neuve : rien à copier
     * @param string|null $status état de la copie existante, null s'il n'y en a pas
     */
    public static function decide(bool $pluginTablesExist, ?string $status): string
    {
        if (!$pluginTablesExist) {
            return self::ACTION_NONE;
        }
        if ($status === null || $status === self::STATUS_DONE || $status === self::STATUS_ROLLED_BACK) {
            return self::ACTION_CREATE;
        }

        return self::ACTION_KEEP;
    }

    /**
     * Issue #1860 : version des données des tables. GLPI inscrit la nouvelle version dans
     * `glpi_plugins` dès que les fichiers changent, avant la migration : le plugin garde donc
     * lui-même la version de ses données (réglage noté à la fin de chaque installation et après une
     * restauration). À défaut (installations antérieures), l'état de la copie : la version cible de
     * la dernière migration réussie, ou la version d'origine après un retour arrière. Pendant une
     * migration ou après son échec, le schéma est à moitié migré : version inconnue (null).
     *
     * @param array<string, mixed>|null $state
     */
    public static function dataVersion(?string $recorded, ?array $state): ?string
    {
        $status = $state['status'] ?? null;
        if ($status === self::STATUS_RUNNING) {
            return null;
        }
        $version = match (true) {
            $recorded !== null && $recorded !== '' => $recorded,
            $status === self::STATUS_DONE          => (string) ($state['to_version'] ?? ''),
            $status === self::STATUS_ROLLED_BACK   => (string) ($state['from_version'] ?? ''),
            default                                => '',
        };

        return $version !== '' ? $version : null;
    }

    /**
     * Issue #1860 : version des données d'un fichier d'export. Les fichiers écrits depuis #1860
     * portent `data_version` (vide : version inconnue, par exemple après une migration échouée) ;
     * les plus anciens n'ont que `plugin_version`, version du code qui les a écrits.
     *
     * @param array<string, mixed> $header
     */
    public static function fileDataVersion(array $header): ?string
    {
        $version = array_key_exists('data_version', $header)
            ? (string) $header['data_version']
            : (string) ($header['plugin_version'] ?? '');

        return $version !== '' ? $version : null;
    }

    /** Nom de la copie d'une table du plugin (64 caractères au plus, comme le nom d'origine). */
    public static function copyName(string $table): string
    {
        if (!str_starts_with($table, self::PLUGIN_PREFIX)) {
            throw new \InvalidArgumentException('Not a plugin table: ' . $table);
        }

        return self::COPY_PREFIX . substr($table, strlen(self::PLUGIN_PREFIX));
    }

    /** Tables de suivi de la copie (état, structures), qui ne sont pas des copies de contenu. */
    public static function isStateTable(string $table): bool
    {
        return str_starts_with($table, self::COPY_PREFIX . '_');
    }

    /** Table du plugin d'où vient une copie. */
    public static function originalName(string $copy): string
    {
        if (!str_starts_with($copy, self::COPY_PREFIX) || self::isStateTable($copy)) {
            throw new \InvalidArgumentException('Not a table copy: ' . $copy);
        }

        return self::PLUGIN_PREFIX . substr($copy, strlen(self::COPY_PREFIX));
    }
}
