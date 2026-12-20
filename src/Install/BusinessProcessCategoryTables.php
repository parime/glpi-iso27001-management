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
 * Issue #1644 : catégories de processus métier (liste déroulante GLPI) et colonne de la catégorie
 * sur les processus. Rejouable : table créée si absente, colonne ajoutée si elle manque (vide, 0,
 * pour les processus existants). La table des processus naît plus loin dans Installer::install()
 * qu'à l'appel du registre : Installer rappelle migrate() juste après l'avoir créée.
 */
final class BusinessProcessCategoryTables implements FeatureTables
{
    public const CATEGORIES = 'glpi_plugin_grcmanager_businessprocesscategories';
    public const PROCESSES = 'glpi_plugin_grcmanager_businessprocesses';
    public const FIELD = 'plugin_grcmanager_businessprocesscategories_id';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::CATEGORIES)) {
            $DB->doQuery("CREATE TABLE `" . self::CATEGORIES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `name` varchar(255) NOT NULL DEFAULT '',
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `name` (`name`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        if ($DB->tableExists(self::PROCESSES) && !$DB->fieldExists(self::PROCESSES, self::FIELD)) {
            $migration->addField(self::PROCESSES, self::FIELD, 'fkey', ['after' => 'businesscriticities_id']);
            $migration->addKey(self::PROCESSES, self::FIELD);
            $migration->migrationOneTable(self::PROCESSES);
        }
    }

    public static function uninstall(Migration $migration): void
    {
        // La table des processus, et donc sa colonne, est supprimée par Installer::uninstall().
        $migration->dropTable(self::CATEGORIES);
    }

    public static function pluginClasses(): array
    {
        return [\GlpiPlugin\Grcmanager\BusinessProcessCategory::class];
    }
}
