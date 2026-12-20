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

use GlpiPlugin\Grcmanager\CustomerFeedback;
use Migration;

/**
 * Issue #1507 (lot 6) : table des retours clients (ISO 9001, 9.1.2 satisfaction du client).
 *
 * Un retour par ligne : enquête de satisfaction (période, questionnaires envoyés, répondants, note
 * moyenne sur 5), réclamation, compliment ou suggestion ; client ou segment, date, ticket de GLPI
 * facultatif, analyse et actions décidées, date de réponse au client, statut, non-conformité liée.
 * Les enquêtes de satisfaction des tickets de GLPI ne sont pas recopiées : leurs indicateurs sont lus
 * dans glpi_ticketsatisfactions, et un résultat n'entre au registre que si l'utilisateur l'enregistre.
 * Création rejouable (table créée si absente).
 */
final class CustomerFeedbackTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_customerfeedbacks';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if ($DB->tableExists(self::TABLE)) {
            return;
        }
        $DB->doQuery("CREATE TABLE `" . self::TABLE . "` (
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `entities_id` int {$keySign} NOT NULL DEFAULT 0,
            `is_recursive` tinyint NOT NULL DEFAULT 0,
            `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Objet du retour',
            `feedback_type` varchar(16) NOT NULL DEFAULT 'complaint' COMMENT 'survey complaint compliment suggestion',
            `origin` varchar(16) NOT NULL DEFAULT 'manual' COMMENT 'manual, tickets (enquetes des tickets de GLPI)',
            `customer` varchar(255) NOT NULL DEFAULT '' COMMENT 'Client ou segment de clients',
            `feedback_date` date DEFAULT NULL,
            `period_start` date DEFAULT NULL COMMENT 'Debut de la periode couverte (enquete)',
            `surveys_sent` int {$keySign} NOT NULL DEFAULT 0,
            `respondents` int {$keySign} NOT NULL DEFAULT 0,
            `score` decimal(4,2) DEFAULT NULL COMMENT 'Note moyenne sur 5',
            `tickets_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Ticket de GLPI (facultatif)',
            `description` text,
            `analysis` text COMMENT 'Analyse et actions decidees',
            `users_id_owner` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable du traitement',
            `response_date` date DEFAULT NULL COMMENT 'Reponse au client',
            `status` varchar(16) NOT NULL DEFAULT 'new' COMMENT 'new, analysed, closed',
            `nonconformities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Non-conformite liee',
            `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Saisi par',
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `entities_id` (`entities_id`),
            KEY `is_recursive` (`is_recursive`),
            KEY `feedback_type` (`feedback_type`),
            KEY `origin` (`origin`),
            KEY `feedback_date` (`feedback_date`),
            KEY `tickets_id` (`tickets_id`),
            KEY `users_id_owner` (`users_id_owner`),
            KEY `status` (`status`),
            KEY `nonconformities_id` (`nonconformities_id`),
            KEY `users_id` (`users_id`),
            KEY `date_creation` (`date_creation`),
            KEY `date_mod` (`date_mod`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::TABLE);
    }

    public static function pluginClasses(): array
    {
        return [CustomerFeedback::class];
    }
}
