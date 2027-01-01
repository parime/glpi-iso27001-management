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

use GlpiPlugin\Grcmanager\AvailableStandards;
use GlpiPlugin\Grcmanager\StandardManagers;
use Migration;

/**
 * Issue #2058 : responsable d'une norme propre à une entité (groupe GLPI et adresse générique). Le
 * responsable par défaut de chaque norme est un réglage du plugin (StandardManagers) ; la table ne garde
 * que les exceptions, aucune à la création. Créée si absente (rejouable), supprimée à la désinstallation ;
 * la sauvegarde prend toutes les tables du plugin.
 */
final class StandardManagersTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_standardmanagers';

    /** Colonnes et index de la table, sans le moteur ni le jeu de caractères. */
    private static function columns(string $keySign): string
    {
        return implode(",\n", [
            "`id` int {$keySign} NOT NULL AUTO_INCREMENT",
            "`entities_id` int {$keySign} NOT NULL DEFAULT 0",
            "`standard` varchar(20) NOT NULL DEFAULT '' COMMENT 'Cle de la norme (StandardRules)'",
            "`groups_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT '0 : groupe herite'",
            "`email` varchar(255) NOT NULL DEFAULT '' COMMENT 'Adresse generique, vide : heritee'",
            'PRIMARY KEY (`id`)',
            'UNIQUE KEY `unicity` (`entities_id`, `standard`)',
            'KEY `groups_id` (`groups_id`)',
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

    /**
     * Réglages par défaut créés vides s'ils manquent : sans choix, le responsable commun reste utilisé, et
     * un fichier de réglages d'une autre instance peut les remplir (SettingsFile n'accepte que les clés
     * connues). Un choix déjà fait n'est jamais modifié.
     */
    public static function migrate(Migration $migration): void
    {
        StandardManagers::createMissingSettings();
        // Issue #2057 : ligne « Autres normes disponibles », affichée par défaut.
        AvailableStandards::createMissingSetting();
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
