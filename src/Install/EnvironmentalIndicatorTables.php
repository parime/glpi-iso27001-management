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

use GlpiPlugin\Grcmanager\EnvironmentalIndicator;
use Migration;

/**
 * Issue #1506 (lot 3) : table des indicateurs de performance environnementale (ISO 14001, 6.2 et
 * 9.1.1).
 *
 * Un indicateur par ligne : domaine (indicateurs de base EMAS), unité, sens attendu, aspect
 * environnemental et objectif liés, valeur de départ, cible, périodicité de mesure, dernière valeur et
 * sa date, valeur précédente (pour l'évolution), prochaine mesure et cible atteinte (calculées),
 * source des données, responsable, lieu, non-conformité liée. Chaque nouvelle valeur est aussi
 * ajoutée aux mesures de l'objectif lié. Création rejouable (table créée si absente).
 */
final class EnvironmentalIndicatorTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_environmentalindicators';

    /** Colonnes : nom => définition SQL (`%u` remplacé par l'attribut de signe des clés). */
    private const COLUMNS = [
        'id'                              => 'int %u NOT NULL AUTO_INCREMENT',
        'entities_id'                     => 'int %u NOT NULL DEFAULT 0',
        'is_recursive'                    => 'tinyint NOT NULL DEFAULT 0',
        'name'                            => "varchar(255) NOT NULL DEFAULT '' COMMENT 'Indicateur'",
        'area'                            => "varchar(16) NOT NULL DEFAULT 'other' COMMENT 'Domaine EMAS'",
        'unit'                            => "varchar(64) NOT NULL DEFAULT '' COMMENT 'Unite'",
        'direction'                       => "varchar(8) NOT NULL DEFAULT 'decrease' COMMENT 'Sens attendu'",
        'environmentalaspects_id'         => "int %u NOT NULL DEFAULT 0 COMMENT 'Aspect environnemental lie'",
        'plugin_grcmanager_objectives_id' => "int %u NOT NULL DEFAULT 0 COMMENT 'Objectif lie'",
        'baseline_value'                  => "decimal(14,3) DEFAULT NULL COMMENT 'Valeur de depart'",
        'baseline_date'                   => 'date DEFAULT NULL',
        'target_value'                    => "decimal(14,3) DEFAULT NULL COMMENT 'Cible'",
        'measure_months'                  => 'tinyint NOT NULL DEFAULT 3',
        'last_value'                      => "decimal(14,3) DEFAULT NULL COMMENT 'Derniere valeur'",
        'last_measure_date'               => 'date DEFAULT NULL',
        'previous_value'                  => "decimal(14,3) DEFAULT NULL COMMENT 'Valeur precedente'",
        'next_measure_date'               => "date DEFAULT NULL COMMENT 'Calcule'",
        'target_reached'                  => "tinyint DEFAULT NULL COMMENT 'Calcule : 1, 0 ou NULL'",
        'data_source'                     => "text COMMENT 'Source des donnees et mode de calcul'",
        'comment'                         => 'text',
        'users_id_owner'                  => "int %u NOT NULL DEFAULT 0 COMMENT 'Responsable de la mesure'",
        'locations_id'                    => "int %u NOT NULL DEFAULT 0 COMMENT 'Lieu de GLPI'",
        'nonconformities_id'              => "int %u NOT NULL DEFAULT 0 COMMENT 'Non-conformite liee'",
        'users_id'                        => "int %u NOT NULL DEFAULT 0 COMMENT 'Saisi par'",
        'date_creation'                   => 'timestamp NULL DEFAULT NULL',
        'date_mod'                        => 'timestamp NULL DEFAULT NULL',
    ];

    /** Colonnes indexées. */
    private const KEYS = [
        'entities_id', 'is_recursive', 'area', 'environmentalaspects_id', 'plugin_grcmanager_objectives_id',
        'last_measure_date', 'next_measure_date', 'target_reached', 'users_id_owner', 'locations_id',
        'nonconformities_id', 'users_id', 'date_creation', 'date_mod',
    ];

    public static function install(string $keySign, string $charset, string $collation): void
    {
        SimpleTable::createTable(self::TABLE, self::COLUMNS, self::KEYS, $keySign, $charset, $collation);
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
        return [EnvironmentalIndicator::class];
    }
}
