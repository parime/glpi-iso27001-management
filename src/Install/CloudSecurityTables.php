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

use GlpiPlugin\Grcmanager\CloudSecurity;
use Migration;

/**
 * Issue #857 : sécurité du cloud public d'après les rapports importés de Prowler (JSON-OCSF) et de
 * ScoutSuite. Comptes cloud (fournisseur, identifiant, fournisseur GLPI lié), imports (journal par
 * fichier et par compte) et constats en échec suivis d'un import à l'autre. Le fichier lui-même
 * n'est jamais gardé. Créées si absentes (rejouable), supprimées à la désinstallation.
 */
final class CloudSecurityTables implements FeatureTables
{
    public const ACCOUNTS = 'glpi_plugin_grcmanager_cloudaccounts';

    public const IMPORTS = 'glpi_plugin_grcmanager_cloudimports';

    public const FINDINGS = 'glpi_plugin_grcmanager_cloudfindings';

    public const ACCOUNT_FK = 'plugin_grcmanager_cloudaccounts_id';

    public const IMPORT_FK = 'plugin_grcmanager_cloudimports_id';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::ACCOUNTS)) {
            $DB->doQuery("CREATE TABLE `" . self::ACCOUNTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `provider` varchar(32) NOT NULL DEFAULT '',
                `account_uid` varchar(255) NOT NULL DEFAULT '',
                `name` varchar(255) NOT NULL DEFAULT '',
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0,
                `last_scan` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`entities_id`, `provider`, `account_uid`),
                KEY `suppliers_id` (`suppliers_id`),
                KEY `last_scan` (`last_scan`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::IMPORTS)) {
            $DB->doQuery("CREATE TABLE `" . self::IMPORTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `" . self::ACCOUNT_FK . "` int {$keySign} NOT NULL DEFAULT 0,
                `tool` varchar(32) NOT NULL DEFAULT '',
                `scan_date` timestamp NULL DEFAULT NULL,
                `file_name` varchar(255) NOT NULL DEFAULT '',
                `file_sha256` char(64) NOT NULL DEFAULT '',
                `pass_count` int NOT NULL DEFAULT 0,
                `fail_count` int NOT NULL DEFAULT 0,
                `manual_count` int NOT NULL DEFAULT 0,
                `muted_count` int NOT NULL DEFAULT 0,
                `critical_count` int NOT NULL DEFAULT 0,
                `high_count` int NOT NULL DEFAULT 0,
                `medium_count` int NOT NULL DEFAULT 0,
                `low_count` int NOT NULL DEFAULT 0,
                `info_count` int NOT NULL DEFAULT 0,
                `new_count` int NOT NULL DEFAULT 0,
                `still_count` int NOT NULL DEFAULT 0,
                `resolved_count` int NOT NULL DEFAULT 0,
                `is_truncated` tinyint NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_import` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `" . self::ACCOUNT_FK . "` (`" . self::ACCOUNT_FK . "`),
                KEY `file_sha256` (`file_sha256`),
                KEY `scan_date` (`scan_date`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::FINDINGS)) {
            $DB->doQuery("CREATE TABLE `" . self::FINDINGS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `" . self::ACCOUNT_FK . "` int {$keySign} NOT NULL DEFAULT 0,
                `" . self::IMPORT_FK . "` int {$keySign} NOT NULL DEFAULT 0,
                `tool` varchar(32) NOT NULL DEFAULT '',
                `finding_key` char(64) NOT NULL DEFAULT '',
                `check_id` varchar(255) NOT NULL DEFAULT '',
                `title` varchar(255) NOT NULL DEFAULT '',
                `service` varchar(64) NOT NULL DEFAULT '',
                `region` varchar(64) NOT NULL DEFAULT '',
                `resource_uid` varchar(500) NOT NULL DEFAULT '',
                `resource_name` varchar(255) NOT NULL DEFAULT '',
                `resource_type` varchar(128) NOT NULL DEFAULT '',
                `resource_count` int NOT NULL DEFAULT 1,
                `resource_sample` text,
                `severity` varchar(16) NOT NULL DEFAULT 'info',
                `frameworks` text,
                `iso_controls` varchar(255) NOT NULL DEFAULT '',
                `detail` text,
                `risk` text,
                `remediation` text,
                `first_seen` timestamp NULL DEFAULT NULL,
                `opened_at` timestamp NULL DEFAULT NULL,
                `last_seen` timestamp NULL DEFAULT NULL,
                `is_resolved` tinyint NOT NULL DEFAULT 0,
                `date_resolved` timestamp NULL DEFAULT NULL,
                `itemtype` varchar(100) NOT NULL DEFAULT '',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `finding_key` (`entities_id`, `finding_key`),
                KEY `" . self::ACCOUNT_FK . "` (`" . self::ACCOUNT_FK . "`),
                KEY `" . self::IMPORT_FK . "` (`" . self::IMPORT_FK . "`),
                KEY `is_resolved` (`is_resolved`),
                KEY `severity` (`severity`),
                KEY `resource_name` (`resource_name`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::FINDINGS);
        $migration->dropTable(self::IMPORTS);
        $migration->dropTable(self::ACCOUNTS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [CloudSecurity::class];
    }
}
