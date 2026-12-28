<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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

use CronTask;
use GlpiPlugin\Grcmanager\RegulatoryChange;
use GlpiPlugin\Grcmanager\RegulatoryChangeTask;
use GlpiPlugin\Grcmanager\RegulatoryFeedItem;
use Migration;

/**
 * Issue #1869 : veille réglementaire (mesure A.5.31, exigence 4.2).
 *
 * - CHANGES : évolutions réglementaires (source, texte, résumé, qualification, clôture) ;
 * - OBLIGATIONS : obligations du registre concernées par une évolution ;
 * - TASKS : actions qui en découlent (obligation, politique, mesure, SoA...) ;
 * - FEED_ITEMS : éléments lus dans les sources publiques, en attente de tri ; aucun n'entre dans le
 *   registre sans l'action d'une personne.
 *
 * Créées si absentes (rejouable), supprimées à la désinstallation avec la tâche automatique, qui ne lit
 * rien tant qu'aucune source n'est cochée dans la configuration.
 */
final class RegulatoryWatchTables implements FeatureTables
{
    public const CHANGES = 'glpi_plugin_grcmanager_regulatorychanges';
    public const OBLIGATIONS = 'glpi_plugin_grcmanager_regulatorychanges_obligations';
    public const TASKS = 'glpi_plugin_grcmanager_regulatorychangetasks';
    public const FEED_ITEMS = 'glpi_plugin_grcmanager_regulatoryfeeditems';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::CHANGES)) {
            $DB->doQuery("CREATE TABLE `" . self::CHANGES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Objet de l evolution',
                `reference` varchar(255) NOT NULL DEFAULT '' COMMENT 'Texte concerne (numero, article)',
                `authority` varchar(255) NOT NULL DEFAULT '' COMMENT 'Emetteur ou source',
                `nature` varchar(20) NOT NULL DEFAULT 'other' COMMENT 'RegulatoryChangeRules::NATURES',
                `url` varchar(500) NOT NULL DEFAULT '' COMMENT 'Lien officiel (http ou https)',
                `date_publication` date DEFAULT NULL,
                `date_application` date DEFAULT NULL COMMENT 'Entree en application',
                `summary` text COMMENT 'Resume redige par la personne, jamais le texte lui-meme',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable de la qualification',
                `groups_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_qualify_by` date DEFAULT NULL COMMENT 'A qualifier avant le',
                `status` varchar(16) NOT NULL DEFAULT 'to_qualify' COMMENT 'RegulatoryChangeRules::STATUSES',
                `frameworks` text COMMENT 'Referentiels concernes (cles, JSON)',
                `impact` text COMMENT 'Analyse d impact (applicable)',
                `reason` text COMMENT 'Motif (non applicable)',
                `users_id_qualification` int {$keySign} NOT NULL DEFAULT 0,
                `date_qualification` timestamp NULL DEFAULT NULL,
                `plugin_grcmanager_ismschanges_id` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Modification du SMSI liee (6.3)',
                `date_closed` date DEFAULT NULL,
                `closing_comment` text,
                `origin` varchar(32) NOT NULL DEFAULT 'manual' COMMENT 'manual ou cle de la source publique',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `nature` (`nature`),
                KEY `status` (`status`),
                KEY `users_id` (`users_id`),
                KEY `groups_id` (`groups_id`),
                KEY `users_id_qualification` (`users_id_qualification`),
                KEY `plugin_grcmanager_ismschanges_id` (`plugin_grcmanager_ismschanges_id`),
                KEY `date_qualify_by` (`date_qualify_by`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::OBLIGATIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::OBLIGATIONS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_regulatorychanges_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_complianceobligations_id` int {$keySign} NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_regulatorychanges_id`,
                    `plugin_grcmanager_complianceobligations_id`),
                KEY `plugin_grcmanager_complianceobligations_id` (`plugin_grcmanager_complianceobligations_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::TASKS)) {
            $DB->doQuery("CREATE TABLE `" . self::TASKS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_regulatorychanges_id` int {$keySign} NOT NULL DEFAULT 0,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Celle de l evolution',
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `area` varchar(20) NOT NULL DEFAULT 'other' COMMENT 'RegulatoryChangeRules::AREAS',
                `plugin_grcmanager_complianceobligations_id` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Obligation a mettre a jour (facultatif)',
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Ce qu il faut faire',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable',
                `date_due` date DEFAULT NULL,
                `status` varchar(16) NOT NULL DEFAULT 'open' COMMENT 'open, done, justified',
                `justification` text COMMENT 'Pourquoi rien n est a faire',
                `date_done` date DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_regulatorychanges_id` (`plugin_grcmanager_regulatorychanges_id`),
                KEY `plugin_grcmanager_complianceobligations_id` (`plugin_grcmanager_complianceobligations_id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `users_id` (`users_id`),
                KEY `status` (`status`),
                KEY `date_due` (`date_due`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::FEED_ITEMS)) {
            $DB->doQuery("CREATE TABLE `" . self::FEED_ITEMS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `source` varchar(32) NOT NULL DEFAULT '' COMMENT 'RegulatoryFeedRules::SOURCES',
                `hash` char(64) NOT NULL DEFAULT '' COMMENT 'SHA-256 du lien',
                `name` varchar(255) NOT NULL DEFAULT '',
                `link` varchar(500) NOT NULL DEFAULT '',
                `summary` text COMMENT 'Extrait du flux, texte brut',
                `published` date DEFAULT NULL,
                `last_seen` date DEFAULT NULL,
                `status` varchar(16) NOT NULL DEFAULT 'new' COMMENT 'new, dismissed, followed',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Trie par',
                `date_triage` timestamp NULL DEFAULT NULL,
                `plugin_grcmanager_regulatorychanges_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `hash` (`hash`),
                KEY `status` (`status`),
                KEY `published` (`published`),
                KEY `last_seen` (`last_seen`),
                KEY `users_id` (`users_id`),
                KEY `plugin_grcmanager_regulatorychanges_id` (`plugin_grcmanager_regulatorychanges_id`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            RegulatoryFeedItem::class,
            RegulatoryFeedItem::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Lit les sources publiques cochees de la veille reglementaire (aucune par defaut)',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        foreach ([self::CHANGES, self::OBLIGATIONS, self::TASKS, self::FEED_ITEMS] as $table) {
            $migration->dropTable($table);
        }
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [RegulatoryChange::class, RegulatoryChangeTask::class, RegulatoryFeedItem::class];
    }
}
