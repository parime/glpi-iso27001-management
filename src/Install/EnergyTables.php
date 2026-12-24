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

use GlpiPlugin\Grcmanager\EnergyAction;
use GlpiPlugin\Grcmanager\EnergyConsumption;
use GlpiPlugin\Grcmanager\EnergyIndicator;
use GlpiPlugin\Grcmanager\EnergyUse;
use Migration;

/**
 * Issue #1812 : tables de la rubrique « Énergie (ISO 50001) ».
 *
 * - usages énergétiques (revue énergétique, 6.3) : usage, énergie et famille d'usage, consommation
 *   annuelle estimée en kWh, significatif ou non et pourquoi, variables pertinentes, personnes dont
 *   le travail influe sur l'usage, pistes d'amélioration, dernière revue et périodicité, prochaine
 *   revue (calculée), lieu, responsable, non-conformité liée ;
 * - indicateurs de performance énergétique (6.4, 6.5, 9.1.1) : usage suivi, unité, sens attendu,
 *   situation de référence (valeur et période), normalisation, cible et échéance, mesures (comme
 *   les indicateurs environnementaux), objectif lié, source des données ;
 * - plans d'action énergie (6.2) : action, usage et indicateur visés, objectif, responsable,
 *   échéance, statut, gains attendus et constatés, méthode de vérification ;
 * - relevés de consommation (6.6, lot 3) : période, énergie, quantité et unité, équivalent en kWh,
 *   usage, lieu et élément du parc, origine (saisie ou import CSV).
 * Création rejouable (tables créées si absentes).
 */
final class EnergyTables implements FeatureTables
{
    public const USES = 'glpi_plugin_grcmanager_energyuses';
    public const INDICATORS = 'glpi_plugin_grcmanager_energyindicators';
    public const ACTIONS = 'glpi_plugin_grcmanager_energyactions';
    public const CONSUMPTIONS = 'glpi_plugin_grcmanager_energyconsumptions';

    /** Colonnes communes de début et de fin. */
    private const HEAD = [
        'id'           => 'int %u NOT NULL AUTO_INCREMENT',
        'entities_id'  => 'int %u NOT NULL DEFAULT 0',
        'is_recursive' => 'tinyint NOT NULL DEFAULT 0',
        'name'         => "varchar(255) NOT NULL DEFAULT ''",
    ];
    private const TAIL = [
        'comment'       => 'text',
        'users_id'      => "int %u NOT NULL DEFAULT 0 COMMENT 'Saisi par'",
        'date_creation' => 'timestamp NULL DEFAULT NULL',
        'date_mod'      => 'timestamp NULL DEFAULT NULL',
    ];

    private const USE_COLUMNS = [
        'energy_type'              => "varchar(16) NOT NULL DEFAULT 'other' COMMENT 'Energie'",
        'use_category'             => "varchar(16) NOT NULL DEFAULT 'other' COMMENT 'Famille d''usage'",
        'annual_consumption'       => "decimal(14,3) DEFAULT NULL COMMENT 'Consommation annuelle estimee (kWh)'",
        'is_significant'           => 'tinyint NOT NULL DEFAULT 0',
        'significance_reason'      => "varchar(16) NOT NULL DEFAULT '' COMMENT 'consumption, potential, both'",
        'relevant_variables'       => "text COMMENT 'Variables pertinentes'",
        'people_involved'          => "text COMMENT 'Personnes dont le travail influe sur l''usage'",
        'improvement_opportunities' => "text COMMENT 'Pistes d''amelioration'",
        'review_months'            => 'tinyint NOT NULL DEFAULT 12',
        'last_review_date'         => 'date DEFAULT NULL',
        'next_review_date'         => "date DEFAULT NULL COMMENT 'Calcule'",
        'users_id_owner'           => "int %u NOT NULL DEFAULT 0 COMMENT 'Responsable de l''usage'",
        'locations_id'             => "int %u NOT NULL DEFAULT 0 COMMENT 'Lieu de GLPI'",
        'nonconformities_id'       => "int %u NOT NULL DEFAULT 0 COMMENT 'Non-conformite liee'",
    ];

    private const INDICATOR_COLUMNS = [
        'energyuses_id'                   => "int %u NOT NULL DEFAULT 0 COMMENT 'Usage suivi'",
        'unit'                            => "varchar(64) NOT NULL DEFAULT '' COMMENT 'Unite'",
        'direction'                       => "varchar(8) NOT NULL DEFAULT 'decrease' COMMENT 'Sens attendu'",
        'plugin_grcmanager_objectives_id' => "int %u NOT NULL DEFAULT 0 COMMENT 'Objectif lie'",
        'baseline_value'                  => "decimal(14,3) DEFAULT NULL COMMENT 'Situation de reference'",
        'baseline_start'                  => 'date DEFAULT NULL',
        'baseline_end'                    => 'date DEFAULT NULL',
        'normalisation'                   => "text COMMENT 'Variables pertinentes et normalisation'",
        'target_value'                    => "decimal(14,3) DEFAULT NULL COMMENT 'Cible'",
        'target_date'                     => 'date DEFAULT NULL',
        'measure_months'                  => 'tinyint NOT NULL DEFAULT 3',
        'last_value'                      => "decimal(14,3) DEFAULT NULL COMMENT 'Derniere valeur'",
        'last_measure_date'               => 'date DEFAULT NULL',
        'previous_value'                  => "decimal(14,3) DEFAULT NULL COMMENT 'Valeur precedente'",
        'next_measure_date'               => "date DEFAULT NULL COMMENT 'Calcule'",
        'target_reached'                  => "tinyint DEFAULT NULL COMMENT 'Calcule : 1, 0 ou NULL'",
        'data_source'                     => "text COMMENT 'Source des donnees et plan de collecte'",
        'users_id_owner'                  => "int %u NOT NULL DEFAULT 0 COMMENT 'Responsable de la mesure'",
        'locations_id'                    => "int %u NOT NULL DEFAULT 0 COMMENT 'Lieu de GLPI'",
        'nonconformities_id'              => "int %u NOT NULL DEFAULT 0 COMMENT 'Non-conformite liee'",
    ];

    private const ACTION_COLUMNS = [
        'description'                     => 'text',
        'energyuses_id'                   => "int %u NOT NULL DEFAULT 0 COMMENT 'Usage vise'",
        'energyindicators_id'             => "int %u NOT NULL DEFAULT 0 COMMENT 'Indicateur vise'",
        'plugin_grcmanager_objectives_id' => "int %u NOT NULL DEFAULT 0 COMMENT 'Objectif lie'",
        'users_id_owner'                  => "int %u NOT NULL DEFAULT 0 COMMENT 'Responsable'",
        'due_date'                        => 'date DEFAULT NULL',
        'status'                          => "varchar(16) NOT NULL DEFAULT 'planned'",
        'done_date'                       => 'date DEFAULT NULL',
        'expected_savings'                => "decimal(14,3) DEFAULT NULL COMMENT 'Gain attendu (kWh par an)'",
        'verified_savings'                => "decimal(14,3) DEFAULT NULL COMMENT 'Gain constate (kWh par an)'",
        'verification_method'             => "text COMMENT 'Verification du resultat'",
        'nonconformities_id'              => "int %u NOT NULL DEFAULT 0 COMMENT 'Non-conformite liee'",
    ];

    private const CONSUMPTION_COLUMNS = [
        'energyuses_id' => "int %u NOT NULL DEFAULT 0 COMMENT 'Usage concerne'",
        'energy_type'   => "varchar(16) NOT NULL DEFAULT 'other' COMMENT 'Energie'",
        'period_start'  => 'date DEFAULT NULL',
        'period_end'    => 'date DEFAULT NULL',
        'quantity'      => "decimal(14,3) DEFAULT NULL COMMENT 'Quantite dans l''unite du releve'",
        'unit'          => "varchar(16) NOT NULL DEFAULT 'kwh'",
        'kwh'           => "decimal(14,3) DEFAULT NULL COMMENT 'Equivalent en kWh'",
        'locations_id'  => "int %u NOT NULL DEFAULT 0 COMMENT 'Lieu de GLPI'",
        'itemtype'      => "varchar(100) NOT NULL DEFAULT '' COMMENT 'Element du parc'",
        'items_id'      => 'int %u NOT NULL DEFAULT 0',
        'source'        => "varchar(8) NOT NULL DEFAULT 'manual' COMMENT 'manual ou csv'",
    ];

    private const KEYS = [
        self::USES       => [
            'entities_id', 'is_recursive', 'energy_type', 'use_category', 'is_significant', 'next_review_date',
            'users_id_owner', 'locations_id', 'nonconformities_id', 'users_id', 'date_mod',
        ],
        self::INDICATORS => [
            'entities_id', 'is_recursive', 'energyuses_id', 'plugin_grcmanager_objectives_id', 'next_measure_date',
            'target_reached', 'users_id_owner', 'locations_id', 'nonconformities_id', 'users_id', 'date_mod',
        ],
        self::ACTIONS    => [
            'entities_id', 'is_recursive', 'energyuses_id', 'energyindicators_id', 'plugin_grcmanager_objectives_id',
            'users_id_owner', 'due_date', 'status', 'nonconformities_id', 'users_id', 'date_mod',
        ],
        self::CONSUMPTIONS => [
            'entities_id', 'is_recursive', 'energyuses_id', 'energy_type', 'period_start', 'period_end',
            'locations_id', 'items_id', 'users_id', 'date_mod',
        ],
    ];

    /** @return array<string, array<string, string>> table => colonnes */
    private static function tables(): array
    {
        return [
            self::USES       => self::HEAD + self::USE_COLUMNS + self::TAIL,
            self::INDICATORS => self::HEAD + self::INDICATOR_COLUMNS + self::TAIL,
            self::ACTIONS    => self::HEAD + self::ACTION_COLUMNS + self::TAIL,
            self::CONSUMPTIONS => self::HEAD + self::CONSUMPTION_COLUMNS + self::TAIL,
        ];
    }

    public static function install(string $keySign, string $charset, string $collation): void
    {
        foreach (self::tables() as $table => $columns) {
            SimpleTable::createTable($table, $columns, self::KEYS[$table], $keySign, $charset, $collation);
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        foreach (array_keys(self::tables()) as $table) {
            $migration->dropTable($table);
        }
    }

    public static function pluginClasses(): array
    {
        return [EnergyUse::class, EnergyIndicator::class, EnergyAction::class, EnergyConsumption::class];
    }
}
