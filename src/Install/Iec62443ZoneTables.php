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
 * Issue #1871 : zones et conduits IEC 62443, et équipements de GLPI qui y sont rattachés. Les risques
 * passent par la table de liaison du registre des risques. Tables créées si absentes (rejouable),
 * supprimées à la désinstallation.
 */
final class Iec62443ZoneTables implements FeatureTables
{
    public const ZONES = 'glpi_plugin_grcmanager_iec62443zones';
    public const ITEMS = 'glpi_plugin_grcmanager_iec62443zones_items';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        SimpleTable::createTable(self::ZONES, [
            'id'              => 'int %u NOT NULL AUTO_INCREMENT',
            'entities_id'     => 'int %u NOT NULL DEFAULT 0',
            'is_recursive'    => 'tinyint NOT NULL DEFAULT 0',
            'kind'            => "varchar(16) NOT NULL DEFAULT 'zone' COMMENT 'zone, conduit'",
            'name'            => "varchar(255) NOT NULL DEFAULT ''",
            'comment'         => 'text',
            'protections'     => 'text',
            'plugin_grcmanager_iec62443zones_id_first'  => "int %u NOT NULL DEFAULT 0 COMMENT 'Conduit'",
            'plugin_grcmanager_iec62443zones_id_second' => "int %u NOT NULL DEFAULT 0 COMMENT 'Conduit'",
            'target_levels'   => "varchar(7) NOT NULL DEFAULT '0000000' COMMENT 'Niveau par FR 1 a FR 7'",
            'achieved_levels' => "varchar(7) NOT NULL DEFAULT '0000000' COMMENT 'Niveau par FR 1 a FR 7'",
            'users_id'        => "int %u NOT NULL DEFAULT 0 COMMENT 'Responsable'",
            'date_creation'   => 'timestamp NULL DEFAULT NULL',
            'date_mod'        => 'timestamp NULL DEFAULT NULL',
        ], [
            'entities_id', 'is_recursive', 'kind', 'name', 'plugin_grcmanager_iec62443zones_id_first',
            'plugin_grcmanager_iec62443zones_id_second', 'users_id', 'date_mod',
        ], $keySign, $charset, $collation);

        if (!$DB->tableExists(self::ITEMS)) {
            $DB->doQuery('CREATE TABLE `' . self::ITEMS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_iec62443zones_id` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_iec62443zones_id`, `itemtype`, `items_id`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::ITEMS);
        $migration->dropTable(self::ZONES);
    }

    public static function pluginClasses(): array
    {
        return [\GlpiPlugin\Grcmanager\Iec62443Zone::class];
    }
}
