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
 * Issue #1446 : dérogations (#170) rattachées à un constat de licence d'un composant de SBOM, par
 * application (ou fournisseur, issue #1679), nom de composant et version du composant (vide :
 * toutes les versions). Les règles de licence elles-mêmes sont un réglage du plugin (table de
 * configuration de GLPI) : rien d'autre à créer.
 */
final class SbomLicenseTables implements FeatureTables
{
    public const WAIVERS = 'glpi_plugin_grcmanager_sbomlicensewaivers';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::WAIVERS)) {
            $DB->doQuery("CREATE TABLE `" . self::WAIVERS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `appliances_id` int {$keySign} NOT NULL DEFAULT 0,
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0,
                `component` varchar(255) NOT NULL DEFAULT '' COMMENT 'Nom du composant',
                `component_version` varchar(100) NOT NULL DEFAULT '' COMMENT 'Vide : toutes les versions',
                `plugin_grcmanager_waivers_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`appliances_id`, `suppliers_id`, `component`, `component_version`),
                KEY `suppliers_id` (`suppliers_id`),
                KEY `plugin_grcmanager_waivers_id` (`plugin_grcmanager_waivers_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    /**
     * Issue #1679 : dérogations rattachées aussi aux composants des nomenclatures d'un fournisseur
     * (suppliers_id). Rejouable : rien n'est fait si la colonne existe déjà.
     */
    public static function migrate(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::WAIVERS) || $DB->fieldExists(self::WAIVERS, 'suppliers_id')) {
            return;
        }
        $migration->addField(self::WAIVERS, 'suppliers_id', 'fkey', ['after' => 'appliances_id']);
        $migration->dropKey(self::WAIVERS, 'unicity');
        $migration->migrationOneTable(self::WAIVERS);
        $migration->addKey(
            self::WAIVERS,
            ['appliances_id', 'suppliers_id', 'component', 'component_version'],
            'unicity',
            'UNIQUE'
        );
        $migration->addKey(self::WAIVERS, 'suppliers_id');
        $migration->migrationOneTable(self::WAIVERS);
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::WAIVERS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [];
    }
}
