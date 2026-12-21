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

use GlpiPlugin\Grcmanager\DesignProject;
use Migration;

/**
 * Issue #1690 : conception et développement des produits et services (ISO 9001, 8.3).
 *
 * - dossiers de conception : produit ou service, projet GLPI lié (facultatif), responsable, statut,
 *   planification (8.3.2), éléments d'entrée (8.3.3) et de sortie (8.3.5), non-conformité liée ;
 * - enregistrements datés du dossier : revues, vérifications, validations (8.3.4) et modifications
 *   (8.3.6), avec leur résultat, les actions décidées et la personne qui décide ou autorise.
 *
 * Les preuves sont des documents GLPI joints au dossier (onglet Documents du cœur). Désinstallation :
 * les deux tables.
 */
final class DesignProjectTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_designprojects';
    public const RECORDS = 'glpi_plugin_grcmanager_designprojectrecords';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Produit ou service concu',
                `projects_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Projet GLPI lie (facultatif)',
                `users_id_manager` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable de la conception',
                `status` varchar(16) NOT NULL DEFAULT 'planning' COMMENT 'planning, in_progress, completed, cancelled',
                `start_date` date DEFAULT NULL,
                `target_date` date DEFAULT NULL,
                `planned_stages` text COMMENT 'Etapes, revues et responsabilites prevues (8.3.2)',
                `participants` text COMMENT 'Parties concernees, clients et utilisateurs associes',
                `inputs` text COMMENT 'Elements d entree (8.3.3)',
                `outputs` text COMMENT 'Elements de sortie (8.3.5)',
                `nonconformities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Non-conformite liee',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Saisi par',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `projects_id` (`projects_id`),
                KEY `users_id_manager` (`users_id_manager`),
                KEY `status` (`status`),
                KEY `target_date` (`target_date`),
                KEY `nonconformities_id` (`nonconformities_id`),
                KEY `users_id` (`users_id`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::RECORDS)) {
            $DB->doQuery("CREATE TABLE `" . self::RECORDS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `" . DesignProject::FK . "` int {$keySign} NOT NULL DEFAULT 0,
                `kind` varchar(16) NOT NULL DEFAULT '' COMMENT 'review, verification, validation, change',
                `record_date` date DEFAULT NULL,
                `summary` text COMMENT 'Compte rendu, ou motif de la modification',
                `participants` varchar(255) NOT NULL DEFAULT '',
                `result` varchar(16) NOT NULL DEFAULT '' COMMENT 'conform, actions, not_conform',
                `actions` text COMMENT 'Actions decidees',
                `users_id_decision` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Decide ou autorise par',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Saisi par',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `" . DesignProject::FK . "` (`" . DesignProject::FK . "`),
                KEY `kind` (`kind`),
                KEY `record_date` (`record_date`),
                KEY `users_id_decision` (`users_id_decision`),
                KEY `users_id` (`users_id`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::RECORDS);
        $migration->dropTable(self::TABLE);
    }

    public static function pluginClasses(): array
    {
        return [DesignProject::class];
    }
}
