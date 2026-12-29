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

use GlpiPlugin\Grcmanager\DoraClassification;
use Migration;

/**
 * Issue #1894 : évaluations et décisions de classement DORA d'un incident de sécurité. Une ligne par
 * enregistrement, jamais modifiée : la plus récente est l'état courant, les autres sont l'historique.
 * Supprimées avec l'incident (cleanDBonPurge()).
 */
final class DoraClassificationTables implements FeatureTables
{
    public const CLASSIFICATIONS = 'glpi_plugin_grcmanager_doraclassifications';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if ($DB->tableExists(self::CLASSIFICATIONS)) {
            return;
        }
        $DB->doQuery("CREATE TABLE `" . self::CLASSIFICATIONS . "` (
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
            `kind` varchar(16) NOT NULL DEFAULT 'incident' COMMENT 'incident ou threat (cybermenace)',
            `answers` longtext COMMENT 'Reponses (JSON) ; un champ absent est inconnu',
            `thresholds` text COMMENT 'Seuils internes appliques (JSON)',
            `proposal` varchar(16) NOT NULL DEFAULT 'unknown' COMMENT 'Conclusion proposee selon le texte',
            `decision` varchar(16) NOT NULL DEFAULT '' COMMENT 'Decision de la personne, vide : evaluation seule',
            `justification` text,
            `users_id` int {$keySign} NOT NULL DEFAULT 0,
            `date_creation` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`),
            KEY `users_id` (`users_id`),
            KEY `date_creation` (`date_creation`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::CLASSIFICATIONS);
    }

    public static function pluginClasses(): array
    {
        return [DoraClassification::class];
    }
}
