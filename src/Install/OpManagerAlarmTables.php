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
 * Issue #1281 : mémoire locale des alarmes OpManager vues ouvertes (début = première lecture où
 * l'alarme est ouverte, fin = première lecture où elle ne l'est plus ; voir OpManagerAlarmMemory).
 * Donnée technique de la supervision, sans secret. Créée si absente (rejouable), supprimée à la
 * désinstallation.
 */
final class OpManagerAlarmTables implements FeatureTables
{
    public const ALARMS = 'glpi_plugin_grcmanager_opmanageralarms';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::ALARMS)) {
            $DB->doQuery("CREATE TABLE `" . self::ALARMS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `alarmid` varchar(255) NOT NULL DEFAULT '' COMMENT 'alarmId OpManager',
                `hostid` varchar(255) NOT NULL DEFAULT '' COMMENT 'Equipement rattache',
                `alarmcode` varchar(255) NOT NULL DEFAULT '' COMMENT 'Code de l alarme (recurrence)',
                `name` varchar(255) NOT NULL DEFAULT '',
                `severity` tinyint NOT NULL DEFAULT 0 COMMENT 'Gravite vue ouverte, 0 a 5',
                `capacity` varchar(16) NOT NULL DEFAULT '',
                `date_first_seen` timestamp NULL DEFAULT NULL COMMENT 'Premiere lecture ouverte',
                `date_last_seen` timestamp NULL DEFAULT NULL COMMENT 'Derniere lecture ouverte',
                `date_cleared` timestamp NULL DEFAULT NULL COMMENT 'Premiere lecture effacee',
                PRIMARY KEY (`id`),
                UNIQUE KEY `alarmid` (`alarmid`),
                KEY `date_cleared` (`date_cleared`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::ALARMS);
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
