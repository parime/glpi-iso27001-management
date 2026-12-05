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

use Migration;

/**
 * Issue #615 : sous-traitants ultérieurs d'un fournisseur (RGPD, article 28) et évaluations des
 * transferts hors de l'EEE (chapitre V, évaluation de l'impact du transfert). Tables créées si
 * absentes à chaque installation ou mise à jour (rejouable), supprimées à la désinstallation.
 * Les preuves sont des documents GLPI liés (Document_Item), purgés avec les objets du plugin.
 */
final class DataTransferTables implements FeatureTables
{
    public const SUBPROCESSORS = 'glpi_plugin_grcmanager_subprocessors';
    public const ASSESSMENTS = 'glpi_plugin_grcmanager_transferassessments';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::SUBPROCESSORS)) {
            $DB->doQuery("CREATE TABLE `" . self::SUBPROCESSORS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Sous-traitant direct (fournisseur GLPI)',
                `plugin_grcmanager_subprocessors_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Rang superieur de la chaine, 0 = rang 1',
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Sous-traitant ulterieur',
                `service` varchar(255) NOT NULL DEFAULT '' COMMENT 'Prestation',
                `processing_country` char(2) NOT NULL DEFAULT '' COMMENT 'Pays de traitement ISO 3166-1',
                `storage_country` char(2) NOT NULL DEFAULT '' COMMENT 'Pays de stockage ISO 3166-1',
                `data_concerned` text COMMENT 'Donnees concernees',
                `authorization_type` varchar(16) NOT NULL DEFAULT 'general' COMMENT 'general, specific',
                `notification_date` date DEFAULT NULL COMMENT 'Date d information du changement',
                `decision` varchar(16) NOT NULL DEFAULT 'pending' COMMENT 'pending, accepted, objected, ended',
                `decision_date` date DEFAULT NULL,
                `next_review_date` date DEFAULT NULL,
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `suppliers_id` (`suppliers_id`),
                KEY `plugin_grcmanager_subprocessors_id` (`plugin_grcmanager_subprocessors_id`),
                KEY `decision` (`decision`),
                KEY `next_review_date` (`next_review_date`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::ASSESSMENTS)) {
            $DB->doQuery("CREATE TABLE `" . self::ASSESSMENTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '',
                `plugin_grcmanager_processingactivities_id` int {$keySign} NOT NULL DEFAULT 0,
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Destinataire : fournisseur GLPI',
                `plugin_grcmanager_subprocessors_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Ou sous-traitant ulterieur',
                `destination_country` char(2) NOT NULL DEFAULT '' COMMENT 'ISO 3166-1',
                `transfer_tool` varchar(32) NOT NULL DEFAULT '' COMMENT 'Base du transfert, chapitre V',
                `scc_module` varchar(8) NOT NULL DEFAULT '' COMMENT 'Module des clauses types 2021',
                `tool_detail` text,
                `law_assessment` text COMMENT 'Legislation et pratiques du pays destinataire',
                `access_risk` varchar(16) NOT NULL DEFAULT '' COMMENT 'low, medium, high',
                `supplementary_measures` text,
                `conclusion` varchar(32) NOT NULL DEFAULT 'pending',
                `assessment_date` date DEFAULT NULL,
                `next_review_date` date DEFAULT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de l evaluation',
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `plugin_grcmanager_processingactivities_id` (`plugin_grcmanager_processingactivities_id`),
                KEY `suppliers_id` (`suppliers_id`),
                KEY `plugin_grcmanager_subprocessors_id` (`plugin_grcmanager_subprocessors_id`),
                KEY `conclusion` (`conclusion`),
                KEY `next_review_date` (`next_review_date`),
                KEY `users_id` (`users_id`),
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
        $migration->dropTable(self::SUBPROCESSORS);
        $migration->dropTable(self::ASSESSMENTS);
    }

    public static function pluginClasses(): array
    {
        return [\GlpiPlugin\Grcmanager\SubProcessor::class, \GlpiPlugin\Grcmanager\TransferAssessment::class];
    }
}
