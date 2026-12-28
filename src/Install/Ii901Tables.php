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

use GlpiPlugin\Grcmanager\Ii901Requirement;
use Migration;

/**
 * Issue #1882 : registre II 901. Profil de chaque système suivi (un dossier d'homologation), et une
 * fiche par règle du texte pour chacun. La fiche porte l'entité de son dossier (droits du cœur).
 * Tables créées si absentes (rejouable), supprimées à la désinstallation.
 */
final class Ii901Tables implements FeatureTables
{
    public const SYSTEMS = 'glpi_plugin_grcmanager_ii901systems';
    public const REQUIREMENTS = 'glpi_plugin_grcmanager_ii901requirements';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $columns = [
            self::SYSTEMS      => "`profile` varchar(16) NOT NULL DEFAULT ''
                    COMMENT 'restricted, sensitive, state_dr ; vide : suivi arrete',
                UNIQUE KEY `accreditation` (`plugin_grcmanager_accreditations_id`)",
            self::REQUIREMENTS => "`entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Celle du dossier',
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `code` varchar(32) NOT NULL DEFAULT '' COMMENT 'Article ou regle, ex. EXP-CONFIG',
                `applicability` varchar(16) NOT NULL DEFAULT 'yes' COMMENT 'yes, partial, no',
                `justification` text,
                `implementation_status` varchar(16) NOT NULL DEFAULT 'not_started'
                    COMMENT 'not_started, in_progress, implemented, verified',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable',
                `due_date` date DEFAULT NULL,
                `comment` text,
                UNIQUE KEY `unicity` (`plugin_grcmanager_accreditations_id`, `code`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `users_id` (`users_id`),
                KEY `due_date` (`due_date`),
                KEY `date_mod` (`date_mod`)",
        ];
        foreach ($columns as $table => $definition) {
            if (!$DB->tableExists($table)) {
                $DB->doQuery("CREATE TABLE `{$table}` (
                    `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                    `plugin_grcmanager_accreditations_id` int {$keySign} NOT NULL DEFAULT 0
                        COMMENT 'Dossier d homologation du systeme',
                    `date_creation` timestamp NULL DEFAULT NULL,
                    `date_mod` timestamp NULL DEFAULT NULL,
                    {$definition},
                    PRIMARY KEY (`id`)
                ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
            }
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::REQUIREMENTS);
        $migration->dropTable(self::SYSTEMS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [Ii901Requirement::class];
    }
}
