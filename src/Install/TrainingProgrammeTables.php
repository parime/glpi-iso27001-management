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
use GlpiPlugin\Grcmanager\TrainingCycle;
use Migration;

/**
 * Issue #883 : banque de questions et programmes de formation par cycles.
 * - QUESTIONS : questions à choix multiple d'une formation principale (thème, réponses en JSON,
 *   bonne réponse ; plusieurs bonnes réponses en JSON depuis l'issue #1384) ;
 * - PROGRAMMES : réglages d'une formation principale (nombre de questions tirées, répartition par
 *   thème, durée du cycle, échéance, relances ; -1 = réglage par défaut du plugin) ;
 * - ATTEMPTS : tentatives des participants (graine et questions tirées, mémorisées pour ne pas
 *   retirer au rechargement ; réponses et résultat une fois envoyées) ;
 * - CYCLES : historique des cycles d'un programme, chacun avec sa session (preuve des clauses 7.2,
 *   7.3 et de la mesure A.6.3).
 * Créées si absentes (rejouable), supprimées à la désinstallation. La tâche automatique (ouverture
 * des cycles suivants et relances) est enregistrée désactivée.
 */
final class TrainingProgrammeTables implements FeatureTables
{
    public const QUESTIONS = 'glpi_plugin_grcmanager_trainingquestions';
    public const PROGRAMMES = 'glpi_plugin_grcmanager_trainingprogrammes';
    public const ATTEMPTS = 'glpi_plugin_grcmanager_trainingattempts';
    public const CYCLES = 'glpi_plugin_grcmanager_trainingcycles';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $suffix = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        if (!$DB->tableExists(self::QUESTIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::QUESTIONS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_trainings_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Formation principale',
                `theme` varchar(255) NOT NULL DEFAULT '',
                `question` text,
                `choices` text COMMENT 'Reponses proposees, liste JSON',
                `correct_choice` int NOT NULL DEFAULT 0 COMMENT 'Index de la bonne reponse, a partir de 0',
                `correct_choices` text COMMENT 'Index des bonnes reponses, liste JSON',
                `is_active` tinyint NOT NULL DEFAULT 1,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_trainings_id` (`plugin_grcmanager_trainings_id`),
                KEY `is_active` (`is_active`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::PROGRAMMES)) {
            $DB->doQuery("CREATE TABLE `" . self::PROGRAMMES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_trainings_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Formation principale',
                `questions_per_attempt` int NOT NULL DEFAULT 10,
                `draw_by_theme` tinyint NOT NULL DEFAULT 0,
                `cycle_months` int NOT NULL DEFAULT 0 COMMENT '0 = programme unique',
                `cycle_due_days` int NOT NULL DEFAULT 30,
                `reminder_delay_days` int NOT NULL DEFAULT -1 COMMENT '-1 = reglage par defaut',
                `reminder_count` int NOT NULL DEFAULT -1 COMMENT '-1 = reglage par defaut',
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `plugin_grcmanager_trainings_id` (`plugin_grcmanager_trainings_id`),
                KEY `cycle_months` (`cycle_months`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::ATTEMPTS)) {
            $DB->doQuery("CREATE TABLE `" . self::ATTEMPTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `participations_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Ligne de participation',
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `seed` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Graine du tirage',
                `questions` text COMMENT 'Questions tirees, liste JSON',
                `answers` text COMMENT 'Reponses envoyees, JSON',
                `correct_count` int NOT NULL DEFAULT 0,
                `question_count` int NOT NULL DEFAULT 0,
                `status` varchar(16) NOT NULL DEFAULT 'in_progress' COMMENT 'in_progress, submitted',
                `result` varchar(16) NOT NULL DEFAULT '' COMMENT 'passed, failed',
                `date_start` timestamp NULL DEFAULT NULL,
                `date_submit` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `participations_id` (`participations_id`),
                KEY `users_id` (`users_id`),
                KEY `status` (`status`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::CYCLES)) {
            $DB->doQuery("CREATE TABLE `" . self::CYCLES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_trainings_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Programme',
                `sessions_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Session creee pour le cycle',
                `cycle_number` int NOT NULL DEFAULT 1,
                `date_start` date DEFAULT NULL,
                `date_due` date DEFAULT NULL,
                `reminders_sent` int NOT NULL DEFAULT 0,
                `date_last_reminder` date DEFAULT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT '0 = ouvert par la tache automatique',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_trainings_id` (`plugin_grcmanager_trainings_id`),
                KEY `sessions_id` (`sessions_id`)
            ) {$suffix}");
        }

        CronTask::Register(
            TrainingCycle::class,
            TrainingCycle::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Ouvre les cycles suivants des programmes de formation et relance les participants',
                'mode'    => CronTask::MODE_EXTERNAL,
                'state'   => CronTask::STATE_DISABLE,
            ]
        );
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        // Issue #1384 : plusieurs bonnes réponses par question. Vide pour les questions existantes,
        // qui gardent leur unique bonne réponse (correct_choice) : aucune donnée n'est modifiée.
        if ($DB->tableExists(self::QUESTIONS) && !$DB->fieldExists(self::QUESTIONS, 'correct_choices')) {
            $migration->addField(self::QUESTIONS, 'correct_choices', 'text', [
                'after'   => 'correct_choice',
                'comment' => 'Index des bonnes reponses, liste JSON',
            ]);
            $migration->migrationOneTable(self::QUESTIONS);
        }
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::QUESTIONS);
        $migration->dropTable(self::PROGRAMMES);
        $migration->dropTable(self::ATTEMPTS);
        $migration->dropTable(self::CYCLES);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [];
    }
}
