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

use GlpiPlugin\Grcmanager\Services\Risk\MonteCarloSettings;
use Migration;

/**
 * Issue #1183 : dernier résultat de la simulation de Monte-Carlo de chaque périmètre (entités de la
 * session qui l'a lancée), pour ne jamais recalculer à l'ouverture de la page. Table créée si
 * absente à chaque installation ou mise à jour (rejouable) ; supprimée à la désinstallation avec les
 * réglages de la simulation.
 */
final class RiskSimulationTables implements FeatureTables
{
    public const SIMULATIONS = 'glpi_plugin_grcmanager_risksimulations';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if ($DB->tableExists(self::SIMULATIONS)) {
            return;
        }
        $DB->doQuery("CREATE TABLE `" . self::SIMULATIONS . "` (
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite active au lancement',
            `perimeter` varchar(64) NOT NULL DEFAULT '' COMMENT 'Empreinte des entites de la session',
            `iterations` int NOT NULL DEFAULT 0 COMMENT 'Annees simulees',
            `seed` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Graine des tirages',
            `risks_count` int NOT NULL DEFAULT 0 COMMENT 'Risques simules',
            `result` longtext COMMENT 'Resultat JSON',
            `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Personne qui a lance le calcul',
            `date_creation` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `entities_id` (`entities_id`),
            KEY `perimeter` (`perimeter`),
            KEY `users_id` (`users_id`),
            KEY `date_creation` (`date_creation`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::SIMULATIONS);
        MonteCarloSettings::uninstall();
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
