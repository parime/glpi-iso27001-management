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
 * Issue #1811 : licence et copyright d'un référentiel personnalisé importé d'une bibliothèque CISO
 * Assistant (champ « copyright » de la bibliothèque), affichés sur le référentiel. Colonne ajoutée à
 * la table des référentiels personnalisés, créée par l'installeur ; installation neuve et mise à jour
 * passent toutes deux par migrate(). La colonne disparaît avec sa table à la désinstallation.
 */
final class FrameworkLicenceTables implements FeatureTables
{
    public const FRAMEWORKS = 'glpi_plugin_grcmanager_customframeworks';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        // Rien à créer : la table vient de l'installeur, migrate() lui ajoute la colonne.
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        if ($DB->tableExists(self::FRAMEWORKS) && !$DB->fieldExists(self::FRAMEWORKS, 'copyright')) {
            $migration->addField(self::FRAMEWORKS, 'copyright', 'text', [
                'comment' => 'Licence et copyright de la bibliotheque importee (CISO Assistant)',
                'after'   => 'source',
            ]);
            $migration->migrationOneTable(self::FRAMEWORKS);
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
