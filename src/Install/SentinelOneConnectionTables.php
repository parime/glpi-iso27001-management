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

use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneConnections;
use Migration;

/**
 * Issue #1797 : connexions SentinelOne, une par site (nom, console, clé d'API chiffrée par GLPI,
 * entité, interrupteur, reprise, bilan et dernier test). Appelée par Installer après la création
 * des tables SentinelOne (#707), dont elle complète les lignes : elle n'implémente pas
 * FeatureTables, dont les classes passent avant.
 *
 * Mise à jour : colonne de connexion ajoutée aux agents, vulnérabilités et propositions, puis la
 * configuration unique d'avant devient la première connexion (SentinelOneConnections::
 * migrateLegacy()), une seule fois. Rejouable.
 */
final class SentinelOneConnectionTables
{
    public const TABLE = SentinelOneConnections::TABLE;

    /** Tables dont chaque ligne garde la connexion qui l'a lue. */
    public const LINKED = [
        'glpi_plugin_grcmanager_sentinelonealerts',
        'glpi_plugin_grcmanager_sentineloneagents',
        'glpi_plugin_grcmanager_sentinelonevulnerabilities',
    ];

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if ($DB->tableExists(self::TABLE)) {
            return;
        }
        $DB->doQuery("CREATE TABLE `" . self::TABLE . "` (
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Nom du site',
            `url` varchar(255) NOT NULL DEFAULT '' COMMENT 'Console, normalisee',
            `api_token` text COMMENT 'Cle d API chiffree par GLPIKey',
            `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite des alertes sans ordinateur reconnu',
            `is_active` tinyint NOT NULL DEFAULT 0,
            `threats_since` varchar(40) NOT NULL DEFAULT '',
            `alerts_since` varchar(40) NOT NULL DEFAULT '',
            `last_run` text COMMENT 'JSON : date et bilan de chaque liste',
            `checks` text COMMENT 'JSON : dernier test de connexion, sans secret',
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `is_active` (`is_active`),
            KEY `entities_id` (`entities_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        $field = SentinelOneConnections::FIELD;
        foreach (self::LINKED as $table) {
            if ($DB->tableExists($table) && !$DB->fieldExists($table, $field)) {
                $migration->addField($table, $field, 'fkey', ['comment' => 'Connexion (site) qui l a lue']);
                $migration->addKey($table, $field);
                $migration->migrationOneTable($table);
            }
        }
        SentinelOneConnections::migrateLegacy();
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::TABLE);
    }
}
