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
 * Issue #1529 : rattachement des objets communs (audits, non-conformités, objectifs, revues de
 * direction, politiques) à une ou plusieurs normes (GlpiPlugin\Grcmanager\ItemStandard). Aucune ligne
 * à la création : un objet sans rattachement reste visible de tout profil qui a accès à une norme.
 * Table créée si absente (rejouable), supprimée à la désinstallation.
 */
final class ItemStandardsTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_items_standards';

    /** Colonnes et index de la table, sans le moteur ni le jeu de caractères. */
    private static function columns(string $keySign): string
    {
        return implode(",\n", [
            "`id` int {$keySign} NOT NULL AUTO_INCREMENT",
            "`itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'Objet commun du plugin'",
            "`items_id` int {$keySign} NOT NULL DEFAULT 0",
            "`standard` varchar(20) NOT NULL DEFAULT '' COMMENT 'Cle de la norme (StandardRules)'",
            'PRIMARY KEY (`id`)',
            'UNIQUE KEY `unicity` (`itemtype`, `items_id`, `standard`)',
            'KEY `standard` (`standard`)',
        ]);
    }

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if ($DB->tableExists(self::TABLE)) {
            return;
        }
        $DB->doQuery(sprintf(
            'CREATE TABLE `%s` (%s) ENGINE=InnoDB DEFAULT CHARSET=%s COLLATE=%s',
            self::TABLE,
            self::columns($keySign),
            $charset,
            $collation
        ));
    }

    /** Rien à reprendre : un objet sans rattachement reste visible de tout profil qui a une norme. */
    public static function migrate(Migration $migration): void
    {
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [];
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::TABLE);
    }
}
