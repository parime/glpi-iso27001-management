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
 * Issue #1890 : suivi des obligations AI Act d'un système d'IA à haut risque. Une ligne de renseignements par
 * système (rôle complémentaire, annexe, base de données de l'UE, déclaration de conformité, journaux), une
 * ligne par obligation suivie, et les personnes désignées pour le contrôle humain. Tables créées si absentes
 * (rejouable), supprimées à la désinstallation.
 */
final class AiSystemObligationTables implements FeatureTables
{
    public const PROFILES = 'glpi_plugin_grcmanager_aisystems_aiact';
    public const OBLIGATIONS = 'glpi_plugin_grcmanager_aisystems_obligations';
    public const OVERSEERS = 'glpi_plugin_grcmanager_aisystems_overseers';

    public const TABLES = [self::PROFILES, self::OBLIGATIONS, self::OVERSEERS];

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $system = "`id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_aisystems_id` int {$keySign} NOT NULL DEFAULT 0,";
        $definitions = [
            self::PROFILES    => "
                `also_provider` tinyint NOT NULL DEFAULT 0 COMMENT 'Aussi fournisseur du systeme',
                `also_deployer` tinyint NOT NULL DEFAULT 0 COMMENT 'Aussi deployeur du systeme',
                `annex` varchar(8) NOT NULL DEFAULT '' COMMENT 'annex3, annex1 ; vide : non precise',
                `eu_database_reference` varchar(255) NOT NULL DEFAULT ''
                    COMMENT 'Numero ou adresse dans la base de donnees de l UE',
                `declaration_date` date DEFAULT NULL COMMENT 'Declaration UE de conformite',
                `log_months` int NOT NULL DEFAULT 0 COMMENT 'Conservation des journaux en mois, 0 : non precise',
                `log_location` varchar(255) NOT NULL DEFAULT '' COMMENT 'Lieu de conservation des journaux',
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_aisystems_id`),
                KEY `date_mod` (`date_mod`)",
            self::OBLIGATIONS => "
                `code` varchar(32) NOT NULL DEFAULT '' COMMENT 'Voir AiActObligationRules::OBLIGATIONS',
                `status` varchar(16) NOT NULL DEFAULT 'todo' COMMENT 'todo, in_progress, done, not_applicable',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable',
                `date_due` date DEFAULT NULL,
                `documents_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Preuve, document joint au systeme',
                `justification` text,
                `users_id_editor` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Derniere personne a avoir enregistre',
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_aisystems_id`, `code`),
                KEY `users_id` (`users_id`),
                KEY `documents_id` (`documents_id`),
                KEY `users_id_editor` (`users_id_editor`),
                KEY `date_mod` (`date_mod`)",
            self::OVERSEERS   => "
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Personne chargee du controle humain',
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_aisystems_id`, `users_id`),
                KEY `users_id` (`users_id`)",
        ];
        foreach ($definitions as $table => $columns) {
            if (!$DB->tableExists($table)) {
                $DB->doQuery(
                    "CREATE TABLE `{$table}` ({$system}{$columns}"
                    . ") ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}"
                );
            }
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        foreach (self::TABLES as $table) {
            $migration->dropTable($table);
        }
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
