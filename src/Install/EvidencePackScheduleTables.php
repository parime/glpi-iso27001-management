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
use GlpiPlugin\Grcmanager\EvidencePackRun;
use GlpiPlugin\Grcmanager\NotificationTargetEvidencePackRun;
use Migration;

/**
 * Issue #2013 : génération planifiée du dossier de preuves.
 *
 * - réglages, un par périmètre (issue #2021 ; aucun au départ) : actif ou non, périmètre, personne
 *   responsable, fréquence, dossiers conservés ;
 * - passages : un par périmètre et par période (clé unique), avec leur résultat ;
 * - lien du dossier vers son passage (0 : dossier généré à la main) ;
 * - action automatique « evidencepack », quotidienne, enregistrée désactivée : elle suit le réglage. En
 *   ligne de commande seulement (voir EvidencePackRun).
 *
 * Les notifications (échec, dossier prêt) sont créées avec les autres (NotificationTemplateDefaults).
 */
final class EvidencePackScheduleTables implements FeatureTables
{
    public const SCHEDULES = 'glpi_plugin_grcmanager_evidencepackschedules';
    public const RUNS = 'glpi_plugin_grcmanager_evidencepackruns';

    /** Colonne de la table des dossiers. */
    public const RUN_FK = 'plugin_grcmanager_evidencepackruns_id';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::SCHEDULES)) {
            $DB->doQuery("CREATE TABLE `" . self::SCHEDULES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `is_active` tinyint NOT NULL DEFAULT 0,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Perimetre du dossier',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Personne responsable',
                `frequency` varchar(16) NOT NULL DEFAULT 'monthly' COMMENT 'weekly, monthly, quarterly, yearly',
                `keep_count` int NOT NULL DEFAULT 6 COMMENT 'Dossiers planifies conserves',
                `users_id_author` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur du reglage',
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `users_id` (`users_id`),
                KEY `users_id_author` (`users_id_author`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::RUNS)) {
            $DB->doQuery("CREATE TABLE `" . self::RUNS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Perimetre du dossier',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Personne responsable',
                `period_start` date DEFAULT NULL COMMENT 'Debut de la periode couverte',
                `status` varchar(16) NOT NULL DEFAULT 'running' COMMENT 'running, done, failed',
                `error` varchar(32) NOT NULL DEFAULT '' COMMENT 'Cause du dernier echec',
                `plugin_grcmanager_evidencepacks_id` int {$keySign} NOT NULL DEFAULT 0,
                `attempts` int NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`entities_id`, `period_start`),
                KEY `users_id` (`users_id`),
                KEY `plugin_grcmanager_evidencepacks_id` (`plugin_grcmanager_evidencepacks_id`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            EvidencePackRun::class,
            EvidencePackRun::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment'   => 'Genere le dossier de preuves planifie',
                'mode'      => CronTask::MODE_EXTERNAL,
                'allowmode' => CronTask::MODE_EXTERNAL,
                'state'     => CronTask::STATE_DISABLE,
            ]
        );
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        // Jouée aussi par EvidencePackTables::migrate(), après la création de la table des dossiers : même
        // colonne à l'installation et à la mise à jour.
        $packs = EvidencePackTables::PACKS;
        if ($DB->tableExists($packs) && !$DB->fieldExists($packs, self::RUN_FK, false)) {
            $migration->addField(
                $packs,
                self::RUN_FK,
                'fkey',
                ['after' => 'users_id', 'comment' => 'Passage planifie, 0 : genere a la main']
            );
            $migration->addKey($packs, self::RUN_FK);
            $migration->migrationOneTable($packs);
        }
    }

    public static function uninstall(Migration $migration): void
    {
        global $DB;

        $migration->dropTable(self::RUNS);
        $migration->dropTable(self::SCHEDULES);
        foreach ([new \Notification(), new \NotificationTemplate()] as $item) {
            foreach (
                $DB->request(['FROM' => $item::getTable(), 'WHERE' => ['itemtype' => EvidencePackRun::class]]) as $row
            ) {
                $item->delete(['id' => $row['id']], true);
            }
        }
    }

    public static function pluginClasses(): array
    {
        return [EvidencePackRun::class, NotificationTargetEvidencePackRun::class];
    }
}
