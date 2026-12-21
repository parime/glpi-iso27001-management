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
 * Issue #1447 : analyses d'infrastructure as code (Checkov, KICS, Trivy, SARIF) importées pour une
 * application du registre, affichées avec la sécurité du code (#858).
 * - IMPORTS : un rapport importé (outil, fichier, empreinte du fichier, date de l'analyse, bilan :
 *   apparus, toujours présents, corrigés) ;
 * - FINDINGS : un constat suivi d'un rapport à l'autre (ouvert ou corrigé), sans aucun extrait de code.
 * L'entité est celle de l'application (jointure sur glpi_appliances). Créées si absentes (rejouable),
 * supprimées à la désinstallation.
 */
final class IacScanTables implements FeatureTables
{
    public const IMPORTS = 'glpi_plugin_grcmanager_iacimports';
    public const FINDINGS = 'glpi_plugin_grcmanager_iacfindings';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::IMPORTS)) {
            $DB->doQuery("CREATE TABLE `" . self::IMPORTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `appliances_id` int {$keySign} NOT NULL DEFAULT 0,
                `tool` varchar(32) NOT NULL DEFAULT '' COMMENT 'checkov, kics, trivy, sarif-<outil>',
                `tool_label` varchar(64) NOT NULL DEFAULT '' COMMENT 'Nom et version lus dans le rapport',
                `file_name` varchar(255) NOT NULL DEFAULT '',
                `file_hash` char(64) NOT NULL DEFAULT '' COMMENT 'SHA-256 du fichier : meme rapport refuse',
                `scan_date` timestamp NULL DEFAULT NULL COMMENT 'Date de l analyse lue dans le rapport',
                `finding_count` int NOT NULL DEFAULT 0,
                `new_count` int NOT NULL DEFAULT 0 COMMENT 'Apparus ou reapparus',
                `still_count` int NOT NULL DEFAULT 0,
                `fixed_count` int NOT NULL DEFAULT 0,
                `truncated` tinyint NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_import` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `appliances_id` (`appliances_id`),
                KEY `tool` (`tool`),
                KEY `scan_date` (`scan_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::FINDINGS)) {
            $DB->doQuery("CREATE TABLE `" . self::FINDINGS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `appliances_id` int {$keySign} NOT NULL DEFAULT 0,
                `tool` varchar(32) NOT NULL DEFAULT '',
                `finding_key` char(64) NOT NULL DEFAULT '' COMMENT 'Identite stable du constat',
                `rule_id` varchar(128) NOT NULL DEFAULT '',
                `title` varchar(255) NOT NULL DEFAULT '',
                `severity` varchar(16) NOT NULL DEFAULT '' COMMENT 'critical, high, medium, low',
                `file_path` varchar(255) NOT NULL DEFAULT '',
                `resource` varchar(255) NOT NULL DEFAULT '',
                `line` int NOT NULL DEFAULT 0,
                `message` varchar(255) NOT NULL DEFAULT '',
                `url` text COMMENT 'Documentation de la regle',
                `status` varchar(16) NOT NULL DEFAULT 'open' COMMENT 'open, fixed',
                `first_seen` timestamp NULL DEFAULT NULL COMMENT 'Apparition (ou reapparition)',
                `last_seen` timestamp NULL DEFAULT NULL,
                `date_fixed` timestamp NULL DEFAULT NULL,
                `first_import_id` int {$keySign} NOT NULL DEFAULT 0,
                `last_import_id` int {$keySign} NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `finding` (`appliances_id`, `tool`, `finding_key`),
                KEY `status` (`status`),
                KEY `severity` (`severity`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::IMPORTS);
        $migration->dropTable(self::FINDINGS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [];
    }
}
