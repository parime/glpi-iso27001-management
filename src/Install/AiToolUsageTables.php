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

use GlpiPlugin\Grcmanager\Services\AiSystem\AiToolCatalogStore;
use Migration;

/**
 * Issue #1825 : usages d'IA repérés sur le parc. Catalogue des outils d'IA connus (une ligne par
 * outil, termes de rapprochement en JSON), garni du catalogue livré à sa création puis modifiable
 * dans la configuration ; tickets ouverts depuis la liste (un par outil et par entité tant qu'il
 * reste ouvert). Créées si absentes (rejouable), supprimées à la désinstallation.
 */
final class AiToolUsageTables implements FeatureTables
{
    public const TOOLS = 'glpi_plugin_grcmanager_aitools';
    public const TICKETS = 'glpi_plugin_grcmanager_aitooltickets';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::TOOLS)) {
            $DB->doQuery("CREATE TABLE `" . self::TOOLS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Nom de l outil',
                `vendor` varchar(255) NOT NULL DEFAULT '' COMMENT 'Editeur',
                `kind` varchar(16) NOT NULL DEFAULT 'assistant'
                    COMMENT 'assistant, agent, mcp_server, local_model',
                `terms` text COMMENT 'Termes de rapprochement avec l inventaire (JSON)',
                `is_active` tinyint NOT NULL DEFAULT 1,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `name` (`name`),
                KEY `kind` (`kind`),
                KEY `is_active` (`is_active`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
            AiToolCatalogStore::restoreDefaults();
        }
        if (!$DB->tableExists(self::TICKETS)) {
            $DB->doQuery("CREATE TABLE `" . self::TICKETS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_aitools_id` int {$keySign} NOT NULL DEFAULT 0,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `tickets_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de la demande',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `tool_entity` (`plugin_grcmanager_aitools_id`, `entities_id`),
                KEY `tickets_id` (`tickets_id`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::TOOLS);
        $migration->dropTable(self::TICKETS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [];
    }
}
