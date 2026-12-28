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

use CronTask;
use GlpiPlugin\Grcmanager\IsmsCommunication;
use GlpiPlugin\Grcmanager\IsmsCommunicationOccurrence;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsCommunicationConfig;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsCommunicationDefaults;
use GlpiPlugin\Grcmanager\Services\Notification\MoCatalog;
use Migration;

/**
 * Issue #1866 : plan de communication (exigence 7.4).
 *
 * - communications planifiées, leur public (groupes, parties intéressées et contacts officiels,
 *   fournisseurs) et leurs occurrences ; une seule occurrence par communication et par échéance
 *   (clé unique) ;
 * - tâche automatique quotidienne « ismscommunications », active : elle crée les occurrences des
 *   seules communications activées et n'envoie aucun courriel ;
 * - plan prérempli proposé une seule fois, inactif : une ligne supprimée ne revient pas, et une mise
 *   à jour n'ajoute rien.
 */
final class IsmsCommunicationTables implements FeatureTables
{
    public const COMMUNICATIONS = 'glpi_plugin_grcmanager_ismscommunications';

    public const AUDIENCES = 'glpi_plugin_grcmanager_ismscommunicationaudiences';

    public const OCCURRENCES = 'glpi_plugin_grcmanager_ismscommunicationoccurrences';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $fk = IsmsCommunicationOccurrence::FK;
        if (!$DB->tableExists(self::COMMUNICATIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::COMMUNICATIONS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Sujet',
                `content` text COMMENT 'Ce qui est communique',
                `direction` varchar(16) NOT NULL DEFAULT 'internal' COMMENT 'internal, external, both',
                `audience` text COMMENT 'Public, en texte libre',
                `channel` varchar(16) NOT NULL DEFAULT 'other' COMMENT 'Canal',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Emetteur',
                `period_unit` varchar(16) NOT NULL DEFAULT '' COMMENT 'Rythme (EvidenceRecurrenceRules)',
                `period_count` int NOT NULL DEFAULT 1 COMMENT 'Toutes les N unites',
                `date_first` date NULL DEFAULT NULL COMMENT 'Premiere echeance',
                `generate_from` date NULL DEFAULT NULL COMMENT 'Aucune occurrence avant cette date',
                `is_active` tinyint NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `name` (`name`),
                KEY `users_id` (`users_id`),
                KEY `is_active` (`is_active`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::AUDIENCES)) {
            $DB->doQuery("CREATE TABLE `" . self::AUDIENCES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `{$fk}` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(255) NOT NULL DEFAULT '' COMMENT 'Groupe, partie interessee, fournisseur',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`{$fk}`, `itemtype`, `items_id`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::OCCURRENCES)) {
            $DB->doQuery("CREATE TABLE `" . self::OCCURRENCES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `{$fk}` int {$keySign} NOT NULL DEFAULT 0,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite de la communication',
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `date_due` date NULL DEFAULT NULL COMMENT 'Echeance',
                `is_manual` tinyint NOT NULL DEFAULT 0 COMMENT 'Ajoutee a la main, hors rythme',
                `status` varchar(16) NOT NULL DEFAULT 'open' COMMENT 'open, done, cancelled',
                `date_done` date NULL DEFAULT NULL COMMENT 'Date reelle',
                `comment` text COMMENT 'Compte rendu ou justification',
                `users_id_done` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de la cloture',
                `date_closed` timestamp NULL DEFAULT NULL COMMENT 'Moment de la cloture',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`{$fk}`, `date_due`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `status` (`status`),
                KEY `date_due` (`date_due`),
                KEY `users_id_done` (`users_id_done`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            IsmsCommunication::class,
            IsmsCommunication::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Cree les communications a realiser du plan de communication (exigence 7.4)',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );
        self::seedPlan();
    }

    /**
     * Plan prérempli, dans l'entité racine et la langue de l'instance, proposé une seule fois : le
     * marqueur reste en configuration même si toutes les lignes sont supprimées. Inactif : ni rappel
     * ni retard tant que personne n'a choisi l'émetteur et la première date.
     */
    public static function seedPlan(): int
    {
        global $CFG_GLPI, $DB;

        if (IsmsCommunicationConfig::isSeeded()) {
            return 0;
        }
        $now = date('Y-m-d H:i:s');
        $created = 0;
        if (countElementsInTable(self::COMMUNICATIONS) === 0) {
            $translate = MoCatalog::translator((string) ($CFG_GLPI['language'] ?? 'en_GB'));
            foreach (IsmsCommunicationDefaults::rows($translate) as $row) {
                $DB->insert(self::COMMUNICATIONS, $row + [
                    'entities_id'   => 0,
                    'is_recursive'  => 1,
                    'is_active'     => 0,
                    'date_creation' => $now,
                    'date_mod'      => $now,
                ]);
                $created++;
            }
        }
        IsmsCommunicationConfig::markSeeded();

        return $created;
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::OCCURRENCES);
        $migration->dropTable(self::AUDIENCES);
        $migration->dropTable(self::COMMUNICATIONS);
    }

    public static function pluginClasses(): array
    {
        return [IsmsCommunication::class, IsmsCommunicationOccurrence::class];
    }
}
