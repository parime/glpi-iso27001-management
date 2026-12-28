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
 * Issue #1870 : registre TISAX / VDA ISA. Périmètre (niveau d'évaluation et modules) réglé par entité
 * GLPI, et une fiche par question pour chaque entité réglée. Créées si absentes à chaque installation
 * ou mise à jour, supprimées à la désinstallation.
 */
final class TisaxTables implements FeatureTables
{
    public const ENTITIES = 'glpi_plugin_grcmanager_tisaxentities';
    public const REQUIREMENTS = 'glpi_plugin_grcmanager_tisaxrequirements';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $suffix = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        if (!$DB->tableExists(self::ENTITIES)) {
            $DB->doQuery("CREATE TABLE `" . self::ENTITIES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `category` varchar(32) NOT NULL DEFAULT '' COMMENT 'Niveau et modules, ex. al2+info+data',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `entities_id` (`entities_id`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::REQUIREMENTS)) {
            $DB->doQuery("CREATE TABLE `" . self::REQUIREMENTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 1,
                `code` varchar(16) NOT NULL DEFAULT '' COMMENT 'Question du VDA ISA, ex. 5.2.8',
                `applicability` varchar(16) NOT NULL DEFAULT 'yes' COMMENT 'yes, no',
                `justification` text,
                `maturity` tinyint NOT NULL DEFAULT -1 COMMENT '0 a 5, -1 = pas encore evaluee',
                `answer` varchar(8) NOT NULL DEFAULT '' COMMENT 'Donnees personnelles : ok, not_ok',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable',
                `due_date` date DEFAULT NULL,
                `comment` text COMMENT 'Mise en oeuvre et references des documents',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`entities_id`, `code`),
                KEY `is_recursive` (`is_recursive`),
                KEY `users_id` (`users_id`),
                KEY `due_date` (`due_date`),
                KEY `date_mod` (`date_mod`)
            ) {$suffix}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::REQUIREMENTS);
        $migration->dropTable(self::ENTITIES);
    }

    public static function pluginClasses(): array
    {
        return [\GlpiPlugin\Grcmanager\TisaxRequirement::class];
    }
}
