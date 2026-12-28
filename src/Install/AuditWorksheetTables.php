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

use GlpiPlugin\Grcmanager\Services\Audit\ChecklistRules;
use Migration;

/**
 * Issue #1905 : relecture des feuilles de travail d'un audit. Préparateur, relecteur et date de
 * validation sur les lignes de la grille, et historique de chaque ligne (qui l'a renseignée, validée,
 * rouverte et pourquoi). Les colonnes disparaissent avec la table des lignes (Installer::uninstall()).
 */
final class AuditWorksheetTables implements FeatureTables
{
    public const LINES = 'glpi_plugin_grcmanager_auditchecklistitems';
    public const EVENTS = 'glpi_plugin_grcmanager_auditchecklistevents';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::EVENTS)) {
            $DB->doQuery("CREATE TABLE `" . self::EVENTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_audits_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_auditchecklistitems_id` int {$keySign} NOT NULL DEFAULT 0,
                `event` varchar(16) NOT NULL DEFAULT '' COMMENT 'prepared, reviewed, reopened',
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `reason` text COMMENT 'Motif de la reouverture',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_audits_id` (`plugin_grcmanager_audits_id`),
                KEY `plugin_grcmanager_auditchecklistitems_id` (`plugin_grcmanager_auditchecklistitems_id`),
                KEY `users_id` (`users_id`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::LINES) || $DB->fieldExists(self::LINES, 'users_id_preparer')) {
            return;
        }
        $migration->addField(self::LINES, 'users_id_preparer', 'fkey', ['comment' => 'Premier a l avoir renseignee']);
        $migration->addField(self::LINES, 'users_id_reviewer', 'fkey', ['comment' => 'Relecteur ; 0 : non validee']);
        $migration->addField(self::LINES, 'date_review', 'timestamp', ['comment' => 'Date de validation']);
        $migration->addKey(self::LINES, 'users_id_preparer');
        $migration->addKey(self::LINES, 'users_id_reviewer');
        $migration->addKey(self::LINES, 'date_review');
        $migration->migrationOneTable(self::LINES);

        // Lignes déjà auditées : la dernière personne à les avoir enregistrées est la seule connue.
        foreach (
            $DB->request([
                'SELECT'   => ['users_id_lastupdater'],
                'DISTINCT' => true,
                'FROM'     => self::LINES,
                'WHERE'    => ['users_id_lastupdater' => ['>', 0]],
            ]) as $row
        ) {
            $DB->update(self::LINES, ['users_id_preparer' => (int) $row['users_id_lastupdater']], [
                'users_id_lastupdater' => (int) $row['users_id_lastupdater'],
                'NOT'                  => ['result' => ChecklistRules::RESULT_NOT_AUDITED],
            ]);
        }
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::EVENTS);
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
