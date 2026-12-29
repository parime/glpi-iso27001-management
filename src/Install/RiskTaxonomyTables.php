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

use DBConnection;
use Migration;

/**
 * Issue #1181 : taxonomie hiérarchique des risques.
 *
 * - table des catégories de risque : familles ajoutées par l'organisation (racines) et
 *   sous-catégories (sous une famille d'origine ou ajoutée, sur plusieurs niveaux), avec appétence,
 *   tolérance et déclaration d'appétence facultatives, héritées par les sous-catégories ;
 * - quatre colonnes du registre des risques : la sous-catégorie, la vélocité, la tendance et la
 *   position par rapport à l'appétence (recalculée à chaque enregistrement du risque, de l'appétence
 *   ou de la taxonomie, pour filtrer et trier le registre).
 *
 * Les cinq familles d'origine restent les clés de la colonne `category` (indicateurs, audits,
 * notifications) et leur appétence reste dans glpi_plugin_grcmanager_riskappetites : rien n'est
 * déplacé, les risques existants gardent leur famille, sans sous-catégorie. Leur position est
 * calculée une fois à la mise à jour. Colonnes ajoutées si elles manquent (rejouable) ; la table des
 * risques disparaît à la désinstallation (Installer::uninstall()), colonnes comprises.
 */
final class RiskTaxonomyTables implements FeatureTables
{
    public const RISKS      = 'glpi_plugin_grcmanager_risks';
    public const CATEGORIES = 'glpi_plugin_grcmanager_riskcategories';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if ($DB->tableExists(self::CATEGORIES)) {
            return;
        }
        $DB->doQuery("CREATE TABLE `" . self::CATEGORIES . "` (
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Libelle de la categorie',
            `code` varchar(32) NOT NULL DEFAULT '' COMMENT 'Code court facultatif',
            `plugin_grcmanager_riskcategories_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Parent, 0 = racine',
            `category` varchar(32) NOT NULL DEFAULT '' COMMENT 'Famille du registre, vide pour une famille ajoutee',
            `is_family` tinyint NOT NULL DEFAULT 0 COMMENT 'Famille ajoutee (racine), cle tx<id>',
            `appetite_level` varchar(16) NOT NULL DEFAULT '' COMMENT 'Vide = herite du parent',
            `tolerance_level` varchar(16) NOT NULL DEFAULT '' COMMENT 'Vide = appetite_level',
            `statement` text COMMENT 'Declaration d appetence',
            `users_id_approval` int {$keySign} NOT NULL DEFAULT 0,
            `is_direction_approval` tinyint NOT NULL DEFAULT 0,
            `date_approval` timestamp NULL DEFAULT NULL,
            `comment` text,
            `date_mod` timestamp NULL DEFAULT NULL,
            `date_creation` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `plugin_grcmanager_riskcategories_id` (`plugin_grcmanager_riskcategories_id`),
            KEY `category` (`category`),
            KEY `is_family` (`is_family`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::RISKS)) {
            return;
        }
        $columns = [
            'plugin_grcmanager_riskcategories_id' => [
                "int " . DBConnection::getDefaultPrimaryKeySignOption() . " NOT NULL DEFAULT 0",
                'Sous-categorie de la taxonomie, 0 = la famille seule',
            ],
            'velocity' => [
                "varchar(16) NOT NULL DEFAULT ''",
                'Delai de materialisation : immediate, weeks, months, years',
            ],
            'trend' => ["varchar(16) NOT NULL DEFAULT ''", 'Tendance : increasing, stable, decreasing'],
            'appetite_position' => [
                "varchar(16) NOT NULL DEFAULT 'undefined'",
                'Position par rapport a l appetence : within, above_appetite, above_tolerance, undefined',
            ],
        ];
        $added = false;
        foreach ($columns as $field => [$type, $comment]) {
            if (!$DB->fieldExists(self::RISKS, $field)) {
                $migration->addField(self::RISKS, $field, $type, ['nodefault' => true, 'comment' => $comment]);
                $migration->addKey(self::RISKS, $field);
                $added = true;
            }
        }
        if ($added) {
            $migration->migrationOneTable(self::RISKS);
            // Position des risques existants, calculée une fois avec les réglages d'appétence actuels.
            \GlpiPlugin\Grcmanager\RiskAppetite::refreshPositions(false);
        }
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::CATEGORIES);
    }

    public static function pluginClasses(): array
    {
        return [\GlpiPlugin\Grcmanager\RiskCategory::class];
    }
}
