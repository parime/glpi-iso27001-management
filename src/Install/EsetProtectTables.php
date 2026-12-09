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
use GlpiPlugin\Grcmanager\EsetProtectAlert;
use Migration;

/**
 * Issue #850 : connecteur ESET PROTECT (ESET Connect) en lecture seule, sur le modèle de
 * SentinelOne (#707) et de Sophos Central.
 * - ALERTS : détections proposées comme incidents (même structure que les autres propositions) ;
 * - DEVICES : postes lus dans GET /v1/devices, rapprochés des ordinateurs GLPI, avec leur état
 *   (fonctionnement, inscription, composants ESET, dernière synchronisation). Aucun secret n'y est
 *   stocké.
 * La tâche automatique de lecture est enregistrée désactivée (un réglage existant est gardé).
 */
final class EsetProtectTables implements FeatureTables
{
    public const ALERTS = 'glpi_plugin_grcmanager_esetprotectalerts';
    public const DEVICES = 'glpi_plugin_grcmanager_esetprotectdevices';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::ALERTS)) {
            $DB->doQuery("CREATE TABLE `" . self::ALERTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `external_id` varchar(64) NOT NULL DEFAULT '' COMMENT 'uuid ESET de la detection (anti-doublon)',
                `kind` varchar(10) NOT NULL DEFAULT 'alert',
                `name` varchar(255) NOT NULL DEFAULT '',
                `detected_at` timestamp NULL DEFAULT NULL,
                `severity` varchar(10) NOT NULL DEFAULT 'minor',
                `hostname` varchar(255) NOT NULL DEFAULT '',
                `username` varchar(255) NOT NULL DEFAULT '',
                `agent_id` varchar(64) NOT NULL DEFAULT '' COMMENT 'context.deviceUuid = uuid du poste',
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
                `device_uuid` varchar(64) NOT NULL DEFAULT '',
                `computer_name` varchar(255) NOT NULL DEFAULT '' COMMENT 'systemHostname, sinon displayName',
                `display_name` varchar(255) NOT NULL DEFAULT '',
                `serial` varchar(255) NOT NULL DEFAULT '' COMMENT 'hardwareProfiles bios.serialNumber',
                `os` varchar(255) NOT NULL DEFAULT '',
                `functionality` varchar(16) NOT NULL DEFAULT '' COMMENT 'ok, recommended, required, unknown',
                `problems` int NOT NULL DEFAULT 0 COMMENT 'functionalityProblemCount',
                `enrollment` varchar(16) NOT NULL DEFAULT '' COMMENT 'pending, finished, failed, unknown',
                `is_muted` tinyint NOT NULL DEFAULT 0,
                `components` varchar(255) NOT NULL DEFAULT '' COMMENT 'deployedComponents',
                `is_active` tinyint NOT NULL DEFAULT 0 COMMENT 'Inscrit et synchronise recemment',
                `last_seen` timestamp NULL DEFAULT NULL COMMENT 'lastSyncTime',
                `computers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Par numero de serie ou nom exact',
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `device_uuid` (`device_uuid`),
                KEY `computers_id` (`computers_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            EsetProtectAlert::class,
            EsetProtectAlert::CRON_NAME,
            HOUR_TIMESTAMP,
            [
                'comment' => 'Lit les postes et les nouvelles detections d ESET PROTECT (lecture seule)',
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
        return [EsetProtectAlert::class];
    }
}
