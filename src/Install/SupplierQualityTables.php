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

use GlpiPlugin\Grcmanager\Services\Quality\SupplierQualityRules;
use GlpiPlugin\Grcmanager\SupplierQualityEvaluation;
use Migration;

/**
 * Issue #1507 (lot 7) : évaluations qualité des fournisseurs de GLPI (ISO 9001, 8.4). Une ligne par
 * évaluation : fournisseur, type (sélection, réévaluation périodique, après un événement), date,
 * notes des critères qualité (0 : non évalué, 1 à 4), score calculé, décision, conditions ou motif,
 * prochaine réévaluation, évaluateur. Entité : celle du fournisseur.
 *
 * Désinstallation : la table.
 */
final class SupplierQualityTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_supplierqualityevaluations';

    /** Index de la table, en plus de la clé primaire. */
    private const KEYS = [
        'entities_id', 'is_recursive', 'suppliers_id', 'evaluation_date', 'decision', 'next_review_date',
        'users_id', 'date_creation', 'date_mod',
    ];

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if ($DB->tableExists(self::TABLE)) {
            return;
        }
        $columns = [
            "`id` int {$keySign} NOT NULL AUTO_INCREMENT",
            "`entities_id` int {$keySign} NOT NULL DEFAULT 0",
            '`is_recursive` tinyint NOT NULL DEFAULT 0',
            "`suppliers_id` int {$keySign} NOT NULL DEFAULT 0",
            "`kind` varchar(16) NOT NULL DEFAULT 'periodic' COMMENT 'selection, periodic, event'",
            '`evaluation_date` date DEFAULT NULL',
        ];
        // Notes des critères qualité : 0 non évalué, 1 à 4.
        foreach (SupplierQualityRules::CRITERIA as $column) {
            $columns[] = "`{$column}` tinyint NOT NULL DEFAULT 0";
        }
        array_push(
            $columns,
            "`score` int DEFAULT NULL COMMENT 'Pourcentage calcule'",
            "`decision` varchar(16) NOT NULL DEFAULT '' COMMENT 'approved, conditional, rejected'",
            "`justification` text COMMENT 'Conditions ou motif'",
            '`next_review_date` date DEFAULT NULL',
            '`comment` text',
            "`users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Evaluateur'",
            '`date_creation` timestamp NULL DEFAULT NULL',
            '`date_mod` timestamp NULL DEFAULT NULL',
            'PRIMARY KEY (`id`)'
        );
        foreach (self::KEYS as $key) {
            $columns[] = "KEY `{$key}` (`{$key}`)";
        }
        $DB->doQuery('CREATE TABLE `' . self::TABLE . '` (' . implode(', ', $columns)
            . ") ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::TABLE);
    }

    public static function pluginClasses(): array
    {
        return [SupplierQualityEvaluation::class];
    }
}
