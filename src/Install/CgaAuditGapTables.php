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
 * Issue #1908 : écarts (non-conformités) enregistrés depuis un contrôle de l'audit de configuration
 * de Configuration GLPI Auto, pour montrer l'écart déjà ouvert au lieu d'en proposer un second.
 * L'entité et l'état sont ceux de la non-conformité.
 *
 * Table créée si absente (rejouable), supprimée à la désinstallation.
 */
final class CgaAuditGapTables implements FeatureTables
{
    public const GAPS = 'glpi_plugin_grcmanager_cgaauditgaps';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::GAPS)) {
            $DB->doQuery("CREATE TABLE `" . self::GAPS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `check_key` varchar(64) NOT NULL DEFAULT '',
                `plugin_grcmanager_nonconformities_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_nonconformities_id`, `check_key`),
                KEY `check_key` (`check_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::GAPS);
    }

    /**
     * @return list<class-string>
     */
    public static function pluginClasses(): array
    {
        return [];
    }
}
