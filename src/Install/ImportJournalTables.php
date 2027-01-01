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
 * - RUNS : un import confirmé (fichier, auteur, nombre d'éléments créés et modifiés, annulation éventuelle).
 * - ITEMS : éléments créés par cet import et encore présents, avec l'empreinte de leur contenu et de ce qui leur
 *   est rattaché juste après l'import. Le contenu lui-même n'est pas recopié.
 *
 * Tables créées si absentes (rejouable), supprimées à la désinstallation.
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
                `file_name` varchar(255) NOT NULL DEFAULT '',
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `created_count` int NOT NULL DEFAULT 0,
                `updated_count` int NOT NULL DEFAULT 0,
                `deleted_count` int NOT NULL DEFAULT 0 COMMENT 'Elements retires par l annulation',
                `date_undo` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `itemtype` (`itemtype`),
                KEY `users_id` (`users_id`),
                KEY `date_creation` (`date_creation`)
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
                PRIMARY KEY (`id`),
                KEY `" . self::FK . "` (`" . self::FK . "`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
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
