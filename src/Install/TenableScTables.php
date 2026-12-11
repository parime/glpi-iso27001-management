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
use GlpiPlugin\Grcmanager\TenableSc;
use Migration;

/**
 * Issue #1480 : connecteur Tenable Security Center en lecture seule.
 * - HOSTS : hôtes lus dans GET /rest/hosts, avec l'ordinateur GLPI rapproché (nom ou adresse IP),
 *   pour montrer les machines analysées absentes de l'inventaire.
 * Les vulnérabilités ne sont pas ici : elles vont dans les tables des rapports de scanners
 * (ScannerImportTables, outil « tenablesc »), avec leur suivi, leurs tickets et la Sécurité 360°.
 * Aucun secret n'y est stocké. La tâche automatique est enregistrée désactivée.
 */
final class TenableScTables implements FeatureTables
{
    public const HOSTS = 'glpi_plugin_grcmanager_tenableschosts';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::HOSTS)) {
            $DB->doQuery("CREATE TABLE `" . self::HOSTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `uuid` varchar(36) NOT NULL DEFAULT '',
                `name` varchar(255) NOT NULL DEFAULT '',
                `ip` varchar(64) NOT NULL DEFAULT '',
                `os` varchar(255) NOT NULL DEFAULT '',
                `mac` varchar(64) NOT NULL DEFAULT '',
                `netbios` varchar(255) NOT NULL DEFAULT '',
                `system_type` varchar(64) NOT NULL DEFAULT '',
                `first_seen` timestamp NULL DEFAULT NULL,
                `last_seen` timestamp NULL DEFAULT NULL,
                `computers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Ordinateur rapproche (nom ou IP)',
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uuid` (`uuid`),
                KEY `entities_id` (`entities_id`),
                KEY `computers_id` (`computers_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            TenableSc::class,
            TenableSc::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Lit les vulnerabilites et les hotes de Tenable Security Center (lecture seule)',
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
        $migration->dropTable(self::HOSTS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [TenableSc::class];
    }
}
