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

use GlpiPlugin\Grcmanager\EntrustedProperty;
use Migration;

/**
 * Issue #1691 : biens appartenant aux clients ou aux prestataires externes (ISO 9001, 8.5.3).
 *
 * - biens confiés : désignation, propriétaire (client ou prestataire : fournisseur de GLPI ou nom),
 *   élément du parc GLPI facultatif, réception et état constaté, conditions de protection convenues,
 *   restitution prévue et faite, responsable, statut, non-conformité liée ;
 * - événements datés du bien : perte, dommage, bien inutilisable, avec la date à laquelle le
 *   propriétaire a été prévenu.
 *
 * Les preuves sont des documents GLPI joints au bien. Désinstallation : les deux tables.
 */
final class EntrustedPropertyTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_entrustedproperties';
    public const EVENTS = 'glpi_plugin_grcmanager_entrustedpropertyevents';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Bien confie',
                `owner_type` varchar(16) NOT NULL DEFAULT 'customer' COMMENT 'customer ou provider',
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Proprietaire, fournisseur de GLPI',
                `owner_name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Proprietaire hors fournisseurs de GLPI',
                `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'Element du parc GLPI (facultatif)',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `received_date` date DEFAULT NULL,
                `reception_condition` text COMMENT 'Etat constate a la reception',
                `care_conditions` text COMMENT 'Protection et confidentialite convenues',
                `return_date` date DEFAULT NULL COMMENT 'Restitution prevue',
                `returned_date` date DEFAULT NULL COMMENT 'Restitution faite',
                `users_id_manager` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable du bien',
                `status` varchar(16) NOT NULL DEFAULT 'held' COMMENT 'held, returned, lost',
                `nonconformities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Non-conformite liee',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Saisi par',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `owner_type` (`owner_type`),
                KEY `suppliers_id` (`suppliers_id`),
                KEY `item` (`itemtype`, `items_id`),
                KEY `return_date` (`return_date`),
                KEY `users_id_manager` (`users_id_manager`),
                KEY `status` (`status`),
                KEY `nonconformities_id` (`nonconformities_id`),
                KEY `users_id` (`users_id`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::EVENTS)) {
            $DB->doQuery("CREATE TABLE `" . self::EVENTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `" . EntrustedProperty::FK . "` int {$keySign} NOT NULL DEFAULT 0,
                `kind` varchar(16) NOT NULL DEFAULT '' COMMENT 'loss, damage, unusable',
                `event_date` date DEFAULT NULL,
                `description` text COMMENT 'Ce qui est arrive et ce qui est fait',
                `owner_informed_date` date DEFAULT NULL COMMENT 'Proprietaire prevenu le',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Saisi par',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `" . EntrustedProperty::FK . "` (`" . EntrustedProperty::FK . "`),
                KEY `kind` (`kind`),
                KEY `event_date` (`event_date`),
                KEY `owner_informed_date` (`owner_informed_date`),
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
        $migration->dropTable(self::EVENTS);
        $migration->dropTable(self::TABLE);
    }

    public static function pluginClasses(): array
    {
        return [EntrustedProperty::class];
    }
}
