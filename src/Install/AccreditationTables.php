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
use GlpiPlugin\Grcmanager\Accreditation;
use Migration;

/**
 * Issue #547 : dossiers d'homologation de sécurité (RGS, PSSIE). Un dossier par système homologué,
 * rattaché à une application de GLPI (et au besoin à un processus métier et à une étude EBIOS RM),
 * dans une entité ; table de liens vers les risques et les dérogations retenus dans le dossier.
 * Tables créées si absentes (rejouable), supprimées à la désinstallation avec la tâche de rappel.
 */
final class AccreditationTables implements FeatureTables
{
    public const ACCREDITATIONS = 'glpi_plugin_grcmanager_accreditations';
    public const ITEMS = 'glpi_plugin_grcmanager_accreditations_items';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::ACCREDITATIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::ACCREDITATIONS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '',
                `appliances_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Application homologuee',
                `plugin_grcmanager_businessprocesses_id` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Processus metier soutenu',
                `plugin_grcmanager_ebiosstudies_id` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Etude EBIOS RM du systeme',
                `framework` varchar(16) NOT NULL DEFAULT 'rgs' COMMENT 'rgs, pssie, other',
                `scope` text COMMENT 'Perimetre du systeme homologue',
                `status` varchar(16) NOT NULL DEFAULT 'draft'
                    COMMENT 'draft, submitted, accredited, provisional, refused',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable du dossier',
                `users_id_authority` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Autorite d homologation',
                `authority_title` varchar(255) NOT NULL DEFAULT '' COMMENT 'Qualite de l autorite',
                `date_submitted` timestamp NULL DEFAULT NULL,
                `users_id_submitter` int {$keySign} NOT NULL DEFAULT 0,
                `documents_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Dossier PDF fige a la soumission',
                `dossier_sha256` varchar(64) NOT NULL DEFAULT '' COMMENT 'Empreinte du dossier fige',
                `decision_date` date DEFAULT NULL,
                `validity_months` int NOT NULL DEFAULT 0,
                `expiry_date` date DEFAULT NULL,
                `decision_conditions` text COMMENT 'Reserves et conditions de la decision',
                `signature_method` varchar(16) NOT NULL DEFAULT '' COMMENT 'session, recorded',
                `users_id_decider` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Qui a enregistre la decision',
                `date_decided` timestamp NULL DEFAULT NULL,
                `reminder_tickets_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Ticket de renouvellement',
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `name` (`name`),
                KEY `appliances_id` (`appliances_id`),
                KEY `plugin_grcmanager_businessprocesses_id` (`plugin_grcmanager_businessprocesses_id`),
                KEY `plugin_grcmanager_ebiosstudies_id` (`plugin_grcmanager_ebiosstudies_id`),
                KEY `status` (`status`),
                KEY `users_id` (`users_id`),
                KEY `users_id_authority` (`users_id_authority`),
                KEY `users_id_submitter` (`users_id_submitter`),
                KEY `users_id_decider` (`users_id_decider`),
                KEY `documents_id` (`documents_id`),
                KEY `expiry_date` (`expiry_date`),
                KEY `reminder_tickets_id` (`reminder_tickets_id`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::ITEMS)) {
            $DB->doQuery("CREATE TABLE `" . self::ITEMS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_accreditations_id` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'Risque ou derogation du plugin',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_accreditations_id`, `itemtype`, `items_id`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            Accreditation::class,
            Accreditation::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Ouvre un ticket de renouvellement avant l echeance d une homologation',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::ITEMS);
        $migration->dropTable(self::ACCREDITATIONS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [Accreditation::class];
    }
}
