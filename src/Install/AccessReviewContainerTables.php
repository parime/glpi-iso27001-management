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
 * Issue #1269 : comptes Portainer et sujets Kubernetes (plugin Inventaire Docker) figés dans une
 * campagne de revue des accès. Copie au lancement : une nouvelle lecture de la plateforme ou le
 * retrait du plugin ne change pas la revue. Créée si absente (rejouable), supprimée à la
 * désinstallation, découverte par l'installeur (FeatureTablesRegistry).
 */
final class AccessReviewContainerTables implements FeatureTables
{
    public const LINES = 'glpi_plugin_grcmanager_accessreviews_containeraccounts';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::LINES)) {
            $DB->doQuery("CREATE TABLE `" . self::LINES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_accessreviews_id` int {$keySign} NOT NULL DEFAULT 0,
                `platform` varchar(32) NOT NULL DEFAULT '' COMMENT 'portainer ou kubernetes',
                `source` varchar(255) NOT NULL DEFAULT '' COMMENT 'Serveur Portainer ou cluster',
                `connections_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Connexion du plugin Inventaire Docker',
                `source_date` timestamp NULL DEFAULT NULL COMMENT 'Derniere lecture de la source',
                `account` varchar(255) NOT NULL DEFAULT '',
                `kind` varchar(32) NOT NULL DEFAULT '',
                `is_privileged` tinyint NOT NULL DEFAULT 0,
                `role` varchar(255) NOT NULL DEFAULT '',
                `scope` text,
                `findings` text COMMENT 'Ecarts de la plateforme (JSON)',
                `severity` varchar(16) NOT NULL DEFAULT '',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Utilisateur GLPI rapproche',
                `user_state` varchar(16) NOT NULL DEFAULT '' COMMENT 'active, inactive ou vide',
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `url` varchar(500) NOT NULL DEFAULT '',
                `suggestion` varchar(16) NOT NULL DEFAULT '',
                `reasons` text COMMENT 'Codes des raisons (JSON)',
                `decision` varchar(16) NOT NULL DEFAULT 'pending',
                `comment` text,
                `decided_by` int {$keySign} NOT NULL DEFAULT 0,
                `date_decision` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_accessreviews_id` (`plugin_grcmanager_accessreviews_id`),
                KEY `entities_id` (`entities_id`),
                KEY `decision` (`decision`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::LINES);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [];
    }
}
