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

use GlpiPlugin\Grcmanager\Services\Risk\ResidualSuggestionSettings;
use Migration;

/**
 * Issue #1444 : cotation résiduelle proposée. Aucune table : la proposition est calculée à
 * l'affichage ; seuls ses réglages (Config, contexte plugin:grcmanager) sont supprimés à la
 * désinstallation.
 */
final class RiskResidualSuggestionTables implements FeatureTables
{
    public static function install(string $keySign, string $charset, string $collation): void
    {
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        ResidualSuggestionSettings::uninstall();
    }

    public static function pluginClasses(): array
    {
        return [\GlpiPlugin\Grcmanager\RiskResidualSuggestion::class];
    }
}
