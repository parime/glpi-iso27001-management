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

use GlpiPlugin\Grcmanager\Services\Risk\FinancialEstimateSettings;
use GlpiPlugin\Grcmanager\Services\Risk\FinancialExposureRules;
use Migration;

/**
 * Issue #541 : estimation financière prospective des risques, facultative. Pas de table propre :
 * - sur les risques, les huit valeurs saisies (fréquence annuelle et fourchette de perte, avant et
 *   après traitement) et les deux pertes annuelles estimées qui en sont calculées, enregistrées pour
 *   trier et filtrer le registre. La table des risques est créée par l'installeur avant le passage
 *   des tables découvertes : ces colonnes sont ajoutées ici, sur une installation neuve comme à la
 *   mise à jour ;
 * - sur les actions de traitement, le coût de l'action et la part de la réduction qu'on lui
 *   attribue. Sur une installation neuve, cette table est créée par RiskTreatmentItemTables, avec
 *   ces deux colonnes à la fin ; ici, elles sont ajoutées à une table existante, au même endroit.
 *
 * Colonnes sans commentaire, comme dans le CREATE TABLE, pour qu'une mise à jour donne le même
 * schéma qu'une installation neuve. Rejouable. Les colonnes partent avec leurs tables
 * (Installer::uninstall()) ; les réglages sont supprimés ici.
 */
final class FinancialExposureTables implements FeatureTables
{
    public const RISKS = 'glpi_plugin_grcmanager_risks';
    public const ACTIONS = 'glpi_plugin_grcmanager_risktreatmentactions';

    /** Colonnes des actions de traitement, dans l'ordre (mêmes types que le CREATE TABLE). */
    public const ACTION_COLUMNS = [
        'cost'            => 'decimal(14,2) DEFAULT NULL',
        'reduction_share' => 'decimal(5,2) DEFAULT NULL',
    ];

    public static function install(string $keySign, string $charset, string $collation): void
    {
        // Aucune table propre.
    }

    /**
     * Colonnes des risques, dans l'ordre.
     *
     * @return array<string, string>
     */
    public static function riskColumns(): array
    {
        $columns = [];
        foreach (FinancialExposureRules::inputFields() as $field) {
            $columns[$field] = str_ends_with($field, 'frequency')
                ? 'decimal(12,4) DEFAULT NULL' : 'decimal(14,2) DEFAULT NULL';
        }
        foreach (FinancialExposureRules::COMPUTED_FIELDS as $field) {
            $columns[$field] = 'decimal(14,2) DEFAULT NULL';
        }

        return $columns;
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        foreach ([self::RISKS => self::riskColumns(), self::ACTIONS => self::ACTION_COLUMNS] as $table => $columns) {
            if (!$DB->tableExists($table)) {
                continue;
            }
            $changed = false;
            foreach ($columns as $field => $type) {
                if (!$DB->fieldExists($table, $field)) {
                    $migration->addField($table, $field, $type, ['nodefault' => true]);
                    if (in_array($field, FinancialExposureRules::COMPUTED_FIELDS, true)) {
                        $migration->addKey($table, $field);
                    }
                    $changed = true;
                }
            }
            if ($changed) {
                $migration->migrationOneTable($table);
            }
        }
    }

    public static function uninstall(Migration $migration): void
    {
        FinancialEstimateSettings::uninstall();
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
