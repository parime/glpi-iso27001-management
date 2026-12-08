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
 * Issue #882 : texte rendu figé des politiques à blocs conditionnels.
 *
 * - `approved_text` (politique) : texte rendu au moment où la politique est passée « Approuvée »,
 *   remis aux lecteurs tant qu'elle le reste ; vidé quand elle repasse en brouillon. NULL pour une
 *   politique approuvée avant cette version (son texte n'a pas de bloc conditionnel).
 * - `rendered_text` (version soumise à l'approbation) : texte rendu figé dans le PDF de la demande,
 *   repris comme texte approuvé à la décision.
 *
 * Les colonnes disparaissent avec leurs tables à la désinstallation (Installer.php).
 */
final class PolicyConditionalTextTables implements FeatureTables
{
    public const POLICIES = 'glpi_plugin_grcmanager_policies';
    public const VERSIONS = 'glpi_plugin_grcmanager_policyversions';

    public static function install(string $keySign, string $charset, string $collation): void
    {
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        foreach (
            [
                self::POLICIES => ['approved_text', 'Texte rendu fige a l approbation (blocs conditionnels)'],
                self::VERSIONS => ['rendered_text', 'Texte rendu fige dans la version soumise'],
            ] as $table => [$field, $comment]
        ) {
            if (!$DB->tableExists($table) || $DB->fieldExists($table, $field)) {
                continue;
            }
            $migration->addField($table, $field, 'longtext', ['null' => true, 'comment' => $comment]);
            $migration->migrationOneTable($table);
        }
    }

    public static function uninstall(Migration $migration): void
    {
        // Colonnes des tables des politiques et des versions, supprimées avec elles par Installer.php.
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
