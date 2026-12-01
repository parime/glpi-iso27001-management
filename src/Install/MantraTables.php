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
use GlpiPlugin\Grcmanager\MantraAwareness;
use Migration;

/**
 * Issue #1225 : connecteur Mantra (LibraCyber), en lecture seule.
 * - LINKS : correspondance entre une leçon Mantra et la formation du plugin qui la suit, ou entre un
 *   mois de simulations et la campagne d'hameçonnage du plugin (avec l'empreinte des lignes
 *   importées, pour ne réimporter qu'un mois qui a changé) ;
 * - USERS : avancement global de chaque personne (statut et compteurs de leçons), rapprochée d'un
 *   utilisateur GLPI par adresse électronique ; l'adresse n'est gardée que pour une personne non
 *   rapprochée, à corriger. Ni nom, ni langue, ni service.
 * Les participations et résultats eux-mêmes vont dans les tables existantes des formations et des
 * simulations d'hameçonnage. Aucun secret n'y est stocké. Créées si absentes (rejouable),
 * supprimées à la désinstallation. La tâche automatique est enregistrée désactivée.
 */
final class MantraTables implements FeatureTables
{
    public const LINKS = 'glpi_plugin_grcmanager_mantralinks';
    public const USERS = 'glpi_plugin_grcmanager_mantrausers';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $suffix = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        if (!$DB->tableExists(self::LINKS)) {
            $DB->doQuery("CREATE TABLE `" . self::LINKS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `kind` varchar(16) NOT NULL DEFAULT '' COMMENT 'lesson ou month',
                `external_key` varchar(64) NOT NULL DEFAULT '' COMMENT 'Identifiant de lecon ou mois AAAA-MM',
                `items_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Formation ou campagne du plugin',
                `fingerprint` varchar(64) NOT NULL DEFAULT '' COMMENT 'Empreinte des lignes importees',
                `date_sync` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`kind`, `external_key`),
                KEY `items_id` (`items_id`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::USERS)) {
            $DB->doQuery("CREATE TABLE `" . self::USERS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite du connecteur',
                `is_recursive` tinyint NOT NULL DEFAULT 1,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT '0 = personne non rapprochee',
                `identifier` varchar(255) NOT NULL DEFAULT ''
                    COMMENT 'Adresse, gardee seulement si non rapprochee',
                `mantra_user_id` int {$keySign} NOT NULL DEFAULT 0,
                `status` varchar(16) NOT NULL DEFAULT '' COMMENT 'on_track, not_started, drop_off, not_set_up',
                `subscribed_count` int NOT NULL DEFAULT 0,
                `completed_subscribed_count` int NOT NULL DEFAULT 0,
                `completed_count` int NOT NULL DEFAULT 0,
                `last_activity_date` date DEFAULT NULL,
                `last_completion_date` date DEFAULT NULL,
                `date_sync` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `users_id` (`users_id`),
                KEY `status` (`status`)
            ) {$suffix}");
        }

        CronTask::Register(
            MantraAwareness::class,
            MantraAwareness::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Lit les formations et simulations d hameconnage de Mantra (lecture seule)',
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
        $migration->dropTable(self::LINKS);
        $migration->dropTable(self::USERS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [];
    }
}
