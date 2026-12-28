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

use GlpiPlugin\Grcmanager\PciTra;
use Migration;

/**
 * Issue #1903 : analyses de risque ciblées de PCI DSS (exigences 12.3.1 et 12.3.2), une ligne par analyse.
 * Table créée si absente (rejouable), supprimée à la désinstallation.
 */
final class PciTraTables implements FeatureTables
{
    public const ANALYSES = 'glpi_plugin_grcmanager_pcitras';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if ($DB->tableExists(self::ANALYSES)) {
            return;
        }
        $DB->doQuery("CREATE TABLE `" . self::ANALYSES . "` (
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `entities_id` int {$keySign} NOT NULL DEFAULT 0,
            `is_recursive` tinyint NOT NULL DEFAULT 0,
            `name` varchar(255) NOT NULL DEFAULT '',
            `tra_type` varchar(16) NOT NULL DEFAULT 'frequency'
                COMMENT 'frequency (12.3.1), customized (12.3.2), not_needed',
            `requirement` varchar(16) NOT NULL DEFAULT '' COMMENT 'Numero de l exigence PCI DSS',
            `assets` text COMMENT 'Actifs ou processus proteges',
            `threats` text,
            `likelihood_factors` text,
            `impact_factors` text,
            `decision` varchar(255) NOT NULL DEFAULT '' COMMENT 'Frequence ou methode retenue',
            `justification` text,
            `customized_control` text COMMENT 'Approche personnalisee : mesure mise en place et ses tests',
            `users_id_owner` int {$keySign} NOT NULL DEFAULT 0,
            `plugin_grcmanager_risks_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Risque du registre',
            `analysis_date` date DEFAULT NULL COMMENT 'Analyse ou derniere revue',
            `next_review_date` date DEFAULT NULL,
            `users_id_approver` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Approbateur designe',
            `users_id_approval` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de l approbation',
            `date_approval` timestamp NULL DEFAULT NULL,
            `approval_hash` varchar(64) NOT NULL DEFAULT '' COMMENT 'Empreinte du contenu approuve',
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `entities_id` (`entities_id`),
            KEY `is_recursive` (`is_recursive`),
            KEY `name` (`name`),
            KEY `requirement` (`requirement`),
            KEY `users_id_owner` (`users_id_owner`),
            KEY `plugin_grcmanager_risks_id` (`plugin_grcmanager_risks_id`),
            KEY `next_review_date` (`next_review_date`),
            KEY `users_id_approver` (`users_id_approver`),
            KEY `users_id_approval` (`users_id_approval`),
            KEY `date_creation` (`date_creation`),
            KEY `date_mod` (`date_mod`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::ANALYSES);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [PciTra::class];
    }
}
