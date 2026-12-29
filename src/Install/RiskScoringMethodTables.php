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

use GlpiPlugin\Grcmanager\Services\Risk\ScoringMethodSettings;
use Migration;

/**
 * Issue #1904 : évaluations d'un risque par une méthode de cotation (CVSS, OWASP, DREAD). Chaque
 * calcul ajoute une ligne, jamais effacée tant que le risque existe : saisie, résultat, niveaux
 * proposés, niveaux retenus et motif. Rien n'est ajouté à la table des risques. Table créée si absente
 * à chaque installation ou mise à jour ; supprimée à la désinstallation avec les réglages.
 */
final class RiskScoringMethodTables implements FeatureTables
{
    public const ASSESSMENTS = 'glpi_plugin_grcmanager_riskscoringassessments';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if ($DB->tableExists(self::ASSESSMENTS)) {
            return;
        }
        $DB->doQuery("CREATE TABLE `" . self::ASSESSMENTS . "` (
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `plugin_grcmanager_risks_id` int {$keySign} NOT NULL DEFAULT 0,
            `method` varchar(20) NOT NULL DEFAULT '' COMMENT 'cvss, owasp ou dread',
            `inputs` text COMMENT 'Saisie JSON : vecteur ou note de chaque facteur',
            `result` text COMMENT 'Resultat JSON au moment du calcul',
            `justification` text,
            `source` varchar(20) NOT NULL DEFAULT '' COMMENT 'CVE dont le vecteur est repris',
            `status` varchar(20) NOT NULL DEFAULT 'proposed' COMMENT 'proposed, applied ou requested',
            `proposed_probability` varchar(20) NOT NULL DEFAULT '',
            `proposed_impact` varchar(20) NOT NULL DEFAULT '',
            `retained_probability` varchar(20) NOT NULL DEFAULT '',
            `retained_impact` varchar(20) NOT NULL DEFAULT '',
            `reason` text COMMENT 'Motif quand la proposition est modifiee',
            `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur du calcul',
            `users_id_decision` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de la decision',
            `date_decision` timestamp NULL DEFAULT NULL,
            `date_creation` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `plugin_grcmanager_risks_id` (`plugin_grcmanager_risks_id`),
            KEY `users_id` (`users_id`),
            KEY `users_id_decision` (`users_id_decision`),
            KEY `date_creation` (`date_creation`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::ASSESSMENTS);
        ScoringMethodSettings::uninstall();
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
