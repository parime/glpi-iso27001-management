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
 * Issue #1266, étape 2 : un ticket par CVE et par produit du catalogue, et l'état connu au dernier
 * suivi (même rôle que la table des tickets par logiciel, avec la CVE dans la clé). Table propre à
 * la fonctionnalité, créée si absente à chaque installation ou mise à jour, supprimée à la
 * désinstallation ; la table des tickets par logiciel ne change pas.
 */
final class ParkCveTicketCveTables implements FeatureTables
{
    public const TICKETS = 'glpi_plugin_grcmanager_parkcveticketcves';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::TICKETS)) {
            $DB->doQuery("CREATE TABLE `" . self::TICKETS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_canonicalproducts_id` int {$keySign} NOT NULL,
                `cve_id` varchar(32) NOT NULL DEFAULT '' COMMENT 'Identifiant CVE-AAAA-NNNN',
                `tickets_id` int {$keySign} NOT NULL DEFAULT 0,
                `machines` int NOT NULL DEFAULT 0 COMMENT 'Machines vulnerables au dernier passage',
                `is_kev` tinyint NOT NULL DEFAULT 0,
                `resolved_notified` tinyint NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_canonicalproducts_id`, `cve_id`),
                KEY `tickets_id` (`tickets_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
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
