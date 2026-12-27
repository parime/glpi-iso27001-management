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

use GlpiPlugin\Grcmanager\QrqcBoard;
use Migration;

/**
 * Issue #1832 : tables du tableau QRQC d'équipe (rubrique « Santé et sécurité au travail »).
 *
 * - tableaux : équipe (groupe de GLPI), lieu et unité de travail (ceux du registre des accidents,
 *   incidents et presque-accidents), indicateur de performance suivi (nom, unité, cible, sens, objectif
 *   lié) ;
 * - jours : jour sûr validé et valeur de l'indicateur, une ligne par tableau et par jour ;
 * - objectifs de la semaine : trois au plus par semaine, état, objectif du système de management lié ;
 * - actions : non-conformités existantes suivies par le tableau (lien seulement, rien n'est recopié) ;
 * - lot 2 : votes d'état d'esprit (note de 1 à 5 et semaine, sans compte ni heure : anonymes),
 *   réunions clôturées (date, durée, animateur, nombre de présents) et durée de chaque zone du
 *   chronomètre sur le tableau.
 * Les accidents et incidents restent dans leur registre, les actions dans les non-conformités : le
 * tableau ne fait que les relier. Création rejouable (tables créées si absentes).
 */
final class QrqcTables implements FeatureTables
{
    public const BOARDS = 'glpi_plugin_grcmanager_qrqcboards';
    public const DAYS = 'glpi_plugin_grcmanager_qrqcdays';
    public const GOALS = 'glpi_plugin_grcmanager_qrqcgoals';
    public const ACTIONS = 'glpi_plugin_grcmanager_qrqcactions';
    public const MOODS = 'glpi_plugin_grcmanager_qrqcmoods';
    public const MEETINGS = 'glpi_plugin_grcmanager_qrqcmeetings';

    public const BOARD_FK = 'plugin_grcmanager_qrqcboards_id';

    private const BOARD_COLUMNS = [
        'id'                              => 'int %u NOT NULL AUTO_INCREMENT',
        'entities_id'                     => 'int %u NOT NULL DEFAULT 0',
        'is_recursive'                    => 'tinyint NOT NULL DEFAULT 0',
        'name'                            => "varchar(255) NOT NULL DEFAULT '' COMMENT 'Equipe'",
        'groups_id'                       => "int %u NOT NULL DEFAULT 0 COMMENT 'Groupe de GLPI'",
        'locations_id'                    => "int %u NOT NULL DEFAULT 0 COMMENT 'Lieu de GLPI'",
        'work_unit'                       => "varchar(255) NOT NULL DEFAULT '' COMMENT 'Unite de travail'",
        'perf_name'                       => "varchar(255) NOT NULL DEFAULT '' COMMENT 'Indicateur suivi'",
        'perf_unit'                       => "varchar(64) NOT NULL DEFAULT '' COMMENT 'Unite'",
        'perf_target'                     => "decimal(14,3) DEFAULT NULL COMMENT 'Cible'",
        'perf_direction'                  => "varchar(8) NOT NULL DEFAULT 'above' COMMENT 'above, below'",
        'plugin_grcmanager_objectives_id' => "int %u NOT NULL DEFAULT 0 COMMENT 'Objectif mesure lie'",
        'zone_minutes'                    => "varchar(32) NOT NULL DEFAULT '4,3,3,3,2' COMMENT 'Minutes par zone'",
        'comment'                         => 'text',
        'users_id'                        => "int %u NOT NULL DEFAULT 0 COMMENT 'Saisi par'",
        'date_creation'                   => 'timestamp NULL DEFAULT NULL',
        'date_mod'                        => 'timestamp NULL DEFAULT NULL',
    ];

    private const DAY_COLUMNS = [
        'id'           => 'int %u NOT NULL AUTO_INCREMENT',
        self::BOARD_FK => 'int %u NOT NULL DEFAULT 0',
        'day'          => 'date DEFAULT NULL',
        'is_safe'      => "tinyint NOT NULL DEFAULT 0 COMMENT 'Jour sur valide'",
        'perf_value'   => "decimal(14,3) DEFAULT NULL COMMENT 'Valeur de l''indicateur'",
        'users_id'     => "int %u NOT NULL DEFAULT 0 COMMENT 'Saisi par'",
        'date_mod'     => 'timestamp NULL DEFAULT NULL',
    ];

    private const GOAL_COLUMNS = [
        'id'                              => 'int %u NOT NULL AUTO_INCREMENT',
        self::BOARD_FK                    => 'int %u NOT NULL DEFAULT 0',
        'week'                            => "varchar(8) NOT NULL DEFAULT '' COMMENT 'Semaine ISO, ex. 2026-W52'",
        'name'                            => "varchar(255) NOT NULL DEFAULT ''",
        'status'                          => "varchar(8) NOT NULL DEFAULT 'todo' COMMENT 'todo, doing, done'",
        'plugin_grcmanager_objectives_id' => "int %u NOT NULL DEFAULT 0 COMMENT 'Objectif lie'",
        'users_id'                        => "int %u NOT NULL DEFAULT 0 COMMENT 'Saisi par'",
        'date_mod'                        => 'timestamp NULL DEFAULT NULL',
    ];

    private const ACTION_COLUMNS = [
        'id'                 => 'int %u NOT NULL AUTO_INCREMENT',
        self::BOARD_FK       => 'int %u NOT NULL DEFAULT 0',
        'nonconformities_id' => "int %u NOT NULL DEFAULT 0 COMMENT 'Non-conformite suivie'",
        'users_id'           => "int %u NOT NULL DEFAULT 0 COMMENT 'Relie par'",
        'date_creation'      => 'timestamp NULL DEFAULT NULL',
    ];

    /** Vote anonyme : ni compte, ni date, ni heure. */
    private const MOOD_COLUMNS = [
        'id'           => 'int %u NOT NULL AUTO_INCREMENT',
        self::BOARD_FK => 'int %u NOT NULL DEFAULT 0',
        'week'         => "varchar(8) NOT NULL DEFAULT '' COMMENT 'Semaine ISO'",
        'score'        => "tinyint NOT NULL DEFAULT 3 COMMENT '1 (tres mal) a 5 (tres bien)'",
    ];

    private const MEETING_COLUMNS = [
        'id'               => 'int %u NOT NULL AUTO_INCREMENT',
        self::BOARD_FK     => 'int %u NOT NULL DEFAULT 0',
        'week'             => "varchar(8) NOT NULL DEFAULT '' COMMENT 'Semaine ISO'",
        'meeting_date'     => 'timestamp NULL DEFAULT NULL',
        'duration_minutes' => "smallint NOT NULL DEFAULT 0 COMMENT 'Duree'",
        'attendees'        => "smallint NOT NULL DEFAULT 0 COMMENT 'Nombre de presents'",
        'users_id'         => "int %u NOT NULL DEFAULT 0 COMMENT 'Animateur'",
        'comment'          => 'text',
    ];

    private const KEYS = [
        self::BOARDS  => [
            'entities_id', 'is_recursive', 'groups_id', 'locations_id', 'plugin_grcmanager_objectives_id', 'users_id',
            'date_mod',
        ],
        self::DAYS    => [self::BOARD_FK, 'day'],
        self::GOALS   => [self::BOARD_FK, 'week', 'plugin_grcmanager_objectives_id'],
        self::ACTIONS  => [self::BOARD_FK, 'nonconformities_id'],
        self::MOODS    => [self::BOARD_FK, 'week'],
        self::MEETINGS => [self::BOARD_FK, 'week', 'meeting_date', 'users_id'],
    ];

    /** @return array<string, array<string, string>> table => colonnes */
    private static function tables(): array
    {
        return [
            self::BOARDS  => self::BOARD_COLUMNS,
            self::DAYS    => self::DAY_COLUMNS,
            self::GOALS   => self::GOAL_COLUMNS,
            self::ACTIONS  => self::ACTION_COLUMNS,
            self::MOODS    => self::MOOD_COLUMNS,
            self::MEETINGS => self::MEETING_COLUMNS,
        ];
    }

    public static function install(string $keySign, string $charset, string $collation): void
    {
        foreach (self::tables() as $table => $columns) {
            SimpleTable::createTable($table, $columns, self::KEYS[$table], $keySign, $charset, $collation);
        }
    }

    /** Lot 2 : durée des zones ajoutée à un tableau créé par le lot 1. */
    public static function migrate(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::BOARDS) || $DB->fieldExists(self::BOARDS, 'zone_minutes')) {
            return;
        }
        $migration->addField(self::BOARDS, 'zone_minutes', "varchar(32) NOT NULL DEFAULT '4,3,3,3,2'", [
            'comment' => 'Minutes par zone',
            'after'   => 'plugin_grcmanager_objectives_id',
        ]);
        $migration->migrationOneTable(self::BOARDS);
    }

    public static function uninstall(Migration $migration): void
    {
        foreach (array_keys(self::tables()) as $table) {
            $migration->dropTable($table);
        }
    }

    public static function pluginClasses(): array
    {
        return [QrqcBoard::class];
    }
}
