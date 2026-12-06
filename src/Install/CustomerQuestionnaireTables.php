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

use GlpiPlugin\Grcmanager\CustomerQuestionnaire;
use GlpiPlugin\Grcmanager\QuestionnaireAnswer;
use Migration;

/**
 * Issue #544 : réponses aux questionnaires de sécurité envoyés par nos clients (sens inverse des
 * questionnaires fournisseurs, SupplierQuestionnaireTables).
 *
 * - ANSWERS : bibliothèque de réponses validées et versionnées, dans une entité ;
 * - VERSIONS : textes des versions précédentes d'une réponse ;
 * - LINKS : mesures, politiques et validités de preuves qui appuient une réponse ;
 * - QUESTIONNAIRES : questionnaire reçu d'un client (fournisseur de GLPI ou entité) ;
 * - QUESTIONS : questions importées du fichier du client, avec la réponse donnée.
 *
 * Tables créées si absentes (rejouable), supprimées à la désinstallation.
 */
final class CustomerQuestionnaireTables implements FeatureTables
{
    public const ANSWERS = 'glpi_plugin_grcmanager_questionnaireanswers';
    public const VERSIONS = 'glpi_plugin_grcmanager_questionnaireanswerversions';
    public const LINKS = 'glpi_plugin_grcmanager_questionnaireanswers_items';
    public const QUESTIONNAIRES = 'glpi_plugin_grcmanager_customerquestionnaires';
    public const QUESTIONS = 'glpi_plugin_grcmanager_customerquestionnairequestions';

    public const ANSWER_FK = 'plugin_grcmanager_questionnaireanswers_id';
    public const QUESTIONNAIRE_FK = 'plugin_grcmanager_customerquestionnaires_id';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::ANSWERS)) {
            $DB->doQuery("CREATE TABLE `" . self::ANSWERS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Sujet de la reponse',
                `question` text COMMENT 'Question type a laquelle la reponse repond',
                `answer` text COMMENT 'Texte de la reponse',
                `keywords` text COMMENT 'Mots-cles de recherche, separes par des virgules',
                `status` varchar(16) NOT NULL DEFAULT 'draft' COMMENT 'draft, validated, retired',
                `version` int NOT NULL DEFAULT 1,
                `users_id_owner` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Proprietaire de la reponse',
                `users_id_validator` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Personne qui a valide',
                `date_validation` timestamp NULL DEFAULT NULL,
                `review_date` date DEFAULT NULL COMMENT 'Prochaine revue',
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `name` (`name`),
                KEY `status` (`status`),
                KEY `users_id_owner` (`users_id_owner`),
                KEY `users_id_validator` (`users_id_validator`),
                KEY `review_date` (`review_date`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::VERSIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::VERSIONS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `" . self::ANSWER_FK . "` int {$keySign} NOT NULL DEFAULT 0,
                `version` int NOT NULL DEFAULT 1,
                `answer` text,
                `status` varchar(16) NOT NULL DEFAULT 'draft',
                `users_id_validator` int {$keySign} NOT NULL DEFAULT 0,
                `date_validation` timestamp NULL DEFAULT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Personne qui a remplace cette version',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`" . self::ANSWER_FK . "`, `version`),
                KEY `users_id` (`users_id`),
                KEY `users_id_validator` (`users_id_validator`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::LINKS)) {
            $DB->doQuery("CREATE TABLE `" . self::LINKS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `" . self::ANSWER_FK . "` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'Control, Policy ou Evidence du plugin',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`" . self::ANSWER_FK . "`, `itemtype`, `items_id`),
                KEY `item` (`itemtype`, `items_id`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::QUESTIONNAIRES)) {
            $DB->doQuery("CREATE TABLE `" . self::QUESTIONNAIRES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '',
                `customer_type` varchar(16) NOT NULL DEFAULT '' COMMENT 'supplier, entity ; vide : client non precise',
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Client tenu comme fournisseur du coeur',
                `customer_entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Client tenu comme entite',
                `status` varchar(16) NOT NULL DEFAULT 'in_progress' COMMENT 'in_progress, sent',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Personne en charge',
                `date_received` date DEFAULT NULL,
                `date_due` date DEFAULT NULL,
                `date_sent` date DEFAULT NULL,
                `source_name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Nom du fichier importe',
                `source_header` mediumtext COMMENT 'En-tete du fichier du client (JSON)',
                `column_code` int NOT NULL DEFAULT -1,
                `column_section` int NOT NULL DEFAULT -1,
                `column_question` int NOT NULL DEFAULT -1,
                `column_answer` int NOT NULL DEFAULT -1 COMMENT '-1 : colonne ajoutee a l export',
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `name` (`name`),
                KEY `customer_type` (`customer_type`),
                KEY `suppliers_id` (`suppliers_id`),
                KEY `customer_entities_id` (`customer_entities_id`),
                KEY `status` (`status`),
                KEY `users_id` (`users_id`),
                KEY `date_due` (`date_due`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::QUESTIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::QUESTIONS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `" . self::QUESTIONNAIRE_FK . "` int {$keySign} NOT NULL DEFAULT 0,
                `position` int NOT NULL DEFAULT 0,
                `match_key` varchar(64) NOT NULL DEFAULT '' COMMENT 'Code ou empreinte de la question (reimport)',
                `code` varchar(64) NOT NULL DEFAULT '',
                `section` varchar(255) NOT NULL DEFAULT '',
                `question` text,
                `source_cells` mediumtext COMMENT 'Cellules de la ligne du client (JSON)',
                `response` mediumtext COMMENT 'Reponse donnee au client',
                `" . self::ANSWER_FK . "` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Reponse reprise',
                `answer_version` int NOT NULL DEFAULT 0 COMMENT 'Version de la reponse reprise',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`" . self::QUESTIONNAIRE_FK . "`, `match_key`),
                KEY `" . self::ANSWER_FK . "` (`" . self::ANSWER_FK . "`),
                KEY `position` (`position`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        foreach ([self::QUESTIONS, self::QUESTIONNAIRES, self::LINKS, self::VERSIONS, self::ANSWERS] as $table) {
            $migration->dropTable($table);
        }
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [QuestionnaireAnswer::class, CustomerQuestionnaire::class];
    }
}
