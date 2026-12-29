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

use Config;
use GlpiPlugin\Grcmanager\RetentionRule;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionDisposal;
use Migration;
use ProfileRight;

/**
 * Issue #1907 : référentiel des durées de conservation (RGPD, article 5.1.e). Les lignes du
 * référentiel, leurs liens avec les traitements du registre, les exceptions justifiées qui suspendent
 * l'échéance d'un ticket, d'un compte ou d'un document, et les opérations d'effacement (lot 2). Le
 * texte libre « conservation » des traitements n'est ni repris ni modifié.
 */
final class RetentionTables implements FeatureTables
{
    public const RULES = 'glpi_plugin_grcmanager_retentionrules';
    public const ACTIVITIES = 'glpi_plugin_grcmanager_retentionrules_processingactivities';
    public const EXCEPTIONS = 'glpi_plugin_grcmanager_retentionexceptions';
    /** Lot 2 : aperçus et procès-verbaux d'effacement, puis leurs éléments (identifiants techniques). */
    public const DISPOSALS = 'glpi_plugin_grcmanager_retentiondisposals';
    public const DISPOSAL_ITEMS = 'glpi_plugin_grcmanager_retentiondisposals_items';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $options = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        $create = static function (string $table, string $columns) use ($DB, $options): void {
            if (!$DB->tableExists($table)) {
                $DB->doQuery("CREATE TABLE `$table` ($columns) $options");
            }
        };
        $create(self::RULES, "
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `entities_id` int {$keySign} NOT NULL DEFAULT 0,
            `is_recursive` tinyint NOT NULL DEFAULT 0,
            `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Categorie de donnees',
            `starter_key` varchar(32) NOT NULL DEFAULT '' COMMENT 'Ligne du jeu de depart, vide sinon',
            `reference` text COMMENT 'Texte ou referentiel qui justifie la duree',
            `reference_url` varchar(255) NOT NULL DEFAULT '',
            `start_point` varchar(255) NOT NULL DEFAULT '' COMMENT 'Point de depart',
            `duration_value` int unsigned DEFAULT NULL COMMENT 'NULL : duree a fixer',
            `duration_unit` varchar(8) NOT NULL DEFAULT 'year' COMMENT 'day, month, year',
            `final_action` varchar(16) NOT NULL DEFAULT 'review' COMMENT 'review, delete, anonymize, archive',
            `source` varchar(16) NOT NULL DEFAULT '' COMMENT 'Donnees GLPI listees : ticket, user, document',
            `documentcategories_id` int {$keySign} NOT NULL DEFAULT 0,
            `last_review_date` date DEFAULT NULL COMMENT 'Validee par l organisme le',
            `comment` text,
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `entities_id` (`entities_id`),
            KEY `is_recursive` (`is_recursive`),
            KEY `documentcategories_id` (`documentcategories_id`),
            KEY `date_creation` (`date_creation`),
            KEY `date_mod` (`date_mod`)");
        $create(self::ACTIVITIES, "
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `plugin_grcmanager_retentionrules_id` int {$keySign} NOT NULL DEFAULT 0,
            `plugin_grcmanager_processingactivities_id` int {$keySign} NOT NULL DEFAULT 0,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unicity` (`plugin_grcmanager_retentionrules_id`, `plugin_grcmanager_processingactivities_id`),
            KEY `plugin_grcmanager_processingactivities_id` (`plugin_grcmanager_processingactivities_id`)");
        $create(self::EXCEPTIONS, "
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'Ticket, User, Document',
            `items_id` int {$keySign} NOT NULL DEFAULT 0,
            `reason_type` varchar(32) NOT NULL DEFAULT 'other',
            `reason` text COMMENT 'Justification, obligatoire',
            `date_end` date DEFAULT NULL COMMENT 'Dernier jour de l exception, NULL : sans fin fixee',
            `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de l exception',
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unicity` (`itemtype`, `items_id`),
            KEY `users_id` (`users_id`),
            KEY `date_end` (`date_end`),
            KEY `date_creation` (`date_creation`),
            KEY `date_mod` (`date_mod`)");
        $create(self::DISPOSALS, "
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `plugin_grcmanager_retentionrules_id` int {$keySign} NOT NULL DEFAULT 0,
            `entities_id` int {$keySign} NOT NULL DEFAULT 0,
            `action` varchar(16) NOT NULL DEFAULT '' COMMENT 'trash, anonymize',
            `status` varchar(16) NOT NULL DEFAULT 'preview' COMMENT 'preview, running, done',
            `rule_hash` varchar(64) NOT NULL DEFAULT '',
            `rule_snapshot` text COMMENT 'Ligne du referentiel appliquee (JSON)',
            `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Personne qui a lance l operation',
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_execution` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `plugin_grcmanager_retentionrules_id` (`plugin_grcmanager_retentionrules_id`),
            KEY `entities_id` (`entities_id`),
            KEY `users_id` (`users_id`),
            KEY `status` (`status`),
            KEY `date_creation` (`date_creation`),
            KEY `date_execution` (`date_execution`)");
        $create(self::DISPOSAL_ITEMS, "
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `plugin_grcmanager_retentiondisposals_id` int {$keySign} NOT NULL DEFAULT 0,
            `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'User, Document',
            `items_id` int {$keySign} NOT NULL DEFAULT 0,
            `start_date` date DEFAULT NULL,
            `due_date` date DEFAULT NULL,
            `state_hash` varchar(64) NOT NULL DEFAULT '' COMMENT 'Etat de l element a l apercu',
            `fingerprint` varchar(64) NOT NULL DEFAULT '' COMMENT 'Apercu de l anonymisation (#1824)',
            `result` varchar(16) NOT NULL DEFAULT '' COMMENT 'Vide : a traiter, started, done, sinon raison',
            PRIMARY KEY (`id`),
            KEY `plugin_grcmanager_retentiondisposals_id` (`plugin_grcmanager_retentiondisposals_id`),
            KEY `item` (`itemtype`, `items_id`),
            KEY `due_date` (`due_date`)");
        // Droit d'effacer : créé à 0 pour tous les profils, Super-Admin compris.
        $right = ['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => RetentionDisposal::RIGHT], 'LIMIT' => 1];
        if ($DB->request($right)->count() === 0) {
            ProfileRight::addProfileRights([RetentionDisposal::RIGHT]);
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $tables = [self::DISPOSAL_ITEMS, self::DISPOSALS, self::EXCEPTIONS, self::ACTIVITIES, self::RULES];
        foreach ($tables as $table) {
            $migration->dropTable($table);
        }
        ProfileRight::deleteProfileRights([RetentionDisposal::RIGHT]);
        Config::deleteConfigurationValues(RetentionDisposal::CONFIG_CONTEXT, [RetentionDisposal::ENABLED_KEY]);
    }

    public static function pluginClasses(): array
    {
        return [RetentionRule::class];
    }
}
