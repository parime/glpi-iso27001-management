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
use GlpiPlugin\Grcmanager\NotificationTargetScanFolder;
use GlpiPlugin\Grcmanager\ScanFolder;
use Migration;

/**
 * Issue #2017 : dossiers surveillés des rapports de tests d'intrusion (voir \GlpiPlugin\Grcmanager\ScanFolder).
 *
 * - FOLDERS : réglage de chaque dossier (chemin, entité, test d'intrusion, sort du fichier lu) et bilan de
 *   sa dernière lecture ; « notified_error » : échec du dossier déjà signalé.
 * - FILES : journal des fichiers lus, avec leur empreinte et leur résultat. Un fichier connu n'est relu que
 *   s'il a changé ; son contenu n'est pas gardé.
 *
 * Tâche automatique « scanfolder », toutes les heures, en mode CLI seulement, enregistrée désactivée : elle suit
 * les réglages. Tables créées si absentes (rejouable), supprimées avec la notification et son modèle à la
 * désinstallation.
 */
final class ScanFolderTables implements FeatureTables
{
    public const FOLDERS = 'glpi_plugin_grcmanager_scanfolders';

    public const FILES = 'glpi_plugin_grcmanager_scanfolderfiles';

    public const FK = 'plugin_grcmanager_scanfolders_id';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $event = ScannerImportTables::EVENT_FK;
        $import = ScannerImportTables::FK;
        if (!$DB->tableExists(self::FOLDERS)) {
            $DB->doQuery("CREATE TABLE `" . self::FOLDERS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite des constats',
                `name` varchar(255) NOT NULL DEFAULT '',
                `folder` varchar(255) NOT NULL DEFAULT '' COMMENT 'Chemin absolu sur le serveur',
                `{$event}` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Test d intrusion rattache',
                `after_read` varchar(16) NOT NULL DEFAULT 'keep' COMMENT 'keep ou move',
                `is_active` tinyint NOT NULL DEFAULT 0,
                `last_run` timestamp NULL DEFAULT NULL,
                `last_error` varchar(32) NOT NULL DEFAULT '',
                `last_files` int NOT NULL DEFAULT 0,
                `last_refused` int NOT NULL DEFAULT 0,
                `last_waiting` int NOT NULL DEFAULT 0,
                `notified_error` varchar(32) NOT NULL DEFAULT '' COMMENT 'Echec deja signale',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `name` (`name`),
                KEY `{$event}` (`{$event}`),
                KEY `is_active` (`is_active`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::FILES)) {
            $DB->doQuery("CREATE TABLE `" . self::FILES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `" . self::FK . "` int {$keySign} NOT NULL DEFAULT 0,
                `file_name` varchar(255) NOT NULL DEFAULT '',
                `version` varchar(64) NOT NULL DEFAULT '' COMMENT 'Taille et dates du fichier lu',
                `file_sha256` char(64) NOT NULL DEFAULT '',
                `status` varchar(16) NOT NULL DEFAULT '' COMMENT 'reading, imported, same ou refused',
                `reason` varchar(32) NOT NULL DEFAULT '',
                `is_moved` tinyint NOT NULL DEFAULT 0,
                `{$import}` int {$keySign} NOT NULL DEFAULT 0,
                `finding_count` int NOT NULL DEFAULT 0,
                `new_count` int NOT NULL DEFAULT 0,
                `resolved_count` int NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `" . self::FK . "` (`" . self::FK . "`),
                KEY `file_sha256` (`file_sha256`),
                KEY `{$import}` (`{$import}`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::register(ScanFolder::class, ScanFolder::CRON_NAME, HOUR_TIMESTAMP, [
            'comment'   => 'Lit les rapports de tests d intrusion deposes dans les dossiers surveilles',
            'mode'      => CronTask::MODE_EXTERNAL,
            'allowmode' => CronTask::MODE_EXTERNAL,
            'state'     => CronTask::STATE_DISABLE,
        ]);
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        global $DB;

        $migration->dropTable(self::FILES);
        $migration->dropTable(self::FOLDERS);
        $notification = new \Notification();
        $where = ['itemtype' => ScanFolder::class];
        foreach ($DB->request(['FROM' => 'glpi_notifications', 'WHERE' => $where]) as $row) {
            $notification->delete(['id' => $row['id']], true);
        }
        $template = new \NotificationTemplate();
        foreach ($DB->request(['FROM' => 'glpi_notificationtemplates', 'WHERE' => $where]) as $row) {
            $template->delete(['id' => $row['id']], true);
        }
    }

    public static function pluginClasses(): array
    {
        return [ScanFolder::class, NotificationTargetScanFolder::class];
    }
}
