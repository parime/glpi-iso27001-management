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

use GlpiPlugin\Grcmanager\ResponsibilityVersion;
use Migration;

/**
 * Issue #1415 : versions de la matrice des responsabilités soumises à l'approbation de la direction
 * (une ligne par révision : auteur, motif, copie figée et changements depuis la version approuvée,
 * échéance de la prochaine revue) et réponses des approbateurs. Rien n'est supprimé hors
 * désinstallation : c'est l'historique des révisions.
 */
final class ResponsibilityVersionTables implements FeatureTables
{
    public const VERSIONS = 'glpi_plugin_grcmanager_responsibilityversions';
    public const APPROVERS = 'glpi_plugin_grcmanager_responsibilityversions_users';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        ApprovedVersionSchema::create(
            self::VERSIONS,
            $keySign,
            $charset,
            $collation,
            'Empreinte des activites et affectations',
            'Copie JSON figee de la matrice'
        );
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::APPROVERS);
        $migration->dropTable(self::VERSIONS);
    }

    public static function pluginClasses(): array
    {
        return [ResponsibilityVersion::class];
    }
}
