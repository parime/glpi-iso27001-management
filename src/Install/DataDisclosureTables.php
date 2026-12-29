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

use GlpiPlugin\Grcmanager\DataDisclosure;
use Migration;

/**
 * Issue #1899 : registre des communications de données personnelles à des tiers et aux autorités.
 * Tables créées si absentes à chaque installation ou mise à jour (rejouable), supprimées à la
 * désinstallation. Aucune donnée existante n'est reprise ni modifiée.
 */
final class DataDisclosureTables implements FeatureTables
{
    public const DISCLOSURES = 'glpi_plugin_grcmanager_datadisclosures';
    public const ACTIVITIES = 'glpi_plugin_grcmanager_datadisclosures_processingactivities';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::DISCLOSURES)) {
            $DB->doQuery("CREATE TABLE `" . self::DISCLOSURES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '',
                `recipient_type` varchar(16) NOT NULL DEFAULT 'other' COMMENT 'supplier, authority, other',
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Destinataire : fournisseur GLPI',
                `plugin_grcmanager_contextitems_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Contact officiel',
                `recipient_name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Nom garde si le lien disparait',
                `request_reference` varchar(255) NOT NULL DEFAULT '',
                `date_requested` date DEFAULT NULL,
                `date_disclosed` date DEFAULT NULL COMMENT 'Vide tant que rien n est communique',
                `means` varchar(255) NOT NULL DEFAULT '' COMMENT 'Moyen de transmission',
                `legal_ground` varchar(32) NOT NULL DEFAULT '',
                `ground_detail` text,
                `data_subjects` text COMMENT 'JSON',
                `subjects_count` int unsigned DEFAULT NULL,
                `data_categories` text COMMENT 'JSON',
                `data_details` text,
                `decision` varchar(16) NOT NULL DEFAULT 'pending' COMMENT 'pending, approved, partial, refused',
                `users_id_validator` int {$keySign} NOT NULL DEFAULT 0,
                `decision_date` date DEFAULT NULL,
                `decision_reason` text COMMENT 'Obligatoire si partial ou refused',
                `subjects_decision` varchar(16) NOT NULL DEFAULT 'pending',
                `date_subjects_informed` date DEFAULT NULL,
                `subjects_reason` text COMMENT 'Obligatoire si not_informed',
                `customer_decision` varchar(16) NOT NULL DEFAULT 'not_applicable',
                `customer_name` varchar(255) NOT NULL DEFAULT '',
                `date_customer_informed` date DEFAULT NULL,
                `customer_reason` text COMMENT 'Obligatoire si not_informed',
                `tickets_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Ticket d origine, jamais modifie',
                `comment` text,
                `is_deleted` tinyint NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `suppliers_id` (`suppliers_id`),
                KEY `plugin_grcmanager_contextitems_id` (`plugin_grcmanager_contextitems_id`),
                KEY `date_disclosed` (`date_disclosed`),
                KEY `decision` (`decision`),
                KEY `users_id_validator` (`users_id_validator`),
                KEY `tickets_id` (`tickets_id`),
                KEY `is_deleted` (`is_deleted`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::ACTIVITIES)) {
            $DB->doQuery("CREATE TABLE `" . self::ACTIVITIES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_datadisclosures_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_processingactivities_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity`
                    (`plugin_grcmanager_datadisclosures_id`, `plugin_grcmanager_processingactivities_id`),
                KEY `plugin_grcmanager_processingactivities_id` (`plugin_grcmanager_processingactivities_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::ACTIVITIES);
        $migration->dropTable(self::DISCLOSURES);
    }

    public static function pluginClasses(): array
    {
        return [DataDisclosure::class];
    }
}
