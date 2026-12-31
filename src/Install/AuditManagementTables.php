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
 * Issue #2013 : direction qui reçoit les rapports d'audit (groupes et personnes, voir AuditManagement).
 * Vide à l'installation. La notification est créée avec les autres (NotificationTemplateDefaults).
 */
final class AuditManagementTables implements FeatureTables
{
    public const RECIPIENTS = 'glpi_plugin_grcmanager_auditreportrecipients';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::RECIPIENTS)) {
            $DB->doQuery("CREATE TABLE `" . self::RECIPIENTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'Group ou User',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
        // Rien : la table naît complète (install(), rejouée à chaque mise à jour).
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::RECIPIENTS);
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
