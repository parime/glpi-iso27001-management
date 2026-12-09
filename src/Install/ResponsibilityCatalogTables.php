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

use GlpiPlugin\Grcmanager\ResponsibilityActivity;
use Migration;

/**
 * Issue #1413 : activités par défaut de la matrice des responsabilités ajoutées depuis #612. La
 * table elle-même est créée par l'installeur (#612) ; la mise à jour propose seulement les
 * activités du catalogue jamais proposées, sans doublon ni modification des activités présentes.
 * Les clés proposées sont gardées dans la configuration du plugin (supprimée avec lui).
 */
final class ResponsibilityCatalogTables implements FeatureTables
{
    public static function install(string $keySign, string $charset, string $collation): void
    {
    }

    public static function migrate(Migration $migration): void
    {
        ResponsibilityActivity::offerNewDefaults();
    }

    public static function uninstall(Migration $migration): void
    {
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
