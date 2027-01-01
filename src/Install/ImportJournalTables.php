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

use GlpiPlugin\Grcmanager\ImportJournal;
use Migration;

/**
 * Journal des imports qui peuvent être annulés (voir \GlpiPlugin\Grcmanager\ImportJournal).
 *
 * - RUNS : un import confirmé (fichier, auteur, élément auquel il appartient, nombre d'éléments créés et modifiés,
 *   annulation éventuelle).
 * - ITEMS : éléments que cet import a créés ou modifiés et que son annulation n'a pas encore traités. Élément créé :
 *   empreinte de son contenu et de ce qui lui est rattaché juste après l'import. Élément modifié : ancienne et nouvelle
 *   valeur des seuls champs changés (old_values, JSON).
 *
 * Tables créées si absentes, colonnes ajoutées si elles manquent (rejouable), tables supprimées à la désinstallation.
 */
final class ImportJournalTables implements FeatureTables
{
    public const RUNS = 'glpi_plugin_grcmanager_importjournals';

    public const ITEMS = 'glpi_plugin_grcmanager_importjournalitems';

    public const FK = 'plugin_grcmanager_importjournals_id';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::RUNS)) {
            $DB->doQuery("CREATE TABLE `" . self::RUNS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite active pendant l import',
                `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'Type des elements importes',
                `owner_itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'Fiche a laquelle appartient l import',
                `owner_items_id` int {$keySign} NOT NULL DEFAULT 0,
                `file_name` varchar(255) NOT NULL DEFAULT '',
                `note` varchar(32) NOT NULL DEFAULT '' COMMENT 'Ce que l annulation ne peut pas remettre',
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `created_count` int NOT NULL DEFAULT 0,
                `updated_count` int NOT NULL DEFAULT 0,
                `deleted_count` int NOT NULL DEFAULT 0 COMMENT 'Elements retires par l annulation',
                `restored_count` int NOT NULL DEFAULT 0 COMMENT 'Elements remis a leurs anciennes valeurs',
                `date_undo` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `itemtype` (`itemtype`),
                KEY `users_id` (`users_id`),
                KEY `date_creation` (`date_creation`),
                KEY `owner` (`owner_itemtype`, `owner_items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::ITEMS)) {
            $DB->doQuery("CREATE TABLE `" . self::ITEMS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `" . self::FK . "` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `item_hash` char(64) NOT NULL DEFAULT '' COMMENT 'Empreinte de l element',
                `links_hash` char(64) NOT NULL DEFAULT '' COMMENT 'Empreinte de ce qui lui est rattache',
                `old_values` mediumtext COMMENT 'Element modifie : champs changes, JSON ; vide : element cree',
                PRIMARY KEY (`id`),
                KEY `" . self::FK . "` (`" . self::FK . "`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    /** Annulation étendue aux autres imports et aux éléments modifiés : colonnes ajoutées si elles manquent. */
    public static function migrate(Migration $migration): void
    {
        global $DB;

        $columns = [
            self::RUNS  => [
                'owner_itemtype' => ["varchar(100) NOT NULL DEFAULT ''", [
                    'after' => 'itemtype', 'comment' => 'Fiche a laquelle appartient l import',
                ]],
                'owner_items_id' => ['fkey', ['after' => 'owner_itemtype']],
                'note'           => ["varchar(32) NOT NULL DEFAULT ''", [
                    'after' => 'file_name', 'comment' => 'Ce que l annulation ne peut pas remettre',
                ]],
                'restored_count' => ['int NOT NULL DEFAULT 0', [
                    'after' => 'deleted_count', 'comment' => 'Elements remis a leurs anciennes valeurs',
                ]],
            ],
            self::ITEMS => [
                'old_values' => ['mediumtext', [
                    'after'   => 'links_hash',
                    'comment' => 'Element modifie : champs changes, JSON ; vide : element cree',
                ]],
            ],
        ];
        foreach ($columns as $table => $fields) {
            if (!$DB->tableExists($table)) {
                continue;
            }
            foreach ($fields as $name => [$type, $options]) {
                if (!$DB->fieldExists($table, $name, false)) {
                    $migration->addField($table, $name, $type, $options);
                }
            }
            $migration->migrationOneTable($table);
        }
        if ($DB->tableExists(self::RUNS)) {
            $migration->addKey(self::RUNS, ['owner_itemtype', 'owner_items_id'], 'owner');
            $migration->migrationOneTable(self::RUNS);
        }
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::ITEMS);
        $migration->dropTable(self::RUNS);
    }

    public static function pluginClasses(): array
    {
        return [ImportJournal::class];
    }
}
