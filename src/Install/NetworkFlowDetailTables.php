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
 * Issue #832, lot 2 : protocole applicatif, chiffrement et sites (lieux GLPI) d'un flux de la
 * matrice des flux, une ligne au plus par flux. Créée si absente (rejouable), supprimée à la
 * désinstallation ; la ligne d'un flux est supprimée avec lui (NetworkFlow::cleanDBonPurge()).
 */
final class NetworkFlowDetailTables implements FeatureTables
{
    public const DETAILS = 'glpi_plugin_grcmanager_networkflowdetails';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::DETAILS)) {
            $DB->doQuery("CREATE TABLE `" . self::DETAILS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_networkflows_id` int {$keySign} NOT NULL DEFAULT 0,
                `app_protocol` varchar(32) NOT NULL DEFAULT '' COMMENT 'NetworkFlowDetailRules::PROTOCOLS',
                `is_encrypted` varchar(8) NOT NULL DEFAULT '' COMMENT 'yes, no ou vide (d apres le protocole)',
                `source_locations_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Vide : lieu de l actif lie',
                `destination_locations_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Vide : lieu de l actif lie',
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `plugin_grcmanager_networkflows_id` (`plugin_grcmanager_networkflows_id`),
                KEY `source_locations_id` (`source_locations_id`),
                KEY `destination_locations_id` (`destination_locations_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::DETAILS);
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
