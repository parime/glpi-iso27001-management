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
        if ($status === null || $status === self::STATUS_DONE) {
            return self::ACTION_CREATE;
        }

        return self::ACTION_KEEP;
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
