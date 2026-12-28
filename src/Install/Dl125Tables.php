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
 * Issue #1255 : registre NIS2 Portugal (DL n.º 125/2025). Catégorie (entité essentielle, importante
 * ou publique pertinente des groupes A ou B) réglée par entité GLPI, et une fiche par exigence du
 * catalogue pour chaque entité réglée. Tables créées si absentes à chaque installation ou mise à
 * jour (rejouable), supprimées à la désinstallation. Nouvelles tables, sans lien avec celles du
 * cœur du plugin : rien à ajouter dans Installer.php.
 */
final class Dl125Tables implements FeatureTables
{
    public const ENTITIES = 'glpi_plugin_grcmanager_dl125entities';
    public const REQUIREMENTS = 'glpi_plugin_grcmanager_dl125requirements';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        EntityRegisterSchema::install(
            self::ENTITIES,
            self::REQUIREMENTS,
            'essential, important, public_a, public_b',
            'Exigence du catalogue, ex. DL125-ART27-1A',
            32,
            $keySign,
            $charset,
            $collation
        );
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        EntityRegisterSchema::uninstall($migration, self::ENTITIES, self::REQUIREMENTS);
    }

    public static function pluginClasses(): array
    {
        return [\GlpiPlugin\Grcmanager\Dl125Requirement::class];
    }
}
