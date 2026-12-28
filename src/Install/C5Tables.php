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
 * Issue #1872 : registre BSI C5:2026. Rôle (prestataire, avec ou sans critères complémentaires, ou
 * client) réglé par entité GLPI, et une fiche par élément du catalogue pour chaque entité réglée.
 * Tables créées si absentes à chaque installation ou mise à jour (rejouable), supprimées à la
 * désinstallation.
 */
final class C5Tables implements FeatureTables
{
    public const ENTITIES = 'glpi_plugin_grcmanager_c5entities';
    public const REQUIREMENTS = 'glpi_plugin_grcmanager_c5requirements';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        EntityRegisterSchema::install(
            self::ENTITIES,
            self::REQUIREMENTS,
            'provider, provider_plus, customer',
            'Élément du catalogue, ex. AM-01, AM-01-ADD, AM-09-CUST',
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
        return [\GlpiPlugin\Grcmanager\C5Requirement::class];
    }
}
