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
use GlpiPlugin\Grcmanager\DocumentAccess;
use GlpiPlugin\Grcmanager\DocumentDownloadLog;
use Migration;

/**
 * Issue #1823 : « Activité d'un compte ». Aucune table propre : la vue lit les tables du cœur
 * (glpi_logs, glpi_events) telles quelles et l'historique des téléchargements du plugin
 * (DocumentAccess). Ce fichier ajoute :
 * - l'index (users_id, date_access) de cet historique, pour lire les téléchargements d'un compte
 *   sur une période sans parcourir la table ;
 * - la tâche quotidienne de suppression des téléchargements notés au-delà de la durée de
 *   conservation (option « tous les documents », sans effet tant qu'elle est décochée).
 */
final class AccountActivityTables implements FeatureTables
{
    public const USER_DATE_KEY = 'users_id_date_access';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        CronTask::Register(
            DocumentDownloadLog::class,
            DocumentDownloadLog::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Supprime les telechargements notes au-dela de la duree de conservation',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        // La table est créée par l'installeur après les fonctionnalités découvertes : l'index est
        // posé dès qu'elle existe (mise à jour, ou installation suivante).
        if ($DB->tableExists(DocumentAccess::TABLE)) {
            $migration->addKey(DocumentAccess::TABLE, ['users_id', 'date_access'], self::USER_DATE_KEY);
        }
    }

    public static function uninstall(Migration $migration): void
    {
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [DocumentDownloadLog::class];
    }
}
