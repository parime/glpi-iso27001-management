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

use GlpiPlugin\Grcmanager\AiSystemRisk;
use Migration;

/**
 * Issue #1878 : liens entre un système d'IA, un point de la grille ISO/IEC 23894 et un risque du registre. Une
 * ligne sans risque (0) est un point écarté, avec sa raison. Aucune cotation : elle reste dans le registre.
 */
final class AiSystemRiskTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_aisystemrisks';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if ($DB->tableExists(self::TABLE)) {
            return;
        }
        $DB->doQuery("CREATE TABLE `" . self::TABLE . "` (
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `plugin_grcmanager_aisystems_id` int {$keySign} NOT NULL DEFAULT 0,
            `topic` varchar(8) NOT NULL DEFAULT '' COMMENT 'Point de la grille, ex. B.4',
            `plugin_grcmanager_risks_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT '0 : point ecarte',
            `comment` text COMMENT 'Raison d''un point ecarte',
            `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur',
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unicity` (`plugin_grcmanager_aisystems_id`, `topic`, `plugin_grcmanager_risks_id`),
            KEY `plugin_grcmanager_risks_id` (`plugin_grcmanager_risks_id`),
            KEY `users_id` (`users_id`),
            KEY `date_creation` (`date_creation`),
            KEY `date_mod` (`date_mod`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
    }

    public static function migrate(Migration $migration): void
    {
        // Première version de la table.
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::TABLE);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [AiSystemRisk::class];
    }
}
