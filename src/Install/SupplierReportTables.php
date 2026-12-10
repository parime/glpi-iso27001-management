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
use Migration;

/**
 * Issue #1445 : signalement de risques et d'incidents par les fournisseurs, par lien sécurisé.
 * - liens : un par fournisseur GLPI, rattachement fixé à la création ; seule l'empreinte SHA-256
 *   du jeton est gardée ; expiration, nombre d'envois limité, révocable ;
 * - déclarations : ce qu'a envoyé le fournisseur, à trier par le RSSI (jamais une preuve, jamais un
 *   risque ni un incident créé sans son clic). Les compteurs de débit sont ceux du portail
 *   fournisseur (SupplierPortalTables::THROTTLES).
 * Créées si absentes (rejouable), supprimées à la désinstallation.
 */
final class SupplierReportTables implements FeatureTables
{
    public const LINKS = 'glpi_plugin_grcmanager_supplierreportlinks';
    public const REPORTS = 'glpi_plugin_grcmanager_supplierreports';
    public const LINK_FK = 'plugin_grcmanager_supplierreportlinks_id';
    public const CONFIG_KEY = 'supplier_report_enabled';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $suffix = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        if (!$DB->tableExists(self::LINKS)) {
            $DB->doQuery("CREATE TABLE `" . self::LINKS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Fournisseur fixe par le lien',
                `token_hash` char(64) NOT NULL DEFAULT '' COMMENT 'SHA-256 du jeton, jamais le jeton',
                `max_uses` int NOT NULL DEFAULT 1 COMMENT 'Envois autorises',
                `uses` int NOT NULL DEFAULT 0 COMMENT 'Envois recus',
                `access_count` int NOT NULL DEFAULT 0,
                `date_last_access` timestamp NULL DEFAULT NULL,
                `date_expiration` timestamp NULL DEFAULT NULL,
                `is_revoked` tinyint NOT NULL DEFAULT 0,
                `date_revoked` timestamp NULL DEFAULT NULL,
                `users_id_revoke` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Createur du lien',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `token_hash` (`token_hash`),
                KEY `entities_id` (`entities_id`),
                KEY `suppliers_id` (`suppliers_id`),
                KEY `users_id` (`users_id`),
                KEY `users_id_revoke` (`users_id_revoke`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::REPORTS)) {
            $linkFk = self::LINK_FK;
            $DB->doQuery("CREATE TABLE `" . self::REPORTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Repris du lien, jamais du formulaire',
                `{$linkFk}` int {$keySign} NOT NULL DEFAULT 0,
                `kind` varchar(16) NOT NULL DEFAULT 'risk' COMMENT 'risk, incident',
                `name` varchar(255) NOT NULL DEFAULT '',
                `description` text,
                `severity` varchar(16) NOT NULL DEFAULT '' COMMENT 'Gravite ressentie, indication seulement',
                `contact` varchar(255) NOT NULL DEFAULT '' COMMENT 'Personne a recontacter (facultatif)',
                `status` varchar(16) NOT NULL DEFAULT 'new'
                    COMMENT 'new, risk_created, incident_created, merged, rejected',
                `plugin_grcmanager_supplierrisks_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `decision_comment` text,
                `users_id_decision` int {$keySign} NOT NULL DEFAULT 0,
                `date_decision` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `suppliers_id` (`suppliers_id`),
                KEY `{$linkFk}` (`{$linkFk}`),
                KEY `status` (`status`),
                KEY `plugin_grcmanager_supplierrisks_id` (`plugin_grcmanager_supplierrisks_id`),
                KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`),
                KEY `users_id_decision` (`users_id_decision`)
            ) {$suffix}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::LINKS);
        $migration->dropTable(self::REPORTS);
        Config::deleteConfigurationValues('plugin:grcmanager', [self::CONFIG_KEY]);
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
