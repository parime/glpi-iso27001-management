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

use GlpiPlugin\Grcmanager\OccupationalRisk;
use Migration;

/**
 * Issue #1508 (lot 1) : table du registre des dangers et risques professionnels (ISO 45001, 6.1.2 ;
 * document unique d'évaluation des risques en France).
 *
 * Un risque par ligne : unité de travail (et lieu de GLPI facultatif), famille de danger, situation
 * d'exposition, nombre de personnes exposées, cotation initiale (gravité x probabilité), mesures en
 * place, cotation résiduelle, actions prévues avec leur type (principes généraux de prévention), leur
 * échéance et leur responsable, statut, date de la dernière mise à jour, non-conformité liée. Les
 * scores et le niveau actuel sont recalculés à chaque enregistrement (tri et filtres de la liste).
 * Création rejouable (table créée si absente).
 */
final class OccupationalRiskTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_occupationalrisks';

    /**
     * Colonnes de la table : nom => définition SQL (`%u` remplacé par l'attribut de signe des clés).
     */
    private const COLUMNS = [
        'id'                   => 'int %u NOT NULL AUTO_INCREMENT',
        'entities_id'          => 'int %u NOT NULL DEFAULT 0',
        'is_recursive'         => 'tinyint NOT NULL DEFAULT 0',
        'name'                 => "varchar(255) NOT NULL DEFAULT '' COMMENT 'Risque'",
        'work_unit'            => "varchar(255) NOT NULL DEFAULT '' COMMENT 'Unite de travail'",
        'locations_id'         => "int %u NOT NULL DEFAULT 0 COMMENT 'Lieu de GLPI'",
        'hazard_category'      => "varchar(16) NOT NULL DEFAULT 'other' COMMENT 'Famille de danger'",
        'exposure'             => "text COMMENT 'Situation d exposition'",
        'exposed_count'        => 'int %u NOT NULL DEFAULT 0',
        'severity'             => 'tinyint NOT NULL DEFAULT 1',
        'probability'          => 'tinyint NOT NULL DEFAULT 1',
        'initial_score'        => 'tinyint NOT NULL DEFAULT 1',
        'existing_measures'    => "text COMMENT 'Mesures en place'",
        'residual_severity'    => 'tinyint NOT NULL DEFAULT 0',
        'residual_probability' => 'tinyint NOT NULL DEFAULT 0',
        'residual_score'       => 'tinyint NOT NULL DEFAULT 0',
        'current_level'        => "varchar(8) NOT NULL DEFAULT 'low' COMMENT 'high, medium, low'",
        'planned_actions'      => "text COMMENT 'Actions prevues'",
        'measure_type'         => "varchar(16) NOT NULL DEFAULT '' COMMENT 'Type de mesure prevue'",
        'action_due_date'      => 'date DEFAULT NULL',
        'users_id_owner'       => "int %u NOT NULL DEFAULT 0 COMMENT 'Responsable des actions'",
        'status'               => "varchar(16) NOT NULL DEFAULT 'identified' COMMENT 'Statut'",
        'last_review_date'     => "date DEFAULT NULL COMMENT 'Derniere mise a jour'",
        'nonconformities_id'   => "int %u NOT NULL DEFAULT 0 COMMENT 'Non-conformite liee'",
        'users_id'             => "int %u NOT NULL DEFAULT 0 COMMENT 'Saisi par'",
        'date_creation'        => 'timestamp NULL DEFAULT NULL',
        'date_mod'             => 'timestamp NULL DEFAULT NULL',
    ];

    /** Colonnes indexées (une clé simple chacune). */
    private const KEYS = [
        'entities_id', 'is_recursive', 'locations_id', 'hazard_category', 'current_level', 'action_due_date',
        'users_id_owner', 'status', 'last_review_date', 'nonconformities_id', 'users_id', 'date_creation',
        'date_mod',
    ];

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if ($DB->tableExists(self::TABLE)) {
            return;
        }
        $lines = [];
        foreach (self::COLUMNS as $column => $definition) {
            $lines[] = '`' . $column . '` ' . str_replace('%u', $keySign, $definition);
        }
        $lines[] = 'PRIMARY KEY (`id`)';
        foreach (self::KEYS as $key) {
            $lines[] = 'KEY `' . $key . '` (`' . $key . '`)';
        }
        $DB->doQuery('CREATE TABLE `' . self::TABLE . "` (\n    " . implode(",\n    ", $lines)
            . "\n) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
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
        return [OccupationalRisk::class];
    }
}
