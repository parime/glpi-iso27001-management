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

use GlpiPlugin\Grcmanager\ResponsibilityVersion;
use Migration;

/**
 * Issue #1415 : versions de la matrice des responsabilités soumises à l'approbation de la direction
 * (une ligne par révision : auteur, motif, copie figée et changements depuis la version approuvée,
 * échéance de la prochaine revue) et réponses des approbateurs. Rien n'est supprimé hors
 * désinstallation : c'est l'historique des révisions.
 */
final class ResponsibilityVersionTables implements FeatureTables
{
    public const VERSIONS = 'glpi_plugin_grcmanager_responsibilityversions';
    public const APPROVERS = 'glpi_plugin_grcmanager_responsibilityversions_users';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::VERSIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::VERSIONS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 1,
                `version` int NOT NULL DEFAULT 0,
                `status` varchar(20) NOT NULL DEFAULT 'pending',
                `fingerprint` varchar(64) NOT NULL DEFAULT '' COMMENT 'Empreinte des activites et affectations',
                `snapshot` longtext COMMENT 'Copie JSON figee de la matrice',
                `changes` longtext COMMENT 'JSON des changements depuis la version approuvee',
                `reason` text COMMENT 'Motif de la revision',
                `comment` text COMMENT 'Message aux approbateurs',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de la revision',
                `date_next_review` date DEFAULT NULL,
                `date_answered` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `status` (`status`),
                KEY `users_id` (`users_id`),
                KEY `date_next_review` (`date_next_review`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::APPROVERS)) {
            $DB->doQuery("CREATE TABLE `" . self::APPROVERS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_responsibilityversions_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `status` varchar(20) NOT NULL DEFAULT 'pending',
                `comment` text,
                `date_answered` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_responsibilityversions_id` (`plugin_grcmanager_responsibilityversions_id`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::APPROVERS);
        $migration->dropTable(self::VERSIONS);
    }

    public static function pluginClasses(): array
    {
        return [ResponsibilityVersion::class];
    }
}
