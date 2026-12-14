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
 * Issue #1500 : auto-évaluation d'un référentiel personnalisé par entité. Le référentiel et ses
 * exigences restent communs (un seul import) ; une entité qui tient sa propre évaluation y a une
 * ligne par exigence (statut et commentaire). L'évaluation de l'entité racine reste sur l'exigence
 * (glpi_plugin_grcmanager_customrequirements.status et comment) : rien ne change pour une instance
 * à une seule entité, ni pour l'API et les exports qui la lisent. Table créée si absente (rejouable),
 * supprimée à la désinstallation.
 */
final class CustomAssessmentTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_customassessments';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::TABLE)) {
            $DB->doQuery(self::createStatement($keySign, $charset, $collation));
        }
    }

    /**
     * Une ligne par exigence et par entité qui tient sa propre évaluation ; statut vide = non
     * évaluée, sinon compliant, compliant_plus, partial, non_compliant ou not_applicable.
     */
    private static function createStatement(string $keySign, string $charset, string $collation): string
    {
        $columns = [
            "`id` int {$keySign} NOT NULL AUTO_INCREMENT",
            "`plugin_grcmanager_customrequirements_id` int {$keySign} NOT NULL DEFAULT 0",
            "`entities_id` int {$keySign} NOT NULL DEFAULT 0",
            "`status` varchar(16) NOT NULL DEFAULT ''",
            '`comment` text',
            '`date_creation` timestamp NULL DEFAULT NULL',
            '`date_mod` timestamp NULL DEFAULT NULL',
            'PRIMARY KEY (`id`)',
            'UNIQUE KEY `unicity` (`plugin_grcmanager_customrequirements_id`, `entities_id`)',
            'KEY `entities_id` (`entities_id`)',
        ];

        return sprintf(
            'CREATE TABLE `%s` (%s) ENGINE=InnoDB DEFAULT CHARSET=%s COLLATE=%s',
            self::TABLE,
            implode(', ', $columns),
            $charset,
            $collation
        );
    }

    public static function migrate(Migration $migration): void
    {
        // Table créée par install(), rejoué à chaque mise à jour : rien à migrer.
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::TABLE);
    }

    /**
     * @return list<class-string>
     */
    public static function pluginClasses(): array
    {
        return [];
    }
}
