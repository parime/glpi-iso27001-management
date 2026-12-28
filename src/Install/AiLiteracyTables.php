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
 * Issue #1891 : formation des personnes qui utilisent chaque système d'IA (AI Act, article 4). Groupes
 * de GLPI des utilisateurs et des exploitants, et formations attendues. Aucune donnée d'une personne :
 * les membres et leurs formations sont relus dans GLPI et dans le registre des formations. Tables
 * créées si absentes (rejouable), supprimées à la désinstallation.
 */
final class AiLiteracyTables implements FeatureTables
{
    public const GROUPS = 'glpi_plugin_grcmanager_aisystems_groups';
    public const TRAININGS = 'glpi_plugin_grcmanager_aisystems_trainings';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $suffix = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        if (!$DB->tableExists(self::GROUPS)) {
            $DB->doQuery("CREATE TABLE `" . self::GROUPS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_aisystems_id` int {$keySign} NOT NULL DEFAULT 0,
                `groups_id` int {$keySign} NOT NULL DEFAULT 0,
                `role` varchar(16) NOT NULL DEFAULT 'user' COMMENT 'user, operator',
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_aisystems_id`, `groups_id`, `role`),
                KEY `groups_id` (`groups_id`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::TRAININGS)) {
            $DB->doQuery("CREATE TABLE `" . self::TRAININGS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_aisystems_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_trainings_id` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Formation attendue (formation principale)',
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_aisystems_id`, `plugin_grcmanager_trainings_id`),
                KEY `plugin_grcmanager_trainings_id` (`plugin_grcmanager_trainings_id`)
            ) {$suffix}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::TRAININGS);
        $migration->dropTable(self::GROUPS);
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
