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
 * Issue #1871 : registre IEC 62443. Périmètre (programme de l'exploitant, niveau de sécurité visé)
 * réglé par entité GLPI, et une fiche par exigence pour chaque entité réglée. Tables créées si
 * absentes (rejouable), supprimées à la désinstallation.
 */
final class Iec62443Tables implements FeatureTables
{
    public const ENTITIES = 'glpi_plugin_grcmanager_iec62443entities';
    public const REQUIREMENTS = 'glpi_plugin_grcmanager_iec62443requirements';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $key = "int {$keySign} NOT NULL DEFAULT 0";
        $dates = '`date_creation` timestamp NULL DEFAULT NULL, `date_mod` timestamp NULL DEFAULT NULL';
        $tables = [
            self::ENTITIES => "`entities_id` {$key},
                `category` varchar(16) NOT NULL DEFAULT '' COMMENT 'sp, sl1 à sl4, sp+sl1 à sp+sl4',
                {$dates},
                UNIQUE KEY `entities_id` (`entities_id`)",
            self::REQUIREMENTS => "`entities_id` {$key},
                `is_recursive` tinyint NOT NULL DEFAULT 1,
                `code` varchar(32) NOT NULL DEFAULT '' COMMENT 'Numéro officiel, ex. NET 1.1, SR 1.1 RE 2',
                `applicability` varchar(16) NOT NULL DEFAULT 'yes' COMMENT 'yes, partial, no',
                `justification` text,
                `implementation_status` varchar(16) NOT NULL DEFAULT 'not_started'
                    COMMENT 'not_started, in_progress, implemented, verified',
                `users_id` {$key} COMMENT 'Responsable',
                `due_date` date DEFAULT NULL,
                `comment` text,
                {$dates},
                UNIQUE KEY `unicity` (`entities_id`, `code`),
                KEY `is_recursive` (`is_recursive`),
                KEY `implementation_status` (`implementation_status`),
                KEY `users_id` (`users_id`),
                KEY `due_date` (`due_date`),
                KEY `date_mod` (`date_mod`)",
        ];
        foreach ($tables as $table => $definition) {
            if (!$DB->tableExists($table)) {
                $DB->doQuery("CREATE TABLE `" . $table . "` (
                    `id` int {$keySign} NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    {$definition}
                ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
            }
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        foreach ([self::REQUIREMENTS, self::ENTITIES] as $table) {
            $migration->dropTable($table);
        }
    }

    public static function pluginClasses(): array
    {
        return [\GlpiPlugin\Grcmanager\Iec62443Requirement::class];
    }
}
