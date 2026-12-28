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
 * Issue #1871 : registre IEC 62443. Périmètre (programme de l'exploitant, niveau de sécurité visé)
 * réglé par entité GLPI, et une fiche par exigence pour chaque entité réglée. Tables créées si
 * absentes (rejouable), supprimées à la désinstallation.
 */
final class Iec62443Tables implements FeatureTables
{
    public const ENTITIES = 'glpi_plugin_grcmanager_iec62443entities';
    public const REQUIREMENTS = 'glpi_plugin_grcmanager_iec62443requirements';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        EntityRegisterSchema::install(
            self::ENTITIES,
            self::REQUIREMENTS,
            'sp, sl1 à sl4, sp+sl1 à sp+sl4',
            'Numéro officiel, ex. NET 1.1, SR 1.1 RE 2',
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
        return [\GlpiPlugin\Grcmanager\Iec62443Requirement::class];
    }
}
