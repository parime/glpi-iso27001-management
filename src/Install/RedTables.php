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
 * Issue #1879 : cybersécurité des équipements radio (RED, EN 18031). Le produit est celui du registre
 * du CRA (CraTables) : une évaluation par produit, une ligne par exigence ou restriction répondue, et
 * les versions figées à l'approbation. Tables créées si absentes, supprimées à la désinstallation.
 */
final class RedTables implements FeatureTables
{
    public const PROFILES = 'glpi_plugin_grcmanager_redprofiles';
    public const ANSWERS = 'glpi_plugin_grcmanager_redanswers';
    public const VERSIONS = 'glpi_plugin_grcmanager_redversions';

    public const ALL = [self::VERSIONS, self::ANSWERS, self::PROFILES];

    public const PRODUCT_FK = 'plugin_grcmanager_craproducts_id';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $id = "int {$keySign} NOT NULL";
        $columns = [
            self::PROFILES => "
                `parts` text COMMENT 'JSON - reponses par partie de la norme',
                `status` varchar(16) NOT NULL DEFAULT 'draft' COMMENT 'draft, approved',
                `users_id` {$id} DEFAULT 0,
                `date_mod` timestamp NULL DEFAULT NULL,
                UNIQUE KEY `" . self::PRODUCT_FK . "` (`" . self::PRODUCT_FK . "`),
                KEY `users_id` (`users_id`),
                KEY `date_mod` (`date_mod`)",
            self::ANSWERS  => "
                `code` varchar(16) NOT NULL DEFAULT '' COMMENT 'Exigence (ACM-1) ou restriction (R1.2)',
                `status` varchar(16) NOT NULL DEFAULT '',
                `justification` text,
                `documents_id` {$id} DEFAULT 0 COMMENT 'Preuve : document joint au produit',
                `users_id` {$id} DEFAULT 0,
                `date_mod` timestamp NULL DEFAULT NULL,
                UNIQUE KEY `unicity` (`" . self::PRODUCT_FK . "`, `code`),
                KEY `documents_id` (`documents_id`),
                KEY `users_id` (`users_id`),
                KEY `date_mod` (`date_mod`)",
            self::VERSIONS => "
                `version` {$id} DEFAULT 1,
                `snapshot` mediumtext COMMENT 'JSON - evaluation figee a l approbation',
                `sha256` varchar(64) NOT NULL DEFAULT '' COMMENT 'Empreinte de snapshot',
                `users_id` {$id} DEFAULT 0 COMMENT 'Approbateur',
                `date_creation` timestamp NULL DEFAULT NULL,
                UNIQUE KEY `unicity` (`" . self::PRODUCT_FK . "`, `version`),
                KEY `users_id` (`users_id`),
                KEY `date_creation` (`date_creation`)",
        ];
        foreach ($columns as $table => $definition) {
            if (!$DB->tableExists($table)) {
                $DB->doQuery("CREATE TABLE `{$table}` (
                    `id` {$id} AUTO_INCREMENT,
                    `" . self::PRODUCT_FK . "` {$id} DEFAULT 0,
                    {$definition},
                    PRIMARY KEY (`id`)
                ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
            }
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        foreach (self::ALL as $table) {
            $migration->dropTable($table);
        }
    }

    /** L'historique est écrit sur la fiche du produit (CraTables::pluginClasses()). */
    public static function pluginClasses(): array
    {
        return [];
    }
}
