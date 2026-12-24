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
 * Issue #1783 (lot 2) : type de la politique (catalogue de « Mes politiques »). Vide (NULL) tant
 * qu'il n'est pas choisi : la politique rejoint alors « Autres politiques », ou les procédures
 * d'exploitation selon sa catégorie. Colonne de glpi_plugin_grcmanager_policies, supprimée avec la
 * table à la désinstallation.
 */
final class PolicyLibraryCatalogTables implements FeatureTables
{
    private const POLICIES = 'glpi_plugin_grcmanager_policies';

    public static function install(string $keySign, string $charset, string $collation): void
    {
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::POLICIES) || $DB->fieldExists(self::POLICIES, 'policy_type')) {
            return;
        }
        $migration->addField(self::POLICIES, 'policy_type', 'varchar(64) DEFAULT NULL', [
            'comment' => 'Type de la politique, catalogue de Mes politiques (issue 1783)',
        ]);
        $migration->addKey(self::POLICIES, 'policy_type');
        $migration->migrationOneTable(self::POLICIES);
    }

    public static function uninstall(Migration $migration): void
    {
        // Colonne de glpi_plugin_grcmanager_policies, supprimée avec la table par Installer.php.
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
