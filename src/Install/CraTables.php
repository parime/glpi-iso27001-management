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

use GlpiPlugin\Grcmanager\CraProduct;
use Migration;

/**
 * Issue #1809 : Cyber Resilience Act, produits comportant des éléments numériques et évaluation des
 * exigences de l'Annexe I pour chacun. Une ligne par produit (lié à une application ou à un logiciel
 * de GLPI), une ligne par exigence évaluée du produit. Tables créées si absentes (rejouable),
 * supprimées à la désinstallation.
 */
final class CraTables implements FeatureTables
{
    public const PRODUCTS = 'glpi_plugin_grcmanager_craproducts';
    public const ASSESSMENTS = 'glpi_plugin_grcmanager_craassessments';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $suffix = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        if (!$DB->tableExists(self::PRODUCTS)) {
            $DB->doQuery("CREATE TABLE `" . self::PRODUCTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '',
                `product_version` varchar(100) NOT NULL DEFAULT '' COMMENT 'Version mise sur le marche',
                `appliances_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Application du coeur (SBOM et VEX)',
                `softwares_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Logiciel du coeur',
                `users_id_owner` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable du produit',
                `support_end_date` date DEFAULT NULL COMMENT 'Fin de la periode de support annoncee',
                `vulnerability_contact` varchar(255) NOT NULL DEFAULT ''
                    COMMENT 'Adresse de signalement des vulnerabilites',
                `cvd_policy_url` varchar(255) NOT NULL DEFAULT ''
                    COMMENT 'Politique de divulgation coordonnee',
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `name` (`name`),
                KEY `appliances_id` (`appliances_id`),
                KEY `softwares_id` (`softwares_id`),
                KEY `users_id_owner` (`users_id_owner`),
                KEY `support_end_date` (`support_end_date`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::ASSESSMENTS)) {
            $DB->doQuery("CREATE TABLE `" . self::ASSESSMENTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_craproducts_id` int {$keySign} NOT NULL DEFAULT 0,
                `code` varchar(16) NOT NULL DEFAULT '' COMMENT 'Point de l Annexe I, ex. I.2.a, II.1',
                `status` varchar(16) NOT NULL DEFAULT ''
                    COMMENT 'compliant, partial, non_compliant, not_applicable ; vide : non evaluee',
                `justification` text,
                `documents_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Preuve : document joint au produit',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de la derniere evaluation',
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_craproducts_id`, `code`),
                KEY `status` (`status`),
                KEY `documents_id` (`documents_id`),
                KEY `users_id` (`users_id`),
                KEY `date_mod` (`date_mod`)
            ) {$suffix}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::ASSESSMENTS);
        $migration->dropTable(self::PRODUCTS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [CraProduct::class];
    }
}
