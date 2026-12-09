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
 * suivi (même rôle que la table des tickets par logiciel, avec la CVE dans la clé). Étape 3 : origine
 * du ticket (tâche planifiée ou « Vérifier une CVE ») et CVE vue par la tâche planifiée. Table propre à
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
                `origin` varchar(10) NOT NULL DEFAULT 'auto' COMMENT 'auto (tache planifiee) ou manual',
                `seen_by_sync` tinyint NOT NULL DEFAULT 1 COMMENT 'CVE vue par la tache planifiee',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_canonicalproducts_id`, `cve_id`),
                KEY `tickets_id` (`tickets_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    /**
     * Étape 3 : origine du ticket (« auto » ou « manual ») et CVE vue par la tâche planifiée, pour
     * une table créée par l'étape 2. Les lignes existantes viennent de la tâche planifiée : « auto »,
     * déjà vues.
     */
    public static function migrate(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::TICKETS)) {
            return;
        }
        $changed = false;
        if (!$DB->fieldExists(self::TICKETS, 'origin')) {
            $migration->addField(self::TICKETS, 'origin', 'varchar(10) NOT NULL DEFAULT \'auto\'', [
                'after'   => 'resolved_notified',
                'comment' => 'auto (tache planifiee) ou manual',
            ]);
            $changed = true;
        }
        if (!$DB->fieldExists(self::TICKETS, 'seen_by_sync')) {
            $migration->addField(self::TICKETS, 'seen_by_sync', 'tinyint NOT NULL DEFAULT 1', [
                'after'   => 'origin',
                'comment' => 'CVE vue par la tache planifiee',
            ]);
            $changed = true;
        }
        if ($changed) {
            $migration->migrationOneTable(self::TICKETS);
        }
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
