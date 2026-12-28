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

use GlpiPlugin\Grcmanager\CcmAnswer;
use Migration;

/**
 * Issue #1875 : réponses CCM / CAIQ. Service cloud évalué par chaque entité, et une fiche de réponse par
 * question du catalogue importé. Les questions elles-mêmes restent dans le référentiel personnalisé.
 */
final class CcmTables implements FeatureTables
{
    public const ENTITIES = 'glpi_plugin_grcmanager_ccmentities';
    public const ANSWERS = 'glpi_plugin_grcmanager_ccmanswers';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $common = "`date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `date_creation` (`date_creation`),
            KEY `date_mod` (`date_mod`)";
        $definitions = [
            self::ENTITIES => "`id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `category` varchar(16) NOT NULL DEFAULT '' COMMENT 'iaas, paas, saas',
                UNIQUE KEY `entities_id` (`entities_id`)",
            self::ANSWERS => "`id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 1,
                `code` varchar(50) NOT NULL DEFAULT '' COMMENT 'Question du catalogue importe',
                `answer` varchar(8) NOT NULL DEFAULT '' COMMENT 'yes, no, na ; vide = sans reponse',
                `ownership` varchar(32) NOT NULL DEFAULT '' COMMENT 'provider, customer, shared_customer...',
                `implementation` text COMMENT 'Mise en oeuvre ou justification',
                `customer_duties` text COMMENT 'Ce qui revient au client',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable de la reponse',
                `due_date` date DEFAULT NULL,
                `comment` text,
                UNIQUE KEY `unicity` (`entities_id`, `code`),
                KEY `is_recursive` (`is_recursive`),
                KEY `answer` (`answer`),
                KEY `users_id` (`users_id`),
                KEY `due_date` (`due_date`)",
        ];
        foreach ($definitions as $table => $columns) {
            if (!$DB->tableExists($table)) {
                $DB->doQuery("CREATE TABLE `$table` ($columns, $common)
                    ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
            }
        }
    }

    public static function migrate(Migration $migration): void
    {
        // Première version des tables : aucune colonne ajoutée depuis.
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::ANSWERS);
        $migration->dropTable(self::ENTITIES);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [CcmAnswer::class];
    }
}
