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
 * Issue #1824 : exécution d'une demande d'exercice des droits dans GLPI. Une table relie la demande au
 * compte GLPI de la personne concernée (une ligne par demande, table à part : la table des demandes est
 * créée après les tables des fonctionnalités à l'installation) ; chaque export (droit d'accès) et
 * chaque anonymisation (droit à l'effacement) laisse une ligne d'exécution : date, auteur, compteurs,
 * document de preuve. Aucune donnée d'identité dans ces tables.
 */
final class DataSubjectExecutionTables implements FeatureTables
{
    public const EXECUTIONS = 'glpi_plugin_grcmanager_datasubjectexecutions';

    public const SUBJECTS = 'glpi_plugin_grcmanager_datasubjectsubjects';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::SUBJECTS)) {
            $DB->doQuery("CREATE TABLE `" . self::SUBJECTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_datasubjectrequests_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Compte GLPI de la personne concernee',
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `plugin_grcmanager_datasubjectrequests_id` (`plugin_grcmanager_datasubjectrequests_id`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if ($DB->tableExists(self::EXECUTIONS)) {
            return;
        }
        $DB->doQuery("CREATE TABLE `" . self::EXECUTIONS . "` (
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `plugin_grcmanager_datasubjectrequests_id` int {$keySign} NOT NULL DEFAULT 0,
            `users_id_subject` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Compte GLPI de la personne concernee',
            `action` varchar(32) NOT NULL DEFAULT '' COMMENT 'access_export, erasure',
            `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Personne qui a execute',
            `date` timestamp NULL DEFAULT NULL,
            `documents_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Rapport joint a la demande',
            `summary` text COMMENT 'Compteurs par categorie (JSON), sans donnee d identite',
            PRIMARY KEY (`id`),
            KEY `plugin_grcmanager_datasubjectrequests_id` (`plugin_grcmanager_datasubjectrequests_id`),
            KEY `users_id_subject` (`users_id_subject`),
            KEY `users_id` (`users_id`),
            KEY `date` (`date`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::EXECUTIONS);
        $migration->dropTable(self::SUBJECTS);
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
