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

use CronTask;
use GlpiPlugin\Grcmanager\SupplierSecNumCloud;
use Migration;

/**
 * Issue #1813 : qualification SecNumCloud des fournisseurs GLPI (case « prestataire qualifié », date
 * de fin de qualification, service qualifié), une ligne par fournisseur. Créée si absente
 * (rejouable), supprimée à la désinstallation. La tâche automatique quotidienne ouvre un ticket avant
 * la fin d'une qualification ; elle ne fait rien tant que le référentiel SecNumCloud est désactivé.
 */
final class SupplierSecNumCloudTables implements FeatureTables
{
    public const QUALIFICATIONS = 'glpi_plugin_grcmanager_suppliersecnumclouds';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::QUALIFICATIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::QUALIFICATIONS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite du fournisseur',
                `is_qualified` tinyint NOT NULL DEFAULT 0,
                `qualification_end` date NULL DEFAULT NULL,
                `service` varchar(255) NOT NULL DEFAULT '' COMMENT 'Service qualifie (nom et type)',
                `alert_tickets_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Ticket ouvert avant la fin',
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `suppliers_id` (`suppliers_id`),
                KEY `entities_id` (`entities_id`),
                KEY `qualification_end` (`qualification_end`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            SupplierSecNumCloud::class,
            SupplierSecNumCloud::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Alerte avant la fin de la qualification SecNumCloud des fournisseurs',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::QUALIFICATIONS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [SupplierSecNumCloud::class];
    }
}
