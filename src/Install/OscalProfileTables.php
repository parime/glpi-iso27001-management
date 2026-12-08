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
 * Issue #1382 : import d'un profil OSCAL sur un référentiel personnalisé.
 *
 * Colonnes ajoutées aux tables des référentiels personnalisés (issue #537), créées par l'installeur :
 * - exigences : identifiant OSCAL de la mesure, de sa mesure parente et de ses paramètres, lus à
 *   l'import du catalogue (issue #1369) ; sélection par le dernier profil appliqué (retenue ou
 *   exclue) et valeurs des paramètres fixées par ce profil ;
 * - référentiels : titre et date du dernier profil appliqué.
 * Installation neuve et mise à jour passent toutes deux par migrate() : même schéma au bout.
 * Les colonnes disparaissent avec leurs tables à la désinstallation.
 */
final class OscalProfileTables implements FeatureTables
{
    public const REQUIREMENTS = 'glpi_plugin_grcmanager_customrequirements';

    public const FRAMEWORKS = 'glpi_plugin_grcmanager_customframeworks';

    private const VARCHAR = "varchar(255) NOT NULL DEFAULT ''";

    private const SHORT_VARCHAR = "varchar(16) NOT NULL DEFAULT ''";

    public static function install(string $keySign, string $charset, string $collation): void
    {
        // Rien à créer : les tables viennent de l'installeur, migrate() leur ajoute les colonnes.
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        if ($DB->tableExists(self::REQUIREMENTS) && !$DB->fieldExists(self::REQUIREMENTS, 'oscal_id')) {
            $migration->addField(self::REQUIREMENTS, 'oscal_id', self::VARCHAR, [
                'comment' => 'Identifiant OSCAL de la mesure (import du catalogue)',
                'after'   => 'annex_a',
            ]);
            $migration->addField(self::REQUIREMENTS, 'oscal_parent', self::VARCHAR, [
                'comment' => 'Identifiant OSCAL de la mesure parente',
                'after'   => 'oscal_id',
            ]);
            $migration->addField(self::REQUIREMENTS, 'oscal_params', 'text', [
                'comment' => 'Parametres OSCAL de la mesure (JSON identifiant => libelle)',
                'after'   => 'oscal_parent',
            ]);
            $migration->addField(self::REQUIREMENTS, 'profile_selection', self::SHORT_VARCHAR, [
                'comment' => 'Dernier profil OSCAL applique : vide, selected, excluded',
                'after'   => 'oscal_params',
            ]);
            $migration->addField(self::REQUIREMENTS, 'profile_values', 'text', [
                'comment' => 'Parametres fixes par le profil (JSON identifiant => libelle, valeur)',
                'after'   => 'profile_selection',
            ]);
            $migration->migrationOneTable(self::REQUIREMENTS);
        }
        if ($DB->tableExists(self::FRAMEWORKS) && !$DB->fieldExists(self::FRAMEWORKS, 'profile_title')) {
            $migration->addField(self::FRAMEWORKS, 'profile_title', self::VARCHAR, [
                'comment' => 'Titre du dernier profil OSCAL applique',
            ]);
            $migration->addField(self::FRAMEWORKS, 'date_profile', 'timestamp', [
                'null'  => true,
                'after' => 'profile_title',
            ]);
            $migration->migrationOneTable(self::FRAMEWORKS);
        }
    }

    public static function uninstall(Migration $migration): void
    {
        // Colonnes supprimées avec leurs tables par l'installeur.
    }

    /**
     * @return list<class-string>
     */
    public static function pluginClasses(): array
    {
        return [];
    }
}
