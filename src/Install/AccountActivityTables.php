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
use GlpiPlugin\Grcmanager\AccountActivity;
use GlpiPlugin\Grcmanager\DocumentDownload;
use Migration;

/**
 * Issue #1823 : activité d'un compte dans GLPI (voir \GlpiPlugin\Grcmanager\AccountActivity).
 *
 * La vue lit l'historique natif et le journal des événements du cœur tels quels, sans copie. Seul
 * le journal facultatif des téléchargements de documents (DOWNLOADS, désactivé par défaut) a sa
 * table : document, compte, adresse IP et date ; tâche quotidienne « documentdownloadretention »
 * qui supprime les lignes au-delà de la durée de conservation.
 */
final class AccountActivityTables implements FeatureTables
{
    public const DOWNLOADS = 'glpi_plugin_grcmanager_documentdownloads';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::DOWNLOADS)) {
            $DB->doQuery("CREATE TABLE `" . self::DOWNLOADS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `documents_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `ip` varchar(45) NOT NULL DEFAULT '',
                `date_download` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `users_date` (`users_id`, `date_download`),
                KEY `documents_id` (`documents_id`),
                KEY `date_download` (`date_download`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            DocumentDownload::class,
            DocumentDownload::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Supprime les telechargements de documents notes au-dela de la duree de conservation',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::DOWNLOADS);
    }

    public static function pluginClasses(): array
    {
        return [AccountActivity::class, DocumentDownload::class];
    }
}
