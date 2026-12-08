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
 * Issue #1329 : registre des données métier, distinct des actifs informatiques. Tables créées si
 * absentes à chaque installation ou mise à jour (rejouable), supprimées à la désinstallation.
 *
 * - une ligne par donnée métier : responsable, classification C/I/D, RPO, données personnelles ;
 * - les processus métier qui l'utilisent, avec leur usage (création, modification, lecture) ;
 * - les éléments GLPI qui la stockent ou la traitent (applications, bases, serveurs, fournisseurs) ;
 * - issue #1372 : les valeurs métier des études EBIOS RM (atelier 1) qui la citent.
 */
final class BusinessDataTables implements FeatureTables
{
    public const DATA = 'glpi_plugin_grcmanager_businessdatas';
    public const PROCESSES = 'glpi_plugin_grcmanager_businessdatas_businessprocesses';
    public const ITEMS = 'glpi_plugin_grcmanager_businessdatas_items';
    public const EBIOS_VALUES = 'glpi_plugin_grcmanager_businessdatas_ebiosvalues';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::DATA)) {
            $DB->doQuery("CREATE TABLE `" . self::DATA . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '',
                `description` text,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable de la donnee',
                `groups_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Service responsable',
                `confidentiality` varchar(16) NOT NULL DEFAULT '' COMMENT 'low, medium, high, vide = non classee',
                `integrity` varchar(16) NOT NULL DEFAULT '' COMMENT 'low, medium, high, vide = non classee',
                `availability` varchar(16) NOT NULL DEFAULT '' COMMENT 'low, medium, high, vide = non classee',
                `rpo_hours` int NOT NULL DEFAULT 0 COMMENT 'Perte de donnees maximale admissible, 0 = non definie',
                `is_personal_data` tinyint NOT NULL DEFAULT 0 COMMENT 'Contient des donnees personnelles',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `name` (`name`),
                KEY `users_id` (`users_id`),
                KEY `groups_id` (`groups_id`),
                KEY `is_personal_data` (`is_personal_data`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::PROCESSES)) {
            $DB->doQuery("CREATE TABLE `" . self::PROCESSES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_businessdatas_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_businessprocesses_id` int {$keySign} NOT NULL DEFAULT 0,
                `data_usage` varchar(16) NOT NULL DEFAULT 'read' COMMENT 'create, update, read',
                `comment` varchar(255) NOT NULL DEFAULT '',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_businessdatas_id`, `plugin_grcmanager_businessprocesses_id`),
                KEY `plugin_grcmanager_businessprocesses_id` (`plugin_grcmanager_businessprocesses_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::ITEMS)) {
            $DB->doQuery("CREATE TABLE `" . self::ITEMS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_businessdatas_id` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `role` varchar(16) NOT NULL DEFAULT 'storage' COMMENT 'storage, processing',
                `comment` varchar(255) NOT NULL DEFAULT '',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_businessdatas_id`, `itemtype`, `items_id`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        // Issue #1372 : créée aussi à la mise à jour d'une installation qui a déjà les trois premières.
        if (!$DB->tableExists(self::EBIOS_VALUES)) {
            $DB->doQuery("CREATE TABLE `" . self::EBIOS_VALUES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_businessdatas_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_ebiosvalues_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_businessdatas_id`, `plugin_grcmanager_ebiosvalues_id`),
                KEY `plugin_grcmanager_ebiosvalues_id` (`plugin_grcmanager_ebiosvalues_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
        // Rien : les tables naissent complètes (install(), rejouée à chaque mise à jour).
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::EBIOS_VALUES);
        $migration->dropTable(self::ITEMS);
        $migration->dropTable(self::PROCESSES);
        $migration->dropTable(self::DATA);
    }

    public static function pluginClasses(): array
    {
        return [
            \GlpiPlugin\Grcmanager\BusinessData::class,
            \GlpiPlugin\Grcmanager\BusinessDataProcess::class,
            \GlpiPlugin\Grcmanager\BusinessDataItem::class,
            \GlpiPlugin\Grcmanager\BusinessDataEbiosValue::class,
        ];
    }
}
