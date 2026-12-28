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

use GlpiPlugin\Grcmanager\IsmsResources;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsResourceSettings;
use Migration;
use ProfileRight;

/**
 * Issue #1865 : ressources du SMSI (exigence 7.1).
 *
 * - BUDGETS : enveloppe d'une entité pour un exercice (budget accordé, effectifs internes et
 *   prestataires en équivalents temps plein) ;
 * - RESOURCES : coût, charge et financement d'une action de traitement (une ligne) ou d'une mesure
 *   (une ligne par exercice et par entité, la SoA pouvant être commune). Le coût prévu d'une action
 *   reste dans sa colonne `cost` (#541) : une seule valeur, jamais recopiée ici. Les coûts d'un
 *   projet GLPI lié sont lus dans le projet.
 *
 * Droit « Budget du SMSI » : registre nouveau, donné au Super-Admin et à la personne qui installe,
 * à sa création seulement ; ensuite, une mise à jour ne touche plus aux droits réglés.
 */
final class IsmsResourceTables implements FeatureTables
{
    public const BUDGETS = 'glpi_plugin_grcmanager_ismsbudgets';
    public const RESOURCES = 'glpi_plugin_grcmanager_ismsresources';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::BUDGETS)) {
            $DB->doQuery("CREATE TABLE `" . self::BUDGETS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `fiscal_year` int NOT NULL DEFAULT 0 COMMENT 'Annee de debut de l exercice',
                `budget` decimal(14,2) DEFAULT NULL COMMENT 'Budget accorde',
                `internal_fte` decimal(8,2) DEFAULT NULL COMMENT 'Effectifs internes (ETP)',
                `contractor_fte` decimal(8,2) DEFAULT NULL COMMENT 'Prestataires (ETP)',
                `comment` text,
                `users_id_lastupdater` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `entity_year` (`entities_id`, `fiscal_year`),
                KEY `fiscal_year` (`fiscal_year`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::RESOURCES)) {
            $DB->doQuery("CREATE TABLE `" . self::RESOURCES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'Action de traitement ou mesure',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `fiscal_year` int DEFAULT NULL COMMENT 'Annee de debut de l exercice',
                `planned_cost` decimal(14,2) DEFAULT NULL COMMENT 'Mesures seulement',
                `actual_cost` decimal(14,2) DEFAULT NULL,
                `effort_days` decimal(8,2) DEFAULT NULL COMMENT 'Charge en jours',
                `is_funded` tinyint NOT NULL DEFAULT 0 COMMENT 'Financement accorde',
                `users_id_lastupdater` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `item_year` (`itemtype`, `items_id`, `entities_id`, `fiscal_year`),
                KEY `entities_id` (`entities_id`),
                KEY `fiscal_year` (`fiscal_year`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
        if (InitialRights::isNew(IsmsResources::BUDGET_RIGHT)) {
            ProfileRight::addProfileRights([IsmsResources::BUDGET_RIGHT]);
            InitialRights::grant(IsmsResources::BUDGET_RIGHT, READ | UPDATE);
        }
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::RESOURCES);
        $migration->dropTable(self::BUDGETS);
        ProfileRight::deleteProfileRights([IsmsResources::BUDGET_RIGHT]);
        IsmsResourceSettings::uninstall();
    }

    public static function pluginClasses(): array
    {
        return [IsmsResources::class];
    }
}
