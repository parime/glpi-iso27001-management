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

use GlpiPlugin\Grcmanager\SupplierCertification;
use GlpiPlugin\Grcmanager\SupplierCriticality;
use Migration;

/**
 * Issue #1867 : criticité inhérente des fournisseurs et registre de leurs certifications.
 *
 * - CRITICALITIES : une ligne par fournisseur (réponses à la grille, score et niveau calculés au
 *   dernier enregistrement, surcharge manuelle avec son motif, son auteur et sa date). Les entités
 *   sont celles du fournisseur, lues sur sa fiche ;
 * - CERTIFICATIONS : certifications et pièces de sécurité (type, périmètre, organisme, numéro,
 *   dates, couverture du service acheté, ticket de renouvellement).
 *
 * Créées vides si absentes (rejouable) : une mise à jour ne classe aucun fournisseur et ne touche à
 * aucune échéance de réévaluation. Supprimées à la désinstallation.
 */
final class SupplierCriticalityTables implements FeatureTables
{
    public const CRITICALITIES = 'glpi_plugin_grcmanager_suppliercriticalities';

    public const CERTIFICATIONS = 'glpi_plugin_grcmanager_suppliercertifications';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $suffix = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        if (!$DB->tableExists(self::CRITICALITIES)) {
            $DB->doQuery("CREATE TABLE `" . self::CRITICALITIES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0,
                `answers` text COMMENT 'JSON : critere => 0 a 3, null = registre',
                `score` int DEFAULT NULL COMMENT 'Pourcentage calcule a l enregistrement',
                `tier` varchar(16) NOT NULL DEFAULT '' COMMENT 'low, medium, high, critical',
                `tier_override` varchar(16) NOT NULL DEFAULT '' COMMENT 'Niveau impose, vide = aucun',
                `override_reason` text,
                `users_id_override` int {$keySign} NOT NULL DEFAULT 0,
                `date_override` timestamp NULL DEFAULT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur du dernier enregistrement',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `suppliers_id` (`suppliers_id`),
                KEY `users_id_override` (`users_id_override`),
                KEY `users_id` (`users_id`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::CERTIFICATIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::CERTIFICATIONS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite du fournisseur, copie',
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0,
                `type` varchar(32) NOT NULL DEFAULT '',
                `name` varchar(255) NOT NULL DEFAULT '',
                `issuer` varchar(255) NOT NULL DEFAULT '',
                `number` varchar(255) NOT NULL DEFAULT '',
                `scope` text COMMENT 'Perimetre ecrit sur la piece',
                `service` varchar(255) NOT NULL DEFAULT '' COMMENT 'Service achete',
                `scope_coverage` varchar(16) NOT NULL DEFAULT 'unknown' COMMENT 'unknown, full, partial, none',
                `issue_date` date DEFAULT NULL,
                `valid_until` date DEFAULT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable du renouvellement',
                `tickets_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Ticket de renouvellement',
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `suppliers_id` (`suppliers_id`),
                KEY `type` (`type`),
                KEY `valid_until` (`valid_until`),
                KEY `users_id` (`users_id`),
                KEY `tickets_id` (`tickets_id`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) {$suffix}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::CRITICALITIES);
        $migration->dropTable(self::CERTIFICATIONS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [SupplierCriticality::class, SupplierCertification::class];
    }
}
