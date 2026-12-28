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
 * Issue #1896 : besoins de reprise des processus métier (ISO 22301 8.2.2 et 8.3). Tables créées si
 * absentes à chaque installation ou mise à jour (rejouable), supprimées à la désinstallation. La BIA
 * existante (processus, impacts, dépendances) n'est ni modifiée ni recopiée :
 *
 * - niveau minimal d'activité et effectif par palier de temps (une ligne par palier renseigné) ;
 * - ressources nécessaires : personnes, équipes, sites de repli, documents vitaux, et parmi les
 *   dépendances déjà liées au processus, celles indispensables à la reprise ;
 * - capacité d'accueil d'un site de repli, commune aux processus qui s'y replient.
 */
final class RecoveryNeedsTables implements FeatureTables
{
    public const LEVELS = 'glpi_plugin_grcmanager_recoverylevels';
    public const RESOURCES = 'glpi_plugin_grcmanager_recoveryresources';
    public const SITES = 'glpi_plugin_grcmanager_recoverysites';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::LEVELS)) {
            $DB->doQuery("CREATE TABLE `" . self::LEVELS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_businessprocesses_id` int {$keySign} NOT NULL DEFAULT 0,
                `horizon_hours` int NOT NULL DEFAULT 0 COMMENT 'Palier, en heures apres l interruption',
                `activity_percent` int DEFAULT NULL COMMENT 'Niveau minimal d activite, NULL = non defini',
                `description` text,
                `min_staff` int DEFAULT NULL COMMENT 'Effectif minimal, NULL = non defini',
                `min_workstations` int DEFAULT NULL COMMENT 'Postes de travail minimaux, NULL = non defini',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_businessprocesses_id`, `horizon_hours`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::RESOURCES)) {
            $DB->doQuery("CREATE TABLE `" . self::RESOURCES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_businessprocesses_id` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `from_hours` int NOT NULL DEFAULT 0 COMMENT 'Necessaire a partir de ce palier, 0 = non precise',
                `comment` varchar(255) NOT NULL DEFAULT '',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_businessprocesses_id`, `itemtype`, `items_id`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::SITES)) {
            $DB->doQuery("CREATE TABLE `" . self::SITES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `locations_id` int {$keySign} NOT NULL DEFAULT 0,
                `capacity` int NOT NULL DEFAULT 0 COMMENT 'Personnes que le site de repli peut accueillir',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`locations_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
        // Rien : les tables naissent complètes (install(), rejouée à chaque mise à jour).
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::SITES);
        $migration->dropTable(self::RESOURCES);
        $migration->dropTable(self::LEVELS);
    }

    public static function pluginClasses(): array
    {
        return [\GlpiPlugin\Grcmanager\RecoveryResource::class];
    }
}
