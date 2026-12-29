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
use GlpiPlugin\Grcmanager\TrendVisionOneAlert;
use Migration;

/**
 * Issue #1918 : connecteur Trend Vision One en lecture seule, sur le modèle de CrowdStrike Falcon.
 * - ALERTS : alertes Workbench proposées comme incidents (structure commune, EdrTableSchema) ;
 * - ENDPOINTS : postes de l'inventaire, rapprochés des ordinateurs GLPI. La clé d'API n'y est pas.
 * La tâche automatique de lecture est enregistrée désactivée (un réglage existant est gardé).
 */
final class TrendVisionOneTables implements FeatureTables
{
    public const ALERTS = 'glpi_plugin_grcmanager_trendvisiononealerts';
    public const ENDPOINTS = 'glpi_plugin_grcmanager_trendvisiononeendpoints';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        EdrTableSchema::createProposalTable(
            self::ALERTS,
            64,
            'guid du poste dans impactScope',
            $keySign,
            $charset,
            $collation,
            'Identifiant Workbench de l alerte (anti-doublon)'
        );
        if (!$DB->tableExists(self::ENDPOINTS)) {
            $DB->doQuery("CREATE TABLE `" . self::ENDPOINTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `agent_guid` varchar(64) NOT NULL DEFAULT '' COMMENT 'agentGuid',
                `computer_name` varchar(255) NOT NULL DEFAULT '' COMMENT 'endpointName',
                `serial` varchar(255) NOT NULL DEFAULT '' COMMENT 'serialNumber',
                `os` varchar(255) NOT NULL DEFAULT '',
                `type` varchar(16) NOT NULL DEFAULT '' COMMENT 'desktop, server',
                `agent_version` varchar(64) NOT NULL DEFAULT '',
                `sensor_status` varchar(16) NOT NULL DEFAULT '' COMMENT 'edrSensor.status, tel que lu',
                `isolation` varchar(16) NOT NULL DEFAULT '' COMMENT 'isolationStatus : on, off, unknown',
                `is_active` tinyint NOT NULL DEFAULT 0 COMMENT 'Protection vue recemment par la console',
                `last_seen` timestamp NULL DEFAULT NULL COMMENT 'lastConnectedDateTime le plus recent',
                `computers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Par numero de serie ou nom exact',
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `agent_guid` (`agent_guid`),
                KEY `computers_id` (`computers_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(TrendVisionOneAlert::class, TrendVisionOneAlert::CRON_NAME, HOUR_TIMESTAMP, [
            'comment' => 'Lit les postes et les nouvelles alertes de Trend Vision One (lecture seule)',
            'mode'    => CronTask::MODE_EXTERNAL,
            'state'   => CronTask::STATE_DISABLE,
        ]);
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::ALERTS);
        $migration->dropTable(self::ENDPOINTS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [TrendVisionOneAlert::class];
    }
}
