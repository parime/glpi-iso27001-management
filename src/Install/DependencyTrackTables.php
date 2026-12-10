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
use GlpiPlugin\Grcmanager\DependencyTrack;
use Migration;

/**
 * Issue #1442 : connecteur OWASP Dependency-Track en lecture seule.
 * - PROJECTS : projets actifs lus dans GET /api/v1/project, avec leurs métriques, et l'application
 *   GLPI à laquelle une personne les a rattachés (sur clic, dans l'onglet « SBOM et VEX ») ;
 * - FINDINGS : constats de chaque projet (composant, vulnérabilité, état d'analyse), une ligne par
 *   « matrix » (projet:composant:vulnérabilité), avec le ticket créé sur clic ;
 * - VIOLATIONS : violations des règles (policies) de chaque projet.
 * Aucun secret n'y est stocké. La tâche automatique est enregistrée désactivée.
 */
final class DependencyTrackTables implements FeatureTables
{
    public const PROJECTS = 'glpi_plugin_grcmanager_dependencytrackprojects';
    public const FINDINGS = 'glpi_plugin_grcmanager_dependencytrackfindings';
    public const VIOLATIONS = 'glpi_plugin_grcmanager_dependencytrackviolations';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::PROJECTS)) {
            $DB->doQuery("CREATE TABLE `" . self::PROJECTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `uuid` varchar(36) NOT NULL DEFAULT '',
                `name` varchar(255) NOT NULL DEFAULT '',
                `version` varchar(255) NOT NULL DEFAULT '',
                `classifier` varchar(32) NOT NULL DEFAULT '',
                `is_active` tinyint NOT NULL DEFAULT 1,
                `last_bom_import` timestamp NULL DEFAULT NULL,
                `last_analysis` timestamp NULL DEFAULT NULL,
                `has_metrics` tinyint NOT NULL DEFAULT 0,
                `critical` int NOT NULL DEFAULT 0,
                `high` int NOT NULL DEFAULT 0,
                `medium` int NOT NULL DEFAULT 0,
                `low` int NOT NULL DEFAULT 0,
                `unassigned` int NOT NULL DEFAULT 0,
                `findings_total` int NOT NULL DEFAULT 0,
                `findings_audited` int NOT NULL DEFAULT 0,
                `suppressed` int NOT NULL DEFAULT 0,
                `policy_fail` int NOT NULL DEFAULT 0,
                `policy_warn` int NOT NULL DEFAULT 0,
                `policy_info` int NOT NULL DEFAULT 0,
                `risk_score` decimal(12,2) DEFAULT NULL,
                `appliances_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Application rattachee sur clic',
                `users_id_link` int {$keySign} NOT NULL DEFAULT 0,
                `date_link` timestamp NULL DEFAULT NULL,
                `findings_error` varchar(32) NOT NULL DEFAULT '' COMMENT 'Code d erreur de la derniere lecture',
                `date_read` timestamp NULL DEFAULT NULL COMMENT 'Derniere lecture reussie des constats',
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uuid` (`uuid`),
                KEY `appliances_id` (`appliances_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::FINDINGS)) {
            $DB->doQuery("CREATE TABLE `" . self::FINDINGS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_dependencytrackprojects_id` int {$keySign} NOT NULL DEFAULT 0,
                `component_uuid` varchar(36) NOT NULL DEFAULT '',
                `vulnerability_uuid` varchar(36) NOT NULL DEFAULT '',
                `component_name` varchar(255) NOT NULL DEFAULT '',
                `component_version` varchar(255) NOT NULL DEFAULT '',
                `purl` varchar(255) NOT NULL DEFAULT '',
                `latest_version` varchar(100) NOT NULL DEFAULT '',
                `vuln_id` varchar(100) NOT NULL DEFAULT '',
                `cve_id` varchar(30) NOT NULL DEFAULT '',
                `source` varchar(32) NOT NULL DEFAULT '',
                `title` varchar(255) NOT NULL DEFAULT '',
                `severity` varchar(16) NOT NULL DEFAULT 'UNASSIGNED',
                `cvss` decimal(4,1) DEFAULT NULL,
                `epss` decimal(8,5) DEFAULT NULL,
                `epss_percentile` decimal(8,5) DEFAULT NULL,
                `analysis_state` varchar(20) NOT NULL DEFAULT 'NOT_SET',
                `is_suppressed` tinyint NOT NULL DEFAULT 0,
                `date_attributed` timestamp NULL DEFAULT NULL,
                `tickets_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Ticket cree sur clic',
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `matrix` (
                    `plugin_grcmanager_dependencytrackprojects_id`, `component_uuid`, `vulnerability_uuid`
                ),
                KEY `cve_id` (`cve_id`),
                KEY `severity` (`severity`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::VIOLATIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::VIOLATIONS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_dependencytrackprojects_id` int {$keySign} NOT NULL DEFAULT 0,
                `uuid` varchar(36) NOT NULL DEFAULT '',
                `type` varchar(16) NOT NULL DEFAULT '',
                `violation_state` varchar(8) NOT NULL DEFAULT 'INFO',
                `policy_name` varchar(255) NOT NULL DEFAULT '',
                `condition_subject` varchar(32) NOT NULL DEFAULT '',
                `condition_operator` varchar(40) NOT NULL DEFAULT '',
                `condition_value` varchar(255) NOT NULL DEFAULT '',
                `component_name` varchar(255) NOT NULL DEFAULT '',
                `component_version` varchar(255) NOT NULL DEFAULT '',
                `analysis_state` varchar(16) NOT NULL DEFAULT 'NOT_SET',
                `is_suppressed` tinyint NOT NULL DEFAULT 0,
                `date_occurred` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uuid` (`uuid`),
                KEY `plugin_grcmanager_dependencytrackprojects_id` (`plugin_grcmanager_dependencytrackprojects_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            DependencyTrack::class,
            DependencyTrack::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Lit les projets, constats et violations de Dependency-Track (lecture seule)',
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
        $migration->dropTable(self::PROJECTS);
        $migration->dropTable(self::FINDINGS);
        $migration->dropTable(self::VIOLATIONS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [DependencyTrack::class];
    }
}
