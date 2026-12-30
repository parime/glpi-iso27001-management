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
 * Issue #1963 : un ticket par CVE et par entité GLPI, tous logiciels confondus, et l'état connu au
 * dernier suivi. La clé unique garantit une seule ligne par couple : elle sert aussi de verrou, deux
 * exécutions simultanées ne créent qu'un ticket. Table propre à la fonctionnalité, créée si absente à
 * chaque installation ou mise à jour, supprimée à la désinstallation ; les tables des tickets par
 * logiciel et par CVE et logiciel ne changent pas.
 */
final class ParkCveEntityTicketTables implements FeatureTables
{
    public const TICKETS = 'glpi_plugin_grcmanager_parkcveentitytickets';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::TICKETS)) {
            $DB->doQuery("CREATE TABLE `" . self::TICKETS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `cve_id` varchar(32) NOT NULL DEFAULT '' COMMENT 'Identifiant CVE-AAAA-NNNN',
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `tickets_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT '0 : ligne reservee, sans ticket',
                `machines` int NOT NULL DEFAULT 0 COMMENT 'Actifs vulnerables au dernier passage',
                `is_kev` tinyint NOT NULL DEFAULT 0,
                `resolved_notified` tinyint NOT NULL DEFAULT 0,
                `origin` varchar(10) NOT NULL DEFAULT 'auto' COMMENT 'auto (tache planifiee) ou manual',
                `seen_by_sync` tinyint NOT NULL DEFAULT 1 COMMENT 'CVE vue par la tache planifiee',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`cve_id`, `entities_id`),
                KEY `entities_id` (`entities_id`),
                KEY `tickets_id` (`tickets_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
        // Première version de la table : rien à migrer.
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::TICKETS);
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
