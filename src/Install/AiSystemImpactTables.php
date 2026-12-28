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

use GlpiPlugin\Grcmanager\AiSystemImpact;
use Migration;

/**
 * Issue #1889 : évaluations d'impact des systèmes d'IA, une par système et par type, et leurs versions
 * approuvées (PDF figé dans un document de GLPI, empreinte, date de notification notée à la main).
 */
final class AiSystemImpactTables implements FeatureTables
{
    public const ASSESSMENTS = 'glpi_plugin_grcmanager_aisystemimpacts';
    public const VERSIONS = 'glpi_plugin_grcmanager_aisystemimpactversions';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $options = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        if (!$DB->tableExists(self::ASSESSMENTS)) {
            $DB->doQuery("CREATE TABLE `" . self::ASSESSMENTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_aisystems_id` int {$keySign} NOT NULL DEFAULT 0,
                `kind` varchar(16) NOT NULL DEFAULT 'fria' COMMENT 'fria, iso42001',
                `ground` varchar(16) NOT NULL DEFAULT ''
                    COMMENT 'Raison de l analyse des droits fondamentaux, vide = pas encore choisie',
                `ground_detail` text,
                `answers` mediumtext COMMENT 'JSON - question => reponse',
                `dpia_answers` text COMMENT 'JSON - questions auxquelles l AIPD repond',
                `rights` text COMMENT 'JSON - droits fondamentaux concernes',
                `consulted` text COMMENT 'Personnes consultees',
                `conclusion` varchar(32) NOT NULL DEFAULT ''
                    COMMENT 'acceptable, conditions, not_acceptable, vide = pas encore choisie',
                `conclusion_detail` text,
                `status` varchar(16) NOT NULL DEFAULT 'draft' COMMENT 'draft, approved',
                `users_id_approval` int {$keySign} NOT NULL DEFAULT 0,
                `date_approval` timestamp NULL DEFAULT NULL,
                `system_state` text COMMENT 'JSON - empreintes des champs du systeme a l approbation',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_aisystems_id`, `kind`),
                KEY `users_id_approval` (`users_id_approval`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) {$options}");
        }
        if (!$DB->tableExists(self::VERSIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::VERSIONS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_aisystemimpacts_id` int {$keySign} NOT NULL DEFAULT 0,
                `version` int {$keySign} NOT NULL DEFAULT 1,
                `conclusion` varchar(32) NOT NULL DEFAULT '',
                `date_notification` date DEFAULT NULL COMMENT 'Notification a l autorite, notee a la main',
                `notification_note` varchar(255) NOT NULL DEFAULT '',
                `documents_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'PDF fige',
                `sha256` varchar(64) NOT NULL DEFAULT '' COMMENT 'Empreinte du PDF fige',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Approbateur',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_aisystemimpacts_id`, `version`),
                KEY `documents_id` (`documents_id`),
                KEY `users_id` (`users_id`),
                KEY `date_creation` (`date_creation`)
            ) {$options}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        foreach ([self::VERSIONS, self::ASSESSMENTS] as $table) {
            $migration->dropTable($table);
        }
    }

    public static function pluginClasses(): array
    {
        return [AiSystemImpact::class];
    }
}
