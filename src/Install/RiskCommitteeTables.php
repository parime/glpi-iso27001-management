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
use GlpiPlugin\Grcmanager\RiskCommitteeReport;
use GlpiPlugin\Grcmanager\RiskIndicatorSavedSearch;
use Migration;

/**
 * Issue #1184 : KRI alimentés par une recherche enregistrée de GLPI et rapport trimestriel au
 * comité de direction.
 *
 * - Lien d'un KRI vers sa recherche enregistrée et la personne qui mesure (une ligne par KRI, à
 *   côté de la table des KRI pour ne pas toucher à sa création dans Installer.php).
 * - Instantané trimestriel des risques et des KRI par entité (périmètre : l'entité et ses
 *   sous-entités), tenu à jour chaque jour par la tâche « riskcommitteesnapshot » jusqu'à la fin du
 *   trimestre : celui d'un trimestre passé est donc l'état de son dernier jour.
 *
 * Tables créées à l'installation comme à la mise à jour (même définition), supprimées à la
 * désinstallation.
 */
final class RiskCommitteeTables implements FeatureTables
{
    public const SNAPSHOTS = 'glpi_plugin_grcmanager_riskcommitteesnapshots';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(RiskIndicatorSavedSearch::TABLE)) {
            $DB->doQuery("CREATE TABLE `" . RiskIndicatorSavedSearch::TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_riskindicators_id` int {$keySign} NOT NULL DEFAULT 0,
                `savedsearches_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Recherche enregistree de GLPI',
                `users_id` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Personne qui mesure : la recherche est executee avec ses droits',
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `plugin_grcmanager_riskindicators_id` (`plugin_grcmanager_riskindicators_id`),
                KEY `savedsearches_id` (`savedsearches_id`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::SNAPSHOTS)) {
            $DB->doQuery("CREATE TABLE `" . self::SNAPSHOTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Perimetre : l entite et ses sous-entites',
                `quarter` varchar(7) NOT NULL DEFAULT '' COMMENT 'Trimestre AAAA-Qn',
                `snapshot_date` date DEFAULT NULL COMMENT 'Jour du dernier releve du trimestre',
                `data` longtext COMMENT 'Indicateurs du trimestre (JSON)',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `entities_quarter` (`entities_id`, `quarter`),
                KEY `quarter` (`quarter`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            RiskCommitteeReport::class,
            RiskCommitteeReport::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Tient a jour l instantane trimestriel des risques et des KRI pour le comite de direction',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(RiskIndicatorSavedSearch::TABLE);
        $migration->dropTable(self::SNAPSHOTS);
    }

    public static function pluginClasses(): array
    {
        return [RiskCommitteeReport::class];
    }
}
