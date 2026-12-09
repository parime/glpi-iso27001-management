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
use GlpiPlugin\Grcmanager\SophosCentralAlert;
use Migration;

/**
 * Issue #850 : connecteur Sophos Central en lecture seule, sur le modèle de SentinelOne (#707).
 * - ALERTS : alertes proposées comme incidents (même structure que les propositions SentinelOne) ;
 * - ENDPOINTS : postes protégés lus dans GET /endpoint/v1/endpoints, rapprochés des ordinateurs
 *   GLPI, avec leur état de protection (santé, protection contre la falsification, version de
 *   l'agent, dernier contact). Aucun secret n'y est stocké.
 * La tâche automatique de lecture est enregistrée désactivée (un réglage existant est gardé).
 */
final class SophosCentralTables implements FeatureTables
{
    public const ALERTS = 'glpi_plugin_grcmanager_sophoscentralalerts';
    public const ENDPOINTS = 'glpi_plugin_grcmanager_sophoscentralendpoints';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::ALERTS)) {
            $DB->doQuery("CREATE TABLE `" . self::ALERTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `external_id` varchar(64) NOT NULL DEFAULT '' COMMENT 'Identifiant Sophos de l alerte (anti-doublon)',
                `kind` varchar(10) NOT NULL DEFAULT 'alert',
                `name` varchar(255) NOT NULL DEFAULT '',
                `detected_at` timestamp NULL DEFAULT NULL,
                `severity` varchar(10) NOT NULL DEFAULT 'minor',
                `hostname` varchar(255) NOT NULL DEFAULT '',
                `username` varchar(255) NOT NULL DEFAULT '',
                `agent_id` varchar(64) NOT NULL DEFAULT '' COMMENT 'managedAgent.id = identifiant du poste',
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
        if (!$DB->tableExists(self::ENDPOINTS)) {
            $DB->doQuery("CREATE TABLE `" . self::ENDPOINTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `endpoint_id` varchar(64) NOT NULL DEFAULT '',
                `computer_name` varchar(255) NOT NULL DEFAULT '' COMMENT 'hostname',
                `serial` varchar(255) NOT NULL DEFAULT '' COMMENT 'serialNumber (Mac seulement selon Sophos)',
                `os` varchar(255) NOT NULL DEFAULT '',
                `type` varchar(16) NOT NULL DEFAULT '' COMMENT 'computer, server',
                `health` varchar(16) NOT NULL DEFAULT '' COMMENT 'health.overall : good, suspicious, bad, unknown',
                `threats_health` varchar(16) NOT NULL DEFAULT '',
                `services_health` varchar(16) NOT NULL DEFAULT '',
                `tamper_protection` tinyint DEFAULT NULL COMMENT 'tamperProtectionEnabled, NULL si absent',
                `agent_version` varchar(64) NOT NULL DEFAULT '' COMMENT 'assignedProducts coreAgent',
                `products` varchar(255) NOT NULL DEFAULT '',
                `is_active` tinyint NOT NULL DEFAULT 0 COMMENT 'Vu par Sophos Central recemment',
                `last_seen` timestamp NULL DEFAULT NULL,
                `computers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Par numero de serie ou nom exact',
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `endpoint_id` (`endpoint_id`),
                KEY `computers_id` (`computers_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            SophosCentralAlert::class,
            SophosCentralAlert::CRON_NAME,
            HOUR_TIMESTAMP,
            [
                'comment' => 'Lit les postes et les nouvelles alertes de Sophos Central (lecture seule)',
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
        $migration->dropTable(self::ENDPOINTS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [SophosCentralAlert::class];
    }
}
