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
 * Issue #2005 : processus métier visés par un audit interne, et justification de chaque conflit
 * d'indépendance avec le responsable ou le service d'un de ces processus (AuditBusinessProcess).
 */
final class AuditBusinessProcessTables implements FeatureTables
{
    public const LINKS = 'glpi_plugin_grcmanager_audits_businessprocesses';
    public const WAIVERS = 'glpi_plugin_grcmanager_auditbusinessprocesswaivers';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::LINKS)) {
            $DB->doQuery("CREATE TABLE `" . self::LINKS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_audits_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_businessprocesses_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_audits_id`, `plugin_grcmanager_businessprocesses_id`),
                KEY `plugin_grcmanager_businessprocesses_id` (`plugin_grcmanager_businessprocesses_id`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::WAIVERS)) {
            $DB->doQuery("CREATE TABLE `" . self::WAIVERS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_audits_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auditeur en conflit',
                `plugin_grcmanager_businessprocesses_id` int {$keySign} NOT NULL DEFAULT 0,
                `justification` text,
                `users_id_author` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de la justification',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_audits_id`, `users_id`,
                    `plugin_grcmanager_businessprocesses_id`),
                KEY `users_id` (`users_id`),
                KEY `plugin_grcmanager_businessprocesses_id` (`plugin_grcmanager_businessprocesses_id`),
                KEY `users_id_author` (`users_id_author`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::WAIVERS);
        $migration->dropTable(self::LINKS);
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
