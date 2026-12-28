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
 * Issue #1883 : registre du programme CaRE. Forme et domaines suivis, réglés par entité GLPI, et une fiche
 * par prérequis ou objectif pour chaque entité réglée. Tables créées si absentes à chaque installation ou
 * mise à jour (rejouable), supprimées à la désinstallation.
 */
final class CareTables implements FeatureTables
{
    public const ENTITIES = 'glpi_plugin_grcmanager_careentities';
    public const OBJECTIVES = 'glpi_plugin_grcmanager_careobjectives';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $options = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        $tables = [
            self::ENTITIES   => "
                `category` varchar(16) NOT NULL DEFAULT '' COMMENT 'Forme et domaines suivis, ex. ght+1+2',
                UNIQUE KEY `entities_id` (`entities_id`)",
            self::OBJECTIVES => "
                `is_recursive` tinyint NOT NULL DEFAULT 1,
                `code` varchar(16) NOT NULL DEFAULT '' COMMENT 'Prerequis ou objectif, ex. D1.O1.A',
                `applicability` varchar(16) NOT NULL DEFAULT 'yes' COMMENT 'yes, partial, no',
                `justification` text,
                `implementation_status` varchar(16) NOT NULL DEFAULT 'not_started'
                    COMMENT 'not_started, in_progress, implemented, verified',
                `achieved` decimal(8,2) DEFAULT NULL COMMENT 'Valeur atteinte, unite dans le catalogue',
                `measured_on` date DEFAULT NULL COMMENT 'Date de la mesure',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable',
                `due_date` date DEFAULT NULL,
                `comment` text,
                UNIQUE KEY `unicity` (`entities_id`, `code`),
                KEY `is_recursive` (`is_recursive`),
                KEY `implementation_status` (`implementation_status`),
                KEY `users_id` (`users_id`),
                KEY `due_date` (`due_date`),
                KEY `date_mod` (`date_mod`)",
        ];
        foreach ($tables as $table => $definition) {
            if (!$DB->tableExists($table)) {
                $DB->doQuery("CREATE TABLE `{$table}` (
                    `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                    `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                    `date_creation` timestamp NULL DEFAULT NULL,
                    `date_mod` timestamp NULL DEFAULT NULL,
                    PRIMARY KEY (`id`),
                    {$definition}
                ) {$options}");
            }
        }
    }

    public static function migrate(Migration $migration): void
    {
        // Rien à migrer : premières tables du registre.
    }

    public static function uninstall(Migration $migration): void
    {
        foreach ([self::OBJECTIVES, self::ENTITIES] as $table) {
            $migration->dropTable($table);
        }
    }

    public static function pluginClasses(): array
    {
        return [\GlpiPlugin\Grcmanager\CareObjective::class];
    }
}
