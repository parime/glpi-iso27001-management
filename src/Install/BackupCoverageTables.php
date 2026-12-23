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
use GlpiPlugin\Grcmanager\BackupCoverage;
use Migration;

/**
 * Issue #838 : couverture des sauvegardes.
 *
 * - HOSTS : machines sauvegardées, lues par le connecteur Veeam ou importées par CSV (Acronis,
 *   Commvault, Synology, Proxmox Backup Server…) : nom, adresse, travail, dernière sauvegarde
 *   réussie, dernière tentative et son résultat. Une lecture ou un import remplace les lignes du
 *   même outil dans la même entité (photographie). Aucun contenu sauvegardé n'est lu. Le
 *   rapprochement avec les actifs GLPI se fait à la lecture.
 * - JOBS : état des travaux de sauvegarde lus par le connecteur Veeam (dernier résultat).
 *
 * Issue #1452 : import planifié depuis un dossier surveillé (origine « folder », nom du fichier
 * gardé pour la provenance) et ordinateur GLPI donné par le fichier (computers_id, vérifié à
 * l'import, prioritaire sur le nom et l'adresse). Tâche automatique « backupcoverageimport »,
 * désactivée par défaut.
 *
 * Issue #1637 : RUNS, historique des exécutions (une ligne par exécution importée : date, début,
 * durée, résultat, taille, outil, travail, machine et actif reconnu à l'import). Il complète la
 * photographie sans la remplacer ; identifiant d'exécution unique (run_key) pour ne pas doubler une
 * exécution quand le même export est rejoué ; purgé au-delà de la durée de conservation réglée.
 *
 * Issue #1618 : nature d'une ligne de HOSTS (kind) : sauvegarde principale (backup, défaut) ou copie
 * hors ligne (offline_copy, bande). Les lignes d'avant la colonne restent des sauvegardes principales.
 *
 * Tables créées si absentes (rejouable), supprimées à la désinstallation ; découvertes par
 * FeatureTablesRegistry (aucune ligne dans Installer.php).
 */
final class BackupCoverageTables implements FeatureTables
{
    public const HOSTS = 'glpi_plugin_grcmanager_backuphosts';

    public const JOBS = 'glpi_plugin_grcmanager_backupjobs';

    public const RUNS = 'glpi_plugin_grcmanager_backupruns';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::HOSTS)) {
            $DB->doQuery("CREATE TABLE `" . self::HOSTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite active lors de l import',
                `source` varchar(32) NOT NULL DEFAULT 'other' COMMENT 'Outil de sauvegarde',
                `origin` varchar(16) NOT NULL DEFAULT 'csv' COMMENT 'csv ou api (connecteur)',
                `host` varchar(255) NOT NULL DEFAULT '' COMMENT 'Machine sauvegardee',
                `ip` varchar(64) NOT NULL DEFAULT '',
                `computers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Ordinateur donne par le fichier, verifie',
                `kind` varchar(16) NOT NULL DEFAULT 'backup' COMMENT 'backup ou offline_copy',
                `job` varchar(255) NOT NULL DEFAULT '' COMMENT 'Travail de sauvegarde',
                `last_success` timestamp NULL DEFAULT NULL COMMENT 'Derniere sauvegarde reussie',
                `last_attempt` timestamp NULL DEFAULT NULL COMMENT 'Derniere tentative',
                `last_result` varchar(16) NOT NULL DEFAULT 'unknown',
                `users_id_import` int {$keySign} NOT NULL DEFAULT 0,
                `file_name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Fichier du dossier surveille',
                `date_import` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `source` (`source`),
                KEY `host` (`host`),
                KEY `computers_id` (`computers_id`),
                KEY `users_id_import` (`users_id_import`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::JOBS)) {
            $DB->doQuery("CREATE TABLE `" . self::JOBS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `source` varchar(32) NOT NULL DEFAULT 'veeam',
                `name` varchar(255) NOT NULL DEFAULT '',
                `type` varchar(64) NOT NULL DEFAULT '',
                `last_run` timestamp NULL DEFAULT NULL,
                `last_result` varchar(16) NOT NULL DEFAULT 'unknown',
                `objects` int NOT NULL DEFAULT 0 COMMENT 'Objets proteges par le travail',
                `date_import` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `source` (`source`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::RUNS)) {
            $DB->doQuery("CREATE TABLE `" . self::RUNS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `source` varchar(32) NOT NULL DEFAULT 'other' COMMENT 'Outil de sauvegarde',
                `origin` varchar(16) NOT NULL DEFAULT 'csv' COMMENT 'csv, folder ou api',
                `host` varchar(255) NOT NULL DEFAULT '' COMMENT 'Machine sauvegardee',
                `ip` varchar(64) NOT NULL DEFAULT '',
                `computers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Ordinateur donne par le fichier, verifie',
                `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'Actif reconnu a l import',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `job` varchar(255) NOT NULL DEFAULT '' COMMENT 'Travail de sauvegarde',
                `run_date` timestamp NULL DEFAULT NULL COMMENT 'Fin, ou seule date connue',
                `started_at` timestamp NULL DEFAULT NULL,
                `duration_seconds` int unsigned NULL DEFAULT NULL,
                `result` varchar(16) NOT NULL DEFAULT 'unknown',
                `size_bytes` bigint unsigned NULL DEFAULT NULL,
                `run_key` char(64) NOT NULL DEFAULT '' COMMENT 'Identifiant de l execution (dedoublonnage)',
                `file_name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Fichier du dossier surveille',
                `date_import` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `run_key` (`run_key`),
                KEY `entities_id` (`entities_id`),
                KEY `item` (`itemtype`, `items_id`),
                KEY `host` (`host`),
                KEY `computers_id` (`computers_id`),
                KEY `run_date` (`run_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            BackupCoverage::class,
            BackupCoverage::CRON_NAME,
            HOUR_TIMESTAMP,
            [
                'comment' => 'Importe les exports de sauvegarde deposes dans le dossier surveille',
                'mode'    => CronTask::MODE_EXTERNAL,
                'state'   => CronTask::STATE_DISABLE,
            ]
        );
        // Issue #958 : lecture planifiée de Veeam, désactivée par défaut (le réglage du connecteur
        // l'active). Une fois par jour par défaut, modifiable dans Configuration > Actions automatiques.
        CronTask::Register(
            BackupCoverage::class,
            BackupCoverage::CRON_VEEAM,
            DAY_TIMESTAMP,
            [
                'comment' => 'Lit Veeam Backup & Replication (couverture des sauvegardes)',
                'mode'    => CronTask::MODE_EXTERNAL,
                'state'   => CronTask::STATE_DISABLE,
            ]
        );
    }

    public static function migrate(Migration $migration): void
    {
        // Issue #1452 : ordinateur donné par le fichier et nom du fichier du dossier surveillé.
        $migration->addField(self::HOSTS, 'computers_id', 'fkey', [
            'after'   => 'ip',
            'comment' => 'Ordinateur donne par le fichier, verifie',
        ]);
        $migration->addKey(self::HOSTS, 'computers_id');
        $migration->addField(self::HOSTS, 'file_name', "varchar(255) NOT NULL DEFAULT ''", [
            'after'   => 'users_id_import',
            'comment' => 'Fichier du dossier surveille',
        ]);
        // Issue #1618 : copies hors ligne suivies à part ; les lignes existantes restent « backup ».
        $migration->addField(self::HOSTS, 'kind', "varchar(16) NOT NULL DEFAULT 'backup'", [
            'after'   => 'computers_id',
            'comment' => 'backup ou offline_copy',
        ]);
        $migration->migrationOneTable(self::HOSTS);
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::HOSTS);
        $migration->dropTable(self::JOBS);
        $migration->dropTable(self::RUNS);
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
