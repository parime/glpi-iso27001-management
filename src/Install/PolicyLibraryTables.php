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
 * Issue #1783 (lot 1) : code court d'une politique (POL-SI-001), cherché dans « Mes politiques ».
 * Vide (NULL) tant qu'il n'est pas saisi ; unique par entité, sans tenir compte de la casse (la
 * collation de la table), contrôlé par la politique et garanti par un index unique.
 *
 * Après PolicyKnowbaseScopeTables (ordre alphabétique) : la colonne `entities_id` de l'index existe.
 */
final class PolicyLibraryTables implements FeatureTables
{
    private const POLICIES = 'glpi_plugin_grcmanager_policies';

    public static function install(string $keySign, string $charset, string $collation): void
    {
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::POLICIES)) {
            return;
        }
        // Les colonnes mises en file par les classes précédentes (entities_id) sont créées d'abord.
        $migration->migrationOneTable(self::POLICIES);
        if (!$DB->fieldExists(self::POLICIES, 'code')) {
            $migration->addField(self::POLICIES, 'code', 'varchar(32) DEFAULT NULL', [
                'after'   => 'title',
                'comment' => 'Code court de la politique, unique par entite (issue 1783)',
            ]);
            $migration->migrationOneTable(self::POLICIES);
        }
        if ($DB->fieldExists(self::POLICIES, 'entities_id')) {
            $migration->addKey(self::POLICIES, ['entities_id', 'code'], 'unicity_code', 'UNIQUE');
            $migration->migrationOneTable(self::POLICIES);
        }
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
