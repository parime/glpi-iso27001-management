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
 * Issue #1832 (lot 1) : tableaux QRQC d'équipe.
 *
 * - tableaux : un par équipe (groupe GLPI ou lieu), entité, date de départ des jours sans accident ;
 * - liens du tableau vers les fiches existantes qu'il montre (accidents et incidents du registre,
 *   non-conformités suivies comme actions de l'équipe) : aucune donnée recopiée ;
 * - jours validés « jour sûr » au tableau, seule donnée de sécurité propre au tableau.
 */
final class QrqcBoardTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_qrqcboards';
    public const ITEMS = 'glpi_plugin_grcmanager_qrqcboards_items';
    public const SAFE_DAYS = 'glpi_plugin_grcmanager_qrqcsafedays';

    public const FK = 'plugin_grcmanager_qrqcboards_id';

    /** @var array<string, string> */
    private const COLUMNS = [
        'id'            => 'int %u NOT NULL AUTO_INCREMENT',
        'entities_id'   => 'int %u NOT NULL DEFAULT 0',
        'is_recursive'  => 'tinyint NOT NULL DEFAULT 0',
        'name'          => "varchar(255) NOT NULL DEFAULT '' COMMENT 'Equipe'",
        'groups_id'     => "int %u NOT NULL DEFAULT 0 COMMENT 'Groupe GLPI de l equipe'",
        'locations_id'  => "int %u NOT NULL DEFAULT 0 COMMENT 'Lieu de l equipe'",
        'start_date'    => "date DEFAULT NULL COMMENT 'Depart des jours sans accident'",
        'comment'       => 'text',
        'users_id'      => "int %u NOT NULL DEFAULT 0 COMMENT 'Cree par'",
        'date_creation' => 'timestamp NULL DEFAULT NULL',
        'date_mod'      => 'timestamp NULL DEFAULT NULL',
    ];

    private const KEYS = ['entities_id', 'is_recursive', 'groups_id', 'locations_id', 'date_creation', 'date_mod'];

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        SimpleTable::createTable(self::TABLE, self::COLUMNS, self::KEYS, $keySign, $charset, $collation);
        $fk = self::FK;
        if (!$DB->tableExists(self::ITEMS)) {
            $DB->doQuery("CREATE TABLE `" . self::ITEMS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `{$fk}` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`{$fk}`, `itemtype`, `items_id`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::SAFE_DAYS)) {
            $DB->doQuery("CREATE TABLE `" . self::SAFE_DAYS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `{$fk}` int {$keySign} NOT NULL DEFAULT 0,
                `day` date NOT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Valide par',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`{$fk}`, `day`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        foreach ([self::SAFE_DAYS, self::ITEMS, self::TABLE] as $table) {
            $migration->dropTable($table);
        }
    }

    public static function pluginClasses(): array
    {
        return [QrqcBoard::class];
    }
}
