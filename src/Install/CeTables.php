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
 * Issue #1884 : registre Cyber Essentials. Périmètre évalué (toute l'organisation ou un sous-ensemble)
 * réglé par entité GLPI, et une fiche par exigence pour chaque entité réglée. Tables créées si absentes
 * à chaque installation ou mise à jour (rejouable), supprimées à la désinstallation.
 */
final class CeTables implements FeatureTables
{
    public const ENTITIES = 'glpi_plugin_grcmanager_ceentities';
    public const REQUIREMENTS = 'glpi_plugin_grcmanager_cerequirements';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        EntityRegisterSchema::install(
            self::ENTITIES,
            self::REQUIREMENTS,
            'whole, subset',
            'Exigence, repère du plugin, ex. FW-01, UM-04',
            16,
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
        return [\GlpiPlugin\Grcmanager\CeRequirement::class];
    }
}
