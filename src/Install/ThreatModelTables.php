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

use GlpiPlugin\Grcmanager\ThreatModel;
use Migration;

/**
 * Issue #1688 : analyse des menaces (grille STRIDE) des applications développées en interne, en onglet
 * de l'application de GLPI.
 * - THREATS : une menace d'une application (composant ou flux, catégorie STRIDE, description, mesure
 *   retenue, statut, risque du registre lié) ;
 * - REVIEWS : les revues datées de l'analyse (personne, commentaire, nombre de menaces à cette date).
 * L'entité est celle de l'application (jointure sur glpi_appliances). Créées si absentes (rejouable),
 * supprimées à la désinstallation.
 */
final class ThreatModelTables implements FeatureTables
{
    public const THREATS = 'glpi_plugin_grcmanager_threats';
    public const REVIEWS = 'glpi_plugin_grcmanager_threatreviews';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::THREATS)) {
            $DB->doQuery("CREATE TABLE `" . self::THREATS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `appliances_id` int {$keySign} NOT NULL DEFAULT 0,
                `component` varchar(255) NOT NULL DEFAULT '' COMMENT 'Composant ou flux concerne',
                `category` varchar(32) NOT NULL DEFAULT '' COMMENT 'Categorie STRIDE',
                `description` text,
                `mitigation` text COMMENT 'Mesure retenue',
                `status` varchar(16) NOT NULL DEFAULT 'open' COMMENT 'open, planned, mitigated, accepted',
                `plugin_grcmanager_risks_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `appliances_id` (`appliances_id`),
                KEY `category` (`category`),
                KEY `status` (`status`),
                KEY `plugin_grcmanager_risks_id` (`plugin_grcmanager_risks_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::REVIEWS)) {
            $DB->doQuery("CREATE TABLE `" . self::REVIEWS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `appliances_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_review` timestamp NULL DEFAULT NULL,
                `comment` text,
                `threat_count` int NOT NULL DEFAULT 0,
                `open_count` int NOT NULL DEFAULT 0 COMMENT 'Menaces sans mesure en place ni acceptees',
                PRIMARY KEY (`id`),
                KEY `appliances_id` (`appliances_id`),
                KEY `date_review` (`date_review`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::THREATS);
        $migration->dropTable(self::REVIEWS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [ThreatModel::class];
    }
}
