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

use GlpiPlugin\Grcmanager\RgsRequirement;
use Migration;

/**
 * Issue #1882 : registre RGS (AccreditedRegisterSchema), supprimé à la désinstallation.
 */
final class RgsTables implements FeatureTables
{
    public const SYSTEMS = 'glpi_plugin_grcmanager_rgssystems';
    public const REQUIREMENTS = 'glpi_plugin_grcmanager_rgsrequirements';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        AccreditedRegisterSchema::install(self::SYSTEMS, self::REQUIREMENTS, $keySign, $charset, $collation);
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::REQUIREMENTS);
        $migration->dropTable(self::SYSTEMS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [RgsRequirement::class];
    }
}
