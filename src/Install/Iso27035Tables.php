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

use GlpiPlugin\Grcmanager\Iso27035Requirement;
use Migration;

/**
 * Issue #1877 : registre ISO/IEC 27035. Entités suivies, et une fiche par point du catalogue pour
 * chacune. Les incidents restent dans leur registre : rien n'en est copié ici.
 */
final class Iso27035Tables implements FeatureTables
{
    public const ENTITIES = 'glpi_plugin_grcmanager_iso27035entities';
    public const REQUIREMENTS = 'glpi_plugin_grcmanager_iso27035requirements';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        $key = "int {$keySign} NOT NULL DEFAULT 0";
        $dates = '`date_creation` timestamp NULL DEFAULT NULL, `date_mod` timestamp NULL DEFAULT NULL';
        $tables = [
            self::ENTITIES     => "`entities_id` {$key},
                `category` varchar(16) NOT NULL DEFAULT '' COMMENT 'followed',
                {$dates}, UNIQUE KEY `entities_id` (`entities_id`)",
            self::REQUIREMENTS => "`entities_id` {$key}, `is_recursive` tinyint NOT NULL DEFAULT 1,
                `code` varchar(16) NOT NULL DEFAULT '' COMMENT 'Partie et article, ex. 1-5.4',
                `applicability` varchar(16) NOT NULL DEFAULT 'yes' COMMENT 'yes, partial, no',
                `justification` text,
                `implementation_status` varchar(16) NOT NULL DEFAULT 'not_started'
                    COMMENT 'not_started, in_progress, implemented, verified',
                `users_id` {$key} COMMENT 'Responsable', `due_date` date DEFAULT NULL, `comment` text, {$dates},
                UNIQUE KEY `unicity` (`entities_id`, `code`), KEY `is_recursive` (`is_recursive`),
                KEY `implementation_status` (`implementation_status`), KEY `users_id` (`users_id`),
                KEY `due_date` (`due_date`), KEY `date_mod` (`date_mod`)",
        ];
        foreach ($tables as $table => $columns) {
            self::create(
                $table,
                "`id` int {$keySign} NOT NULL AUTO_INCREMENT, PRIMARY KEY (`id`), {$columns}",
                "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}"
            );
        }
    }

    private static function create(string $table, string $columns, string $options): void
    {
        global $DB;

        if (!$DB->tableExists($table)) {
            $DB->doQuery("CREATE TABLE `{$table}` ({$columns}) {$options}");
        }
    }

    public static function migrate(Migration $migration): void
    {
        // Première version des tables : aucune colonne ajoutée depuis.
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::REQUIREMENTS);
        $migration->dropTable(self::ENTITIES);
    }

    public static function pluginClasses(): array
    {
        return [Iso27035Requirement::class];
    }
}
