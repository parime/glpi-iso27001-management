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
 * Issue #1902 : tables de la référence énergétique normalisée d'un indicateur de performance
 * énergétique (ISO 50001).
 *
 * - variables pertinentes de l'indicateur (nom, unité) et leur valeur de chaque mois ;
 * - références validées : une ligne par version, jamais modifiée (modèle et données d'apprentissage
 *   complets en JSON) ; un changement majeur signalé est noté à côté, sans toucher au modèle.
 * Les tables existantes ne changent pas : la référence simple d'un indicateur reste telle quelle.
 */
final class EnergyBaselineTables implements FeatureTables
{
    public const VARIABLES = 'glpi_plugin_grcmanager_energyvariables';
    public const VALUES = 'glpi_plugin_grcmanager_energyvariablevalues';
    public const BASELINES = 'glpi_plugin_grcmanager_energybaselines';

    /** @return array<string, array{0: array<string, string>, 1: list<string>}> table => [colonnes, clés] */
    private static function tables(): array
    {
        $id = ['id' => 'int %u NOT NULL AUTO_INCREMENT'];
        $author = [
            'users_id'      => "int %u NOT NULL DEFAULT 0 COMMENT 'Saisi par'",
            'date_creation' => 'timestamp NULL DEFAULT NULL',
        ];

        return [
            self::VARIABLES => [$id + [
                'energyindicators_id' => 'int %u NOT NULL DEFAULT 0',
                'name'                => "varchar(100) NOT NULL DEFAULT ''",
                'unit'                => "varchar(64) NOT NULL DEFAULT ''",
            ] + $author, ['energyindicators_id', 'users_id']],
            self::VALUES    => [$id + [
                'energyvariables_id' => 'int %u NOT NULL DEFAULT 0',
                'month'              => "char(7) NOT NULL DEFAULT '' COMMENT 'AAAA-MM'",
                'value'              => 'decimal(14,3) NOT NULL DEFAULT 0',
            ] + $author, ['energyvariables_id', 'month', 'users_id']],
            self::BASELINES => [$id + [
                'energyindicators_id' => 'int %u NOT NULL DEFAULT 0',
                'version'             => 'int NOT NULL DEFAULT 1',
                'period_start'        => 'date DEFAULT NULL',
                'period_end'          => 'date DEFAULT NULL',
                'model'               => "longtext COMMENT 'Modele et donnees, JSON, jamais modifies'",
                'comment'             => "text COMMENT 'Motif de la validation'",
            ] + $author + [
                'change_date'         => "date DEFAULT NULL COMMENT 'Changement majeur signale'",
                'change_comment'      => 'text',
                'users_id_change'     => 'int %u NOT NULL DEFAULT 0',
            ], ['energyindicators_id', 'users_id', 'users_id_change']],
        ];
    }

    public static function install(string $keySign, string $charset, string $collation): void
    {
        foreach (self::tables() as $table => [$columns, $keys]) {
            SimpleTable::createTable($table, $columns, $keys, $keySign, $charset, $collation);
        }
    }

    public static function migrate(Migration $migration): void
    {
        // Rien à migrer : tables créées par install(), aucune valeur existante modifiée.
    }

    public static function uninstall(Migration $migration): void
    {
        foreach (array_keys(self::tables()) as $table) {
            $migration->dropTable($table);
        }
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
