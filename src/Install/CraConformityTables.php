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
 * Issue #1895 : mise en conformité des produits du Cyber Resilience Act (CraTables). Une ligne par produit
 * (classe, procédure, déclaration), l'historique des décisions motivées, les points de la documentation
 * technique et les versions figées de la déclaration UE de conformité.
 */
final class CraConformityTables implements FeatureTables
{
    public const CONFORMITIES = 'glpi_plugin_grcmanager_craconformities';
    public const DECISIONS = 'glpi_plugin_grcmanager_cradecisions';
    public const SECTIONS = 'glpi_plugin_grcmanager_cradocsections';
    public const DECLARATIONS = 'glpi_plugin_grcmanager_cradeclarations';

    public const PRODUCT_FK = 'plugin_grcmanager_craproducts_id';

    /** Toutes les tables, dans l'ordre de suppression. */
    public const ALL = [self::DECLARATIONS, self::SECTIONS, self::DECISIONS, self::CONFORMITIES];

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $head = "`id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `" . self::PRODUCT_FK . "` int {$keySign} NOT NULL DEFAULT 0,";
        $suffix = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        if (!$DB->tableExists(self::CONFORMITIES)) {
            $DB->doQuery("CREATE TABLE `" . self::CONFORMITIES . "` (
                {$head}
                `core_functionality` text COMMENT 'Fonctionnalite principale retenue',
                `category` varchar(16) NOT NULL DEFAULT ''
                    COMMENT 'Point des annexes III et IV, ex. III.I.6 ; none : aucun ; vide : non decide',
                `class_reason` text COMMENT 'Motif du classement',
                `is_open_source` tinyint NOT NULL DEFAULT 0,
                `is_doc_public` tinyint NOT NULL DEFAULT 0 COMMENT 'Documentation technique publique',
                `standards` varchar(16) NOT NULL DEFAULT '' COMMENT 'full, partial, none ; vide : inconnu',
                `standards_references` text,
                `regime` varchar(16) NOT NULL DEFAULT '' COMMENT 'ai, ehr ; vide : aucun autre acte',
                `conformity_procedure` varchar(16) NOT NULL DEFAULT ''
                    COMMENT 'a, bc, h, certification, other ; vide : non choisie',
                `procedure_reason` text,
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Organisme notifie',
                `notified_body_number` varchar(16) NOT NULL DEFAULT '',
                `certificate_number` varchar(100) NOT NULL DEFAULT '',
                `certificate_date` date DEFAULT NULL,
                `certificate_end_date` date DEFAULT NULL,
                `product_type` varchar(255) NOT NULL DEFAULT '',
                `declaration_object` text,
                `manufacturer_name` varchar(255) NOT NULL DEFAULT '',
                `manufacturer_address` text,
                `other_acts` text COMMENT 'Autres actes de l Union couverts par la declaration',
                `additional_information` text,
                `issue_place` varchar(255) NOT NULL DEFAULT '',
                `signatory_name` varchar(255) NOT NULL DEFAULT '',
                `signatory_function` varchar(255) NOT NULL DEFAULT '',
                `market_date` date DEFAULT NULL COMMENT 'Mise sur le marche',
                `ce_marking_date` date DEFAULT NULL,
                `status` varchar(16) NOT NULL DEFAULT 'draft' COMMENT 'Declaration : draft, approved',
                `declared_state` text COMMENT 'JSON - identite du produit a l approbation',
                `users_id_approval` int {$keySign} NOT NULL DEFAULT 0,
                `date_approval` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `" . self::PRODUCT_FK . "` (`" . self::PRODUCT_FK . "`),
                KEY `suppliers_id` (`suppliers_id`),
                KEY `users_id_approval` (`users_id_approval`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::DECISIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::DECISIONS . "` (
                {$head}
                `kind` varchar(16) NOT NULL DEFAULT '' COMMENT 'class, procedure',
                `value` varchar(16) NOT NULL DEFAULT '' COMMENT 'Categorie ou procedure choisie',
                `verdict` varchar(16) NOT NULL DEFAULT '' COMMENT 'Avis du plugin sur la procedure ce jour-la',
                `detail` text COMMENT 'Fonctionnalite principale retenue',
                `reason` text,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `" . self::PRODUCT_FK . "` (`" . self::PRODUCT_FK . "`),
                KEY `users_id` (`users_id`),
                KEY `date_creation` (`date_creation`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::SECTIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::SECTIONS . "` (
                {$head}
                `code` varchar(16) NOT NULL DEFAULT '' COMMENT 'Point de l annexe VII, ex. VII.2.b',
                `status` varchar(16) NOT NULL DEFAULT ''
                    COMMENT 'in_progress, ready, not_applicable ; vide : a faire',
                `justification` text,
                `documents_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Document joint au produit',
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`" . self::PRODUCT_FK . "`, `code`),
                KEY `documents_id` (`documents_id`),
                KEY `users_id` (`users_id`),
                KEY `date_mod` (`date_mod`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::DECLARATIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::DECLARATIONS . "` (
                {$head}
                `version` int {$keySign} NOT NULL DEFAULT 1,
                `product_version` varchar(100) NOT NULL DEFAULT '',
                `documents_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'PDF fige',
                `sha256` varchar(64) NOT NULL DEFAULT '' COMMENT 'Empreinte du PDF fige',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Approbateur',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`" . self::PRODUCT_FK . "`, `version`),
                KEY `documents_id` (`documents_id`),
                KEY `users_id` (`users_id`),
                KEY `date_creation` (`date_creation`)
            ) {$suffix}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        foreach (self::ALL as $table) {
            $migration->dropTable($table);
        }
    }

    /** Historique et documents sont rattachés au produit (CraTables::pluginClasses()). */
    public static function pluginClasses(): array
    {
        return [];
    }
}
