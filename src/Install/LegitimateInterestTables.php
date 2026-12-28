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

use GlpiPlugin\Grcmanager\LegitimateInterest;
use Migration;

/**
 * Issue #1898 : analyses d'intérêt légitime (RGPD, article 6.1.f), une par fiche du registre des
 * traitements, et leurs versions approuvées (PDF figé dans un document de GLPI et son empreinte).
 */
final class LegitimateInterestTables implements FeatureTables
{
    public const ASSESSMENTS = 'glpi_plugin_grcmanager_legitimateinterests';
    public const VERSIONS = 'glpi_plugin_grcmanager_legitimateinterestversions';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::ASSESSMENTS)) {
            $DB->doQuery("CREATE TABLE `" . self::ASSESSMENTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_processingactivities_id` int {$keySign} NOT NULL DEFAULT 0,
                `status` varchar(16) NOT NULL DEFAULT 'draft' COMMENT 'draft, approved',
                `answers` mediumtext COMMENT 'JSON - question => reponse',
                `safeguards` text COMMENT 'Garanties retenues',
                `conclusion` varchar(32) NOT NULL DEFAULT ''
                    COMMENT 'valid, valid_with_safeguards, not_valid, vide = pas encore choisie',
                `conclusion_detail` text,
                `dpo_opinion` text,
                `users_id_dpo` int {$keySign} NOT NULL DEFAULT 0,
                `date_dpo_opinion` timestamp NULL DEFAULT NULL,
                `users_id_approval` int {$keySign} NOT NULL DEFAULT 0,
                `date_approval` timestamp NULL DEFAULT NULL,
                `activity_state` text COMMENT 'JSON - empreintes des champs du traitement a l approbation',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `plugin_grcmanager_processingactivities_id` (`plugin_grcmanager_processingactivities_id`),
                KEY `users_id_dpo` (`users_id_dpo`),
                KEY `users_id_approval` (`users_id_approval`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::VERSIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::VERSIONS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_legitimateinterests_id` int {$keySign} NOT NULL DEFAULT 0,
                `version` int {$keySign} NOT NULL DEFAULT 1,
                `conclusion` varchar(32) NOT NULL DEFAULT '',
                `documents_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'PDF fige',
                `sha256` varchar(64) NOT NULL DEFAULT '' COMMENT 'Empreinte du PDF fige',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Approbateur',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_legitimateinterests_id`, `version`),
                KEY `documents_id` (`documents_id`),
                KEY `users_id` (`users_id`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::VERSIONS);
        $migration->dropTable(self::ASSESSMENTS);
    }

    public static function pluginClasses(): array
    {
        return [LegitimateInterest::class];
    }
}
