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
 * Issue #1886 : registre Swift CSCF. Type d'architecture réglé par entité GLPI, une fiche par mesure pour
 * chaque entité réglée, et le suivi de l'attestation annuelle (table à part : il est gardé quand l'entité
 * n'est plus suivie). Tables créées si absentes à chaque installation ou mise à jour (rejouable),
 * supprimées à la désinstallation.
 */
final class SwiftTables implements FeatureTables
{
    public const ENTITIES = 'glpi_plugin_grcmanager_swiftentities';
    public const REQUIREMENTS = 'glpi_plugin_grcmanager_swiftrequirements';
    public const ATTESTATIONS = 'glpi_plugin_grcmanager_swiftattestations';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        EntityRegisterSchema::install(
            self::ENTITIES,
            self::REQUIREMENTS,
            'A1, A2, A3, A4, B',
            'Identifiant de la mesure, ex. 1.1, 2.11A',
            16,
            $keySign,
            $charset,
            $collation
        );
        if (!$DB->fieldExists(self::REQUIREMENTS, 'level', false)) {
            $DB->doQuery("ALTER TABLE `" . self::REQUIREMENTS . "`
                ADD COLUMN `level` varchar(16) NOT NULL DEFAULT ''
                    COMMENT 'mandatory, advisory, vide = catalogue' AFTER `code`");
        }
        if (!$DB->tableExists(self::ATTESTATIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::ATTESTATIONS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable, prevenu dans Mon espace',
                `assessed_on` date DEFAULT NULL COMMENT 'Derniere evaluation independante',
                `attested_on` date DEFAULT NULL COMMENT 'Derniere attestation envoyee a Swift',
                `levels_checked_on` date DEFAULT NULL COMMENT 'Classement verifie sur le document Swift',
                `levels_checked_by` int {$keySign} NOT NULL DEFAULT 0,
                `levels_hash` varchar(64) NOT NULL DEFAULT '' COMMENT 'Empreinte du classement verifie',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `entities_id` (`entities_id`),
                KEY `users_id` (`users_id`),
                KEY `levels_checked_by` (`levels_checked_by`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::ATTESTATIONS);
        EntityRegisterSchema::uninstall($migration, self::ENTITIES, self::REQUIREMENTS);
    }

    public static function pluginClasses(): array
    {
        return [\GlpiPlugin\Grcmanager\SwiftRequirement::class];
    }
}
