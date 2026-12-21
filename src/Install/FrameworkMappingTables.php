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

namespace GlpiPlugin\Grcmanager\Install;

use Migration;

/**
 * Issue #1448 : tables de correspondance entre deux référentiels quelconques, sans passer par
 * l'Annexe A. Une table (référentiels source et cible, source publiée et licence de la table) et ses
 * couples d'exigences (relation et commentaire). Les référentiels sont désignés par leur clé
 * (« nis2 », « custom_<id> », « standard_iso9001 »...). Tables créées si absentes (rejouable),
 * supprimées à la désinstallation.
 */
final class FrameworkMappingTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_frameworkmappings';
    public const ENTRIES_TABLE = 'glpi_plugin_grcmanager_frameworkmappingentries';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $tables = [
            self::TABLE         => [
                "`id` int {$keySign} NOT NULL AUTO_INCREMENT",
                "`name` varchar(255) NOT NULL DEFAULT ''",
                "`source_framework` varchar(64) NOT NULL DEFAULT ''",
                "`target_framework` varchar(64) NOT NULL DEFAULT ''",
                "`source_reference` varchar(255) NOT NULL DEFAULT ''",
                "`licence` varchar(255) NOT NULL DEFAULT ''",
                '`comment` text',
                "`users_id` int {$keySign} NOT NULL DEFAULT 0",
                '`date_import` timestamp NULL DEFAULT NULL',
                '`date_creation` timestamp NULL DEFAULT NULL',
                '`date_mod` timestamp NULL DEFAULT NULL',
                'PRIMARY KEY (`id`)',
                'KEY `source_framework` (`source_framework`)',
                'KEY `target_framework` (`target_framework`)',
            ],
            self::ENTRIES_TABLE => [
                "`id` int {$keySign} NOT NULL AUTO_INCREMENT",
                "`plugin_grcmanager_frameworkmappings_id` int {$keySign} NOT NULL DEFAULT 0",
                "`source_code` varchar(50) NOT NULL DEFAULT ''",
                "`target_code` varchar(50) NOT NULL DEFAULT ''",
                "`relationship` varchar(32) NOT NULL DEFAULT ''",
                '`comment` text',
                'PRIMARY KEY (`id`)',
                'UNIQUE KEY `unicity` (`plugin_grcmanager_frameworkmappings_id`, `source_code`, `target_code`)',
                'KEY `source_code` (`source_code`)',
                'KEY `target_code` (`target_code`)',
            ],
        ];
        foreach ($tables as $table => $columns) {
            if (!$DB->tableExists($table)) {
                $DB->doQuery(sprintf(
                    'CREATE TABLE `%s` (%s) ENGINE=InnoDB DEFAULT CHARSET=%s COLLATE=%s',
                    $table,
                    implode(', ', $columns),
                    $charset,
                    $collation
                ));
            }
        }
    }

    public static function migrate(Migration $migration): void
    {
        // Tables créées par install(), rejoué à chaque mise à jour : rien à migrer.
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::ENTRIES_TABLE);
        $migration->dropTable(self::TABLE);
    }

    /**
     * @return list<class-string>
     */
    public static function pluginClasses(): array
    {
        return [];
    }
}
