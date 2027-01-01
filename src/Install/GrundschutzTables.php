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
 * Issue #1873 : objets cibles d'IT-Grundschutz, éléments de GLPI qu'ils regroupent et vérification de chaque
 * exigence par objet. Les exigences restent celles des référentiels personnalisés, avec quatre colonnes de
 * plus (module, obligation, niveau et catégories d'objets cibles, lues dans le catalogue OSCAL). Rejouable ;
 * tables supprimées à la désinstallation.
 */
final class GrundschutzTables implements FeatureTables
{
    public const OBJECTS = 'glpi_plugin_grcmanager_grundschutzobjects';
    public const ITEMS = 'glpi_plugin_grcmanager_grundschutzobjects_items';
    public const CHECKS = 'glpi_plugin_grcmanager_grundschutzchecks';

    private const REQUIREMENTS = 'glpi_plugin_grcmanager_customrequirements';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        SimpleTable::createTable(self::OBJECTS, [
            'id'             => 'int %u NOT NULL AUTO_INCREMENT',
            'entities_id'    => 'int %u NOT NULL DEFAULT 0',
            'is_recursive'   => 'tinyint NOT NULL DEFAULT 0',
            'plugin_grcmanager_customframeworks_id' => 'int %u NOT NULL DEFAULT 0',
            'name'           => "varchar(255) NOT NULL DEFAULT ''",
            'comment'        => 'text',
            'security_level' => "varchar(16) NOT NULL DEFAULT 'normal' COMMENT 'normal, high'",
            'covers_general' => "tinyint NOT NULL DEFAULT 0 COMMENT 'Exigences sans categorie'",
            'categories'     => "text COMMENT 'Categories du catalogue (JSON)'",
            'modules'        => "text COMMENT 'Modules retenus (JSON, vide : tous)'",
            'users_id'       => "int %u NOT NULL DEFAULT 0 COMMENT 'Responsable'",
            'date_creation'  => 'timestamp NULL DEFAULT NULL',
            'date_mod'       => 'timestamp NULL DEFAULT NULL',
        ], [
            'entities_id', 'is_recursive', 'plugin_grcmanager_customframeworks_id', 'name', 'users_id', 'date_mod',
        ], $keySign, $charset, $collation);

        if (!$DB->tableExists(self::ITEMS)) {
            $DB->doQuery('CREATE TABLE `' . self::ITEMS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_grundschutzobjects_id` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_grundschutzobjects_id`, `itemtype`, `items_id`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::CHECKS)) {
            $DB->doQuery('CREATE TABLE `' . self::CHECKS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_grundschutzobjects_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_customrequirements_id` int {$keySign} NOT NULL DEFAULT 0,
                `status` varchar(32) NOT NULL DEFAULT '',
                `comment` text,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable',
                `date_due` date NULL DEFAULT NULL,
                `documents_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Preuve',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_grundschutzobjects_id`,
                    `plugin_grcmanager_customrequirements_id`),
                KEY `plugin_grcmanager_customrequirements_id` (`plugin_grcmanager_customrequirements_id`),
                KEY `users_id` (`users_id`),
                KEY `date_due` (`date_due`),
                KEY `documents_id` (`documents_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::REQUIREMENTS)) {
            return;
        }
        $columns = [
            'module'            => ["varchar(255) NOT NULL DEFAULT ''", 'Groupe de premier niveau du catalogue'],
            'obligation'        => ["varchar(16) NOT NULL DEFAULT ''", 'must, should, may'],
            'security_level'    => ["varchar(16) NOT NULL DEFAULT ''", 'normal, high'],
            'target_categories' => ['text', 'Categories d objets cibles (JSON)'],
        ];
        // Ancre créée par l'installeur : même ordre de colonnes à l'installation et à la mise à jour.
        $after = 'description';
        foreach ($columns as $column => [$type, $comment]) {
            if (!$DB->fieldExists(self::REQUIREMENTS, $column)) {
                $migration->addField(self::REQUIREMENTS, $column, $type, ['comment' => $comment, 'after' => $after]);
            }
            $after = $column;
        }
        $migration->migrationOneTable(self::REQUIREMENTS);
    }

    public static function uninstall(Migration $migration): void
    {
        // Les colonnes des exigences partent avec leur table, supprimée par l'installeur.
        foreach ([self::CHECKS, self::ITEMS, self::OBJECTS] as $table) {
            $migration->dropTable($table);
        }
    }

    public static function pluginClasses(): array
    {
        return [\GlpiPlugin\Grcmanager\GrundschutzObject::class];
    }
}
