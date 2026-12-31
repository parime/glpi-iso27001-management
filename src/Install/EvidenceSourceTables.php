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
use GlpiPlugin\Grcmanager\Config\EvidenceSourceSettings;
use GlpiPlugin\Grcmanager\EvidenceSource;
use Migration;

/**
 * Issue #1449 : source surveillée d'une preuve (dossier du serveur ou bibliothèque SharePoint), une
 * ligne par validité de preuve (issue #145), avec le dernier fichier accepté ou écarté, le
 * renouvellement proposé et le dernier document importé (issue #2021). Tâche automatique
 * « evidencesourcewatch », désactivée par défaut. Créée si absente à chaque installation ou mise à jour,
 * supprimée à la désinstallation.
 */
final class EvidenceSourceTables implements FeatureTables
{
    public const SOURCES = 'glpi_plugin_grcmanager_evidencesources';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::SOURCES)) {
            $DB->doQuery("CREATE TABLE `" . self::SOURCES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_evidences_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Validite de preuve',
                `source_type` varchar(16) NOT NULL DEFAULT '' COMMENT 'folder, sharepoint',
                `folder` varchar(255) NOT NULL DEFAULT '' COMMENT 'Relatif au dossier des preuves',
                `site_url` varchar(255) NOT NULL DEFAULT '',
                `library` varchar(255) NOT NULL DEFAULT '',
                `library_folder` varchar(255) NOT NULL DEFAULT '',
                `validity_days` int NOT NULL DEFAULT 365,
                `acknowledged_date` timestamp NULL DEFAULT NULL COMMENT 'Dernier fichier accepte ou ecarte',
                `proposed_name` varchar(255) NOT NULL DEFAULT '',
                `proposed_size` bigint NOT NULL DEFAULT 0,
                `proposed_date` timestamp NULL DEFAULT NULL COMMENT 'Fichier propose, null : aucune proposition',
                `documents_id_imported` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Dernier fichier importe',
                `last_check` timestamp NULL DEFAULT NULL,
                `last_error` varchar(32) NOT NULL DEFAULT '',
                `ignored_count` int NOT NULL DEFAULT 0 COMMENT 'Fichiers ecartes (type ou taille)',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `plugin_grcmanager_evidences_id` (`plugin_grcmanager_evidences_id`),
                KEY `source_type` (`source_type`),
                KEY `proposed_date` (`proposed_date`),
                KEY `documents_id_imported` (`documents_id_imported`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            EvidenceSource::class,
            EvidenceSourceSettings::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Propose le renouvellement des preuves dont la source a un nouveau fichier',
                'mode'    => CronTask::MODE_EXTERNAL,
                'state'   => CronTask::STATE_DISABLE,
            ]
        );
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        // Issue #2021 : document importé depuis la source, sur clic.
        if ($DB->tableExists(self::SOURCES) && !$DB->fieldExists(self::SOURCES, 'documents_id_imported', false)) {
            $migration->addField(
                self::SOURCES,
                'documents_id_imported',
                'fkey',
                ['after' => 'proposed_date', 'comment' => 'Dernier fichier importe']
            );
            $migration->addKey(self::SOURCES, 'documents_id_imported');
            $migration->migrationOneTable(self::SOURCES);
        }
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::SOURCES);
    }

    public static function pluginClasses(): array
    {
        return [EvidenceSource::class];
    }
}
