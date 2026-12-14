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

use GlpiPlugin\Grcmanager\GapStockReport;
use GlpiPlugin\Grcmanager\IsmsRequirement;
use Migration;

/**
 * Issue #1554 : rapports PDF archivés lus avec les droits de leur contenu.
 *
 * - Dossiers préparatoires de revue de direction : table des parties présentes dans chaque PDF
 *   archivé (JSON), dont le droit est exigé à la lecture. Un dossier archivé avant n'y a pas de
 *   ligne : toutes les parties sont alors exigées.
 * - Rapports du stock d'écarts : leur source dans le registre des documents restreints devient
 *   GapStockReport (lecture avec le droit de la rubrique) au lieu de l'exigence du SMSI. Seul ce
 *   rapport enregistrait une exigence du SMSI comme source : toutes ces lignes sont reprises.
 */
final class ArchivedReportRightsTables implements FeatureTables
{
    public const PARTS = 'glpi_plugin_grcmanager_managementreviewdossierparts';
    public const RESTRICTED = 'glpi_plugin_grcmanager_restricteddocuments';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::PARTS)) {
            $DB->doQuery("CREATE TABLE `" . self::PARTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `documents_id` int {$keySign} NOT NULL DEFAULT 0,
                `parts` text COMMENT 'Parties du PDF dont le droit est exige a la lecture (JSON)',
                PRIMARY KEY (`id`),
                UNIQUE KEY `documents_id` (`documents_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        if ($DB->tableExists(self::RESTRICTED)) {
            $DB->update(
                self::RESTRICTED,
                ['itemtype' => GapStockReport::class],
                ['itemtype' => IsmsRequirement::class]
            );
        }
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::PARTS);
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
