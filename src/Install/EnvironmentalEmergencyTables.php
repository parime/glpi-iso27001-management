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

use GlpiPlugin\Grcmanager\EnvironmentalEmergency;
use Migration;

/**
 * Issue #1506 (lot 2) : table des situations d'urgence environnementales (ISO 14001, 8.2).
 *
 * Un scénario par ligne : aspect environnemental lié, lieu, ce qui peut arriver et ses conséquences,
 * moyens d'intervention, actions pour maîtriser l'événement et en limiter les conséquences, contacts
 * à alerter, personne qui déclenche et coordonne, scénario de crise du plan de continuité lié,
 * périodicité des exercices, dernier exercice avec son résultat et son retour d'expérience,
 * non-conformité liée. La date du prochain exercice est recalculée à chaque enregistrement (tri et
 * filtres de la liste). Création rejouable (table créée si absente).
 */
final class EnvironmentalEmergencyTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_environmentalemergencies';

    /** Colonnes : nom => définition SQL (`%u` remplacé par l'attribut de signe des clés). */
    private const COLUMNS = [
        'id'                      => 'int %u NOT NULL AUTO_INCREMENT',
        'entities_id'             => 'int %u NOT NULL DEFAULT 0',
        'is_recursive'            => 'tinyint NOT NULL DEFAULT 0',
        'name'                    => "varchar(255) NOT NULL DEFAULT '' COMMENT 'Situation d urgence'",
        'environmentalaspects_id' => "int %u NOT NULL DEFAULT 0 COMMENT 'Aspect environnemental lie'",
        'locations_id'            => "int %u NOT NULL DEFAULT 0 COMMENT 'Lieu de GLPI'",
        'scenario'                => "text COMMENT 'Ce qui peut arriver'",
        'consequences'            => "text COMMENT 'Consequences pour l environnement'",
        'response_means'          => "text COMMENT 'Equipements et moyens d intervention'",
        'response_actions'        => "text COMMENT 'Actions de maitrise et de limitation'",
        'alert_contacts'          => "text COMMENT 'Autorites et secours a alerter'",
        'users_id_owner'          => "int %u NOT NULL DEFAULT 0 COMMENT 'Declenche et coordonne'",
        'crisisscenarios_id'      => "int %u NOT NULL DEFAULT 0 COMMENT 'Scenario de crise du PCA'",
        'exercise_months'         => 'tinyint NOT NULL DEFAULT 12',
        'last_exercise_date'      => 'date DEFAULT NULL',
        'last_exercise_result'    => "varchar(8) NOT NULL DEFAULT '' COMMENT 'success, partial, failed'",
        'lessons_learned'         => "text COMMENT 'Retour d experience'",
        'next_exercise_date'      => "date DEFAULT NULL COMMENT 'Calcule'",
        'nonconformities_id'      => "int %u NOT NULL DEFAULT 0 COMMENT 'Non-conformite liee'",
        'users_id'                => "int %u NOT NULL DEFAULT 0 COMMENT 'Saisi par'",
        'date_creation'           => 'timestamp NULL DEFAULT NULL',
        'date_mod'                => 'timestamp NULL DEFAULT NULL',
    ];

    /** Colonnes indexées. */
    private const KEYS = [
        'entities_id', 'is_recursive', 'environmentalaspects_id', 'locations_id', 'users_id_owner',
        'crisisscenarios_id', 'last_exercise_date', 'last_exercise_result', 'next_exercise_date',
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
        return [EnvironmentalEmergency::class];
    }
}
