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

use GlpiPlugin\Grcmanager\Iso27036Relationship;
use GlpiPlugin\Grcmanager\Iso27036Requirement;
use Migration;

/**
 * Issue #1876 : ISO/IEC 27036. Entités qui tiennent un registre, une fiche par point du catalogue pour
 * chacune, et l'état des étapes de la relation pour chaque fournisseur de GLPI. Pas de second registre
 * de fournisseurs : seule la clé du fournisseur est gardée.
 */
final class Iso27036Tables implements FeatureTables
{
    public const ENTITIES = 'glpi_plugin_grcmanager_iso27036entities';
    public const REQUIREMENTS = 'glpi_plugin_grcmanager_iso27036requirements';
    public const STEPS = 'glpi_plugin_grcmanager_iso27036steps';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $suffix = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        if (!$DB->tableExists(self::ENTITIES)) {
            $DB->doQuery("CREATE TABLE `" . self::ENTITIES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `category` varchar(16) NOT NULL DEFAULT '' COMMENT 'followed',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `entities_id` (`entities_id`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::REQUIREMENTS)) {
            $DB->doQuery("CREATE TABLE `" . self::REQUIREMENTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 1,
                `code` varchar(16) NOT NULL DEFAULT '' COMMENT 'Partie et article, ex. 2-7.1',
                `applicability` varchar(16) NOT NULL DEFAULT 'yes' COMMENT 'yes, partial, no',
                `justification` text,
                `implementation_status` varchar(16) NOT NULL DEFAULT 'not_started'
                    COMMENT 'not_started, in_progress, implemented, verified',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable',
                `due_date` date DEFAULT NULL,
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`entities_id`, `code`),
                KEY `is_recursive` (`is_recursive`),
                KEY `implementation_status` (`implementation_status`),
                KEY `users_id` (`users_id`),
                KEY `due_date` (`due_date`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::STEPS)) {
            $DB->doQuery("CREATE TABLE `" . self::STEPS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'glpi_suppliers.id',
                `code` varchar(16) NOT NULL DEFAULT '' COMMENT 'Etape, 2-7.1 a 2-7.5',
                `state` varchar(16) NOT NULL DEFAULT '' COMMENT 'partial, met, na, vide = a evaluer',
                `comment` text,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur du dernier enregistrement',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`suppliers_id`, `code`),
                KEY `users_id` (`users_id`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) {$suffix}");
        }
    }

    public static function migrate(Migration $migration): void
    {
        // Première version des tables : aucune colonne ajoutée depuis.
    }

    public static function uninstall(Migration $migration): void
    {
        foreach ([self::STEPS, self::REQUIREMENTS, self::ENTITIES] as $table) {
            $migration->dropTable($table);
        }
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [Iso27036Requirement::class, Iso27036Relationship::class];
    }
}
