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
 * Issue #1200 : un élément du plan de traitement d'un risque peut être un projet GLPI, une
 * politique ou une procédure d'exploitation de la bibliothèque. Deux colonnes sur la table des
 * actions de traitement : `itemtype` et `items_id` (vides pour une action libre, ce qui est le cas
 * de toutes les lignes existantes : la migration ne les touche pas).
 *
 * La table elle-même est créée par Installer::install() après le passage des tables découvertes ;
 * sur une installation neuve, elle est donc créée ici, avec toutes ses colonnes (l'installeur
 * la trouve alors existante et les migrations suivantes trouvent leurs colonnes). Rejouable.
 * Issue #541 : coût de l'action et part de la réduction du risque qu'on lui attribue, à la fin
 * (ajoutés à une table existante par FinancialExposureTables, au même endroit).
 * Supprimée à la désinstallation par Installer::uninstall().
 */
final class RiskTreatmentItemTables implements FeatureTables
{
    public const ACTIONS = 'glpi_plugin_grcmanager_risktreatmentactions';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if ($DB->tableExists(self::ACTIONS)) {
            return;
        }
        $DB->doQuery("CREATE TABLE `" . self::ACTIONS . "` (
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `entities_id` int {$keySign} NOT NULL DEFAULT 0,
            `is_recursive` tinyint NOT NULL DEFAULT 0,
            `plugin_grcmanager_risks_id` int {$keySign} NOT NULL,
            `description` text,
            `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable de l''action',
            `due_date` date DEFAULT NULL,
            `status` varchar(16) NOT NULL DEFAULT 'planned' COMMENT 'planned, in_progress, done',
            `completion_date` date DEFAULT NULL,
            `itemtype` varchar(100) NOT NULL DEFAULT ''
                COMMENT 'Element lie : Project ou politique, vide pour une action libre',
            `items_id` int {$keySign} NOT NULL DEFAULT 0,
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            `cost` decimal(14,2) DEFAULT NULL,
            `reduction_share` decimal(5,2) DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `risks_id` (`plugin_grcmanager_risks_id`),
            KEY `status` (`status`),
            KEY `users_id` (`users_id`),
            KEY `due_date` (`due_date`),
            KEY `entities_id` (`entities_id`),
            KEY `is_recursive` (`is_recursive`),
            KEY `item` (`itemtype`, `items_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::ACTIONS) || $DB->fieldExists(self::ACTIONS, 'itemtype')) {
            return;
        }
        $migration->addField(self::ACTIONS, 'itemtype', "varchar(100) NOT NULL DEFAULT ''", [
            'nodefault' => true,
            'after'     => 'completion_date',
            'comment'   => 'Element lie : Project ou politique, vide pour une action libre',
        ]);
        $migration->addField(self::ACTIONS, 'items_id', 'fkey', ['after' => 'itemtype', 'value' => 0]);
        $migration->addKey(self::ACTIONS, ['itemtype', 'items_id'], 'item');
        $migration->migrationOneTable(self::ACTIONS);
    }

    public static function uninstall(Migration $migration): void
    {
        // Table supprimée par Installer::uninstall() (RISK_TREATMENT_ACTIONS_TABLE).
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
