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
 * Issue #1621 : exclusions de CVE du parc (faux positifs), par produit du catalogue, CVE et entité, avec
 * motif, justification, auteur, date, réexamen facultatif et annulation tracée (rien n'est effacé).
 */
final class ParkCveExclusionTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_parkcveexclusions';

    public static function migrate(Migration $migration): void
    {
        // Table nouvelle : créée par install(), rejoué à chaque mise à jour ; rien à transformer.
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::TABLE);
    }

    public static function pluginClasses(): array
    {
        return [];
    }

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_canonicalproducts_id` int {$keySign} NOT NULL DEFAULT 0,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite : l exclusion ne vaut que pour elle',
                `is_recursive` tinyint NOT NULL DEFAULT 0 COMMENT 'Et ses sous-entites',
                `cve_id` varchar(20) NOT NULL DEFAULT '',
                `reason` varchar(32) NOT NULL DEFAULT '' COMMENT 'Motif (ParkCveExclusionRules)',
                `comment` text COMMENT 'Justification ecrite, obligatoire',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur',
                `date_creation` timestamp NULL DEFAULT NULL,
                `review_date` date DEFAULT NULL COMMENT 'Reexamen : l exclusion cesse d agir a cette date',
                `users_id_cancel` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de l annulation',
                `date_cancel` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `pair` (`plugin_grcmanager_canonicalproducts_id`, `cve_id`, `entities_id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `cve_id` (`cve_id`),
                KEY `date_cancel` (`date_cancel`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }
}
