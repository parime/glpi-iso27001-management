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

use CronTask;
use GlpiPlugin\Grcmanager\CrowdStrikeFalconAlert;
use Migration;

/**
 * Issue #850 : connecteur CrowdStrike Falcon en lecture seule, sur le modèle de SentinelOne (#707),
 * de Sophos Central et d'ESET PROTECT.
 * - ALERTS : alertes proposées comme incidents (même structure que les autres propositions ;
 *   identifiant composite_id jusqu'à 255 caractères) ;
 * - DEVICES : postes lus dans les API Hosts, rapprochés des ordinateurs GLPI, avec la version du
 *   capteur, l'état et la dernière vue par la console. Aucun secret n'y est stocké.
 * La tâche automatique de lecture est enregistrée désactivée (un réglage existant est gardé).
 */
final class CrowdStrikeFalconTables implements FeatureTables
{
    public const ALERTS = 'glpi_plugin_grcmanager_crowdstrikefalconalerts';
    public const DEVICES = 'glpi_plugin_grcmanager_crowdstrikefalcondevices';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::ALERTS)) {
            $DB->doQuery("CREATE TABLE `" . self::ALERTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `external_id` varchar(255) NOT NULL DEFAULT '' COMMENT 'composite_id de l alerte (anti-doublon)',
                `kind` varchar(10) NOT NULL DEFAULT 'alert',
                `name` varchar(255) NOT NULL DEFAULT '',
                `detected_at` timestamp NULL DEFAULT NULL,
                `severity` varchar(10) NOT NULL DEFAULT 'minor',
                `hostname` varchar(255) NOT NULL DEFAULT '',
                `username` varchar(255) NOT NULL DEFAULT '',
                `agent_id` varchar(64) NOT NULL DEFAULT '' COMMENT 'agent_id = device_id du poste',
                `computers_id` int {$keySign} NOT NULL DEFAULT 0,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `data` longtext COMMENT 'Champs lus dans l API (JSON), jamais modifies',
                `status` varchar(10) NOT NULL DEFAULT 'pending' COMMENT 'pending, imported, ignored',
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Qui a importe ou ecarte',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `external_id` (`external_id`),
                KEY `status` (`status`),
                KEY `entities_id` (`entities_id`),
                KEY `computers_id` (`computers_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::DEVICES)) {
            $DB->doQuery("CREATE TABLE `" . self::DEVICES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `device_id` varchar(64) NOT NULL DEFAULT '' COMMENT 'device_id (AID) du capteur',
                `computer_name` varchar(255) NOT NULL DEFAULT '' COMMENT 'hostname',
                `serial` varchar(255) NOT NULL DEFAULT '' COMMENT 'serial_number',
                `os` varchar(255) NOT NULL DEFAULT '',
                `agent_version` varchar(64) NOT NULL DEFAULT '' COMMENT 'Version du capteur',
                `status` varchar(32) NOT NULL DEFAULT '' COMMENT 'status, tel que lu',
                `is_active` tinyint NOT NULL DEFAULT 0 COMMENT 'Vu recemment par la console',
                `last_seen` timestamp NULL DEFAULT NULL COMMENT 'last_seen',
                `computers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Par numero de serie ou nom exact',
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `device_id` (`device_id`),
                KEY `computers_id` (`computers_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            CrowdStrikeFalconAlert::class,
            CrowdStrikeFalconAlert::CRON_NAME,
            HOUR_TIMESTAMP,
            [
                'comment' => 'Lit les postes et les nouvelles alertes de CrowdStrike Falcon (lecture seule)',
                'mode'    => CronTask::MODE_EXTERNAL,
                'state'   => CronTask::STATE_DISABLE,
            ]
        );
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::ALERTS);
        $migration->dropTable(self::DEVICES);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [CrowdStrikeFalconAlert::class];
    }
}
