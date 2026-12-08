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
 * Issue #880 : techniques MITRE ATLAS rattachées aux risques du registre. Une ligne par risque et
 * technique (identifiant officiel AML.T####[.###]), avec un commentaire libre. Table créée si absente
 * à chaque installation ou mise à jour (rejouable), supprimée à la désinstallation ; le réglage
 * d'activation fait partie de la liste des référentiels (FrameworkConfig), retirée avec le contexte
 * de configuration du plugin.
 */
final class RiskAtlasTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_riskatlastechniques';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if ($DB->tableExists(self::TABLE)) {
            return;
        }
        $DB->doQuery("CREATE TABLE `" . self::TABLE . "` (
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `plugin_grcmanager_risks_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Risque du registre',
            `technique` varchar(20) NOT NULL DEFAULT '' COMMENT 'Technique MITRE ATLAS, AML.T0051.000',
            `comment` text COMMENT 'Pourquoi cette menace concerne le risque',
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unicity` (`plugin_grcmanager_risks_id`, `technique`),
            KEY `technique` (`technique`),
            KEY `date_creation` (`date_creation`),
            KEY `date_mod` (`date_mod`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::TABLE);
    }

    public static function pluginClasses(): array
    {
        return [\GlpiPlugin\Grcmanager\RiskAtlasTechnique::class];
    }
}
