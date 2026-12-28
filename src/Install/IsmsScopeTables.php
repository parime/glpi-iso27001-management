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

use GlpiPlugin\Grcmanager\IsmsScope;
use GlpiPlugin\Grcmanager\IsmsScopeVersion;
use Migration;

/**
 * Issue #1863 : périmètre du SMSI (exigence 4.3), un par entité.
 *
 * - SCOPES : déclaration de l'entité (résumé, limites organisationnelles, physiques et techniques) ;
 * - ITEMS : éléments inclus, exclus (avec justification) et interfaces ou dépendances (avec la
 *   nature de l'échange), reliés à un objet GLPI ou en texte libre ;
 * - VERSIONS et APPROVERS : versions figées soumises à la direction, sur le modèle des versions de
 *   la matrice des responsabilités (#1415). Rien n'est supprimé hors désinstallation.
 */
final class IsmsScopeTables implements FeatureTables
{
    public const SCOPES = 'glpi_plugin_grcmanager_ismsscopes';
    public const ITEMS = 'glpi_plugin_grcmanager_ismsscopeitems';
    public const VERSIONS = 'glpi_plugin_grcmanager_ismsscopeversions';
    public const APPROVERS = 'glpi_plugin_grcmanager_ismsscopeversions_users';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::SCOPES)) {
            $DB->doQuery("CREATE TABLE `" . self::SCOPES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 1,
                `statement` text COMMENT 'Resume du perimetre',
                `boundaries_org` text COMMENT 'Limites organisationnelles',
                `boundaries_physical` text COMMENT 'Limites physiques (sites)',
                `boundaries_technical` text COMMENT 'Limites techniques (SI, hebergement)',
                `users_id_lastupdater` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `entities_id` (`entities_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::ITEMS)) {
            $DB->doQuery("CREATE TABLE `" . self::ITEMS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `kind` varchar(20) NOT NULL DEFAULT 'included' COMMENT 'included, excluded, interface',
                `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'Objet GLPI, vide : texte libre',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `label` varchar(255) NOT NULL DEFAULT '' COMMENT 'Texte libre ou precision',
                `justification` text COMMENT 'Motif de l exclusion',
                `nature` text COMMENT 'Nature de l echange ou de la dependance',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `kind` (`kind`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::VERSIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::VERSIONS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 1,
                `version` int NOT NULL DEFAULT 0,
                `status` varchar(20) NOT NULL DEFAULT 'pending',
                `fingerprint` varchar(64) NOT NULL DEFAULT '' COMMENT 'Empreinte du perimetre',
                `snapshot` longtext COMMENT 'Copie JSON figee du perimetre',
                `changes` longtext COMMENT 'JSON des changements depuis la version approuvee',
                `reason` text COMMENT 'Motif de la revision',
                `comment` text COMMENT 'Message aux approbateurs',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de la revision',
                `date_next_review` date DEFAULT NULL,
                `date_answered` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `status` (`status`),
                KEY `users_id` (`users_id`),
                KEY `date_next_review` (`date_next_review`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::APPROVERS)) {
            $DB->doQuery("CREATE TABLE `" . self::APPROVERS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_ismsscopeversions_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `status` varchar(20) NOT NULL DEFAULT 'pending',
                `comment` text,
                `date_answered` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_ismsscopeversions_id` (`plugin_grcmanager_ismsscopeversions_id`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::APPROVERS);
        $migration->dropTable(self::VERSIONS);
        $migration->dropTable(self::ITEMS);
        $migration->dropTable(self::SCOPES);
    }

    public static function pluginClasses(): array
    {
        return [IsmsScope::class, IsmsScopeVersion::class];
    }
}
