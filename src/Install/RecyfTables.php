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
 * Issue #599 : registre ReCyF (NIS2 France). Catégorie (importante ou essentielle) réglée par entité
 * GLPI et une fiche par mesure du Référentiel Cyber France pour chaque entité réglée. Tables créées
 * si absentes à chaque installation ou mise à jour (rejouable), supprimées à la désinstallation.
 */
final class RecyfTables
{
    public const ENTITIES = 'glpi_plugin_grcmanager_recyfentities';
    public const REQUIREMENTS = 'glpi_plugin_grcmanager_recyfrequirements';

    /** Classes propres à ces tables (historique, documents liés : nettoyés à la désinstallation). */
    public const CLASSES = [
        \GlpiPlugin\Grcmanager\RecyfRequirement::class,
    ];

    public static function install(string $keySign, string $charset, string $collation): void
    {
        EntityRegisterSchema::install(
            self::ENTITIES,
            self::REQUIREMENTS,
            'important, essential',
            'Mesure du ReCyF, ex. 10.B.3',
            16,
            $keySign,
            $charset,
            $collation
        );
    }

    public static function uninstall(Migration $migration): void
    {
        EntityRegisterSchema::uninstall($migration, self::ENTITIES, self::REQUIREMENTS);
    }
}
