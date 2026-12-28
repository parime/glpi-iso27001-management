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

use GlpiPlugin\Grcmanager\ProjectSecurity;
use Migration;

/**
 * Issue #1868 : sécurité dans les projets GLPI (mesure A.5.8). L'entité est toujours celle du projet.
 *
 * - qualification : une ligne au plus par projet (réponses, niveau, auteur, date) et les éléments
 *   rattachés (application, fournisseur, fiche du registre des traitements) ;
 * - visas : une ligne par décision, jamais modifiée ; la dernière d'un jalon fait foi ;
 * - tâches de projet créées pour les exigences : une par exigence, pour ne pas les créer deux fois.
 */
final class ProjectSecurityTables implements FeatureTables
{
    public const QUALIFICATIONS = 'glpi_plugin_grcmanager_projectsecurities';
    public const DECISIONS = 'glpi_plugin_grcmanager_projectsecuritydecisions';
    public const TASKS = 'glpi_plugin_grcmanager_projectsecuritytasks';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $suffix = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        if (!$DB->tableExists(self::QUALIFICATIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::QUALIFICATIONS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `projects_id` int {$keySign} NOT NULL DEFAULT 0,
                `answers` text COMMENT 'Reponses au questionnaire (JSON)',
                `level` varchar(8) DEFAULT NULL COMMENT 'none, light, full ; NULL : projet non qualifie',
                `comment` text,
                `users_id_qualification` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de la qualification',
                `date_qualification` timestamp NULL DEFAULT NULL,
                `appliances_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Application ou service en ligne',
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Nouveau fournisseur',
                `plugin_grcmanager_processingactivities_id` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Fiche du registre des traitements qui porte l AIPD',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `projects_id` (`projects_id`),
                KEY `level` (`level`),
                KEY `users_id_qualification` (`users_id_qualification`),
                KEY `appliances_id` (`appliances_id`),
                KEY `suppliers_id` (`suppliers_id`),
                KEY `plugin_grcmanager_processingactivities_id` (`plugin_grcmanager_processingactivities_id`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::DECISIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::DECISIONS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `projects_id` int {$keySign} NOT NULL DEFAULT 0,
                `gate` varchar(16) NOT NULL DEFAULT '' COMMENT 'framing, design, go_live',
                `decision` varchar(24) NOT NULL DEFAULT ''
                    COMMENT 'approved, approved_reserved, rejected, reopened',
                `comment` text COMMENT 'Motif (obligatoire avec reserves ou pour un refus)',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de la decision',
                `users_id_holder` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'RSSI absent pour le compte de qui le suppleant decide ; 0 : en son nom',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `projects_id` (`projects_id`),
                KEY `gate` (`gate`),
                KEY `users_id` (`users_id`),
                KEY `users_id_holder` (`users_id_holder`),
                KEY `date_creation` (`date_creation`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::TASKS)) {
            $DB->doQuery("CREATE TABLE `" . self::TASKS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `projects_id` int {$keySign} NOT NULL DEFAULT 0,
                `requirement` varchar(32) NOT NULL DEFAULT '' COMMENT 'Cle de l exigence',
                `projecttasks_id` int {$keySign} NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`projects_id`, `requirement`),
                KEY `projecttasks_id` (`projecttasks_id`)
            ) {$suffix}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::TASKS);
        $migration->dropTable(self::DECISIONS);
        $migration->dropTable(self::QUALIFICATIONS);
    }

    public static function pluginClasses(): array
    {
        return [ProjectSecurity::class];
    }
}
