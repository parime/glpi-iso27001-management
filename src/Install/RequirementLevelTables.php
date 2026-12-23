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
 * Issue #1509 : niveaux auxquels s'applique une exigence d'un référentiel personnalisé (colonne
 * « levels » ajoutée à la table des exigences, créée par l'installeur). Installation neuve et mise à
 * jour passent toutes deux par migrate(). La colonne disparaît avec sa table à la désinstallation.
 */
final class RequirementLevelTables implements FeatureTables
{
    public const REQUIREMENTS = 'glpi_plugin_grcmanager_customrequirements';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        // Rien à créer : la table vient de l'installeur, migrate() lui ajoute la colonne.
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        if ($DB->tableExists(self::REQUIREMENTS) && !$DB->fieldExists(self::REQUIREMENTS, 'levels')) {
            $migration->addField(self::REQUIREMENTS, 'levels', "varchar(32) NOT NULL DEFAULT ''", [
                'comment' => 'Niveaux auxquels s applique l exigence (vide : tous), separes par une espace',
                'after'   => 'annex_a',
            ]);
            $migration->migrationOneTable(self::REQUIREMENTS);
        }
    }

    public static function uninstall(Migration $migration): void
    {
        // Colonne supprimée avec sa table par l'installeur.
    }

    /**
     * @return list<class-string>
     */
    public static function pluginClasses(): array
    {
        return [];
    }
}
