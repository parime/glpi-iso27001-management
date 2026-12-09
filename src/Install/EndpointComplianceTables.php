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
use GlpiPlugin\Grcmanager\EndpointCompliance;
use Migration;

/**
 * Issue #839 : dernière lecture de Microsoft Intune et de Microsoft Defender for Endpoint
 * (photographie, lecture seule), un poste par ligne. Une lecture complète d'une source remplace la
 * précédente de cette source. Ligne rattachée à l'entité de l'ordinateur GLPI rapproché, sinon à
 * l'entité racine (non récursive). Aucun secret ni compte utilisateur n'y est stocké. Créée si
 * absente (rejouable), supprimée à la désinstallation ; tâche automatique enregistrée désactivée.
 */
final class EndpointComplianceTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_endpointdevices';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite de l ordinateur rapproche',
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `source` varchar(16) NOT NULL DEFAULT '' COMMENT 'intune ou defender',
                `device_key` varchar(255) NOT NULL DEFAULT '' COMMENT 'Identifiant dans la source',
                `name` varchar(255) NOT NULL DEFAULT '',
                `serial` varchar(255) NOT NULL DEFAULT '',
                `aad_device_id` varchar(64) NOT NULL DEFAULT '' COMMENT 'Identifiant de l appareil Entra ID',
                `os` varchar(255) NOT NULL DEFAULT '',
                `os_version` varchar(255) NOT NULL DEFAULT '',
                `computers_id` int {$keySign} NOT NULL DEFAULT 0,
                `compliance` varchar(32) NOT NULL DEFAULT '' COMMENT 'complianceState Intune',
                `is_encrypted` tinyint DEFAULT NULL COMMENT 'isEncrypted Intune, NULL inconnu',
                `owner_type` varchar(16) NOT NULL DEFAULT '',
                `date_last_sync` timestamp NULL DEFAULT NULL COMMENT 'Synchronisation Intune ou rapport Defender',
                `health_status` varchar(64) NOT NULL DEFAULT '',
                `exposure_level` varchar(16) NOT NULL DEFAULT '',
                `risk_score` varchar(16) NOT NULL DEFAULT '',
                `onboarding_status` varchar(32) NOT NULL DEFAULT '',
                `vuln_total` int NOT NULL DEFAULT 0,
                `vuln_critical` int NOT NULL DEFAULT 0,
                `vuln_high` int NOT NULL DEFAULT 0,
                `vuln_medium` int NOT NULL DEFAULT 0,
                `vuln_low` int NOT NULL DEFAULT 0,
                `cves` text COMMENT 'CVE les plus graves, separees par des virgules',
                `date_import` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `source_device` (`source`, `device_key`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `computers_id` (`computers_id`),
                KEY `aad_device_id` (`aad_device_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            EndpointCompliance::class,
            EndpointCompliance::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Lit la conformite des postes dans Intune et Defender for Endpoint (lecture seule)',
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
        $migration->dropTable(self::TABLE);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [];
    }
}
