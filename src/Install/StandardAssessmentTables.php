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
 * Issue #1880 : évaluation, par entité, des exigences des normes suivies (colonne « standard »,
 * StandardRules) : une seule table pour toutes les normes qui ont un catalogue. Les exigences ne sont
 * pas en base, seulement leur statut, leur justification et leur preuve.
 *
 * Contrôle associé d'une obligation (registre existant) : texte libre et mesure de la SoA. Ces deux
 * colonnes disparaissent avec leur table à la désinstallation.
 */
final class StandardAssessmentTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_standardassessments';
    public const OBLIGATIONS = 'glpi_plugin_grcmanager_complianceobligations';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if ($DB->tableExists(self::TABLE)) {
            return;
        }
        $DB->doQuery("CREATE TABLE `" . self::TABLE . "` (
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `entities_id` int {$keySign} NOT NULL DEFAULT 0,
            `standard` varchar(16) NOT NULL DEFAULT '' COMMENT 'Norme suivie (iso37301...)',
            `code` varchar(16) NOT NULL DEFAULT '' COMMENT 'Numero de l exigence',
            `status` varchar(16) NOT NULL DEFAULT ''
                COMMENT 'vide, compliant, partial, non_compliant, not_applicable',
            `comment` text COMMENT 'Notes, ou justification d une exigence ecartee',
            `documents_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Preuve',
            `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Derniere evaluation par',
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unicity` (`entities_id`, `standard`, `code`),
            KEY `standard` (`standard`),
            KEY `documents_id` (`documents_id`),
            KEY `users_id` (`users_id`),
            KEY `date_creation` (`date_creation`),
            KEY `date_mod` (`date_mod`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
    }

    /** Installation existante ; sur une installation neuve, Installer crée le registre après, avec ces colonnes. */
    public static function migrate(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::OBLIGATIONS)) {
            return;
        }
        if (!$DB->fieldExists(self::OBLIGATIONS, 'compliance_control')) {
            $migration->addField(self::OBLIGATIONS, 'compliance_control', 'text', [
                'comment' => 'Controle en place pour respecter l obligation',
            ]);
        }
        if (!$DB->fieldExists(self::OBLIGATIONS, 'plugin_grcmanager_controls_id')) {
            $migration->addField(self::OBLIGATIONS, 'plugin_grcmanager_controls_id', 'fkey', [
                'comment' => 'Mesure de la SoA associee',
            ]);
            $migration->addKey(self::OBLIGATIONS, 'plugin_grcmanager_controls_id');
        }
        $migration->migrationOneTable(self::OBLIGATIONS);
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::TABLE);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [];
    }
}
