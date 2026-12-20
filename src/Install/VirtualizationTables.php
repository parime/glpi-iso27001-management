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
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConnections;
use GlpiPlugin\Grcmanager\Virtualization;
use Migration;

/**
 * Issue #840 : dernière lecture de Proxmox VE et de vCenter (photographie, lecture seule) : hôtes
 * et VM. Une lecture complète d'une source remplace la précédente de cette source dans l'entité des
 * lectures. Aucun secret n'y est stocké. Créées si absentes (rejouable), supprimées à la
 * désinstallation ; tâche automatique enregistrée désactivée.
 *
 * Issue #1635 : plusieurs connexions (serveurs Proxmox VE ou vCenter), chacune avec son nom, son
 * adresse, son identité, son secret chiffré par la clé de GLPI (GLPIKey, jamais réaffiché), sa
 * vérification du certificat, son entité de rangement facultative et le bilan de sa dernière lecture.
 * Les hôtes et VM lus portent la connexion qui les a lus : une VM de même nom ou de même identifiant
 * sur deux serveurs ne remplace pas l'autre. La migration reprend les anciens réglages uniques comme
 * première connexion et y rattache les lectures existantes.
 */
final class VirtualizationTables implements FeatureTables
{
    public const HOSTS = 'glpi_plugin_grcmanager_virtualhosts';
    public const VMS = 'glpi_plugin_grcmanager_virtualmachines';
    public const CONNECTIONS = 'glpi_plugin_grcmanager_virtualizationconnections';
    /** Connexion qui a lu l'hôte ou la VM (0 : lecture antérieure aux connexions multiples). */
    public const CONNECTION_FK = 'plugin_grcmanager_virtualizationconnections_id';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::CONNECTIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::CONNECTIONS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Nom libre',
                `source` varchar(32) NOT NULL DEFAULT '' COMMENT 'proxmox ou vcenter',
                `url` varchar(255) NOT NULL DEFAULT '' COMMENT 'Seule adresse appelee',
                `identity` varchar(255) NOT NULL DEFAULT '' COMMENT 'Identifiant du jeton ou utilisateur',
                `secret` text COMMENT 'Chiffre par GLPIKey, jamais reaffiche',
                `verify_tls` tinyint NOT NULL DEFAULT 1,
                `use_common_entity` tinyint NOT NULL DEFAULT 1 COMMENT 'Entite commune des lectures',
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite propre si use_common_entity = 0',
                `last_read` text COMMENT 'Bilan de la derniere lecture (JSON, sans secret)',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `source` (`source`),
                KEY `entities_id` (`entities_id`),
                KEY `name` (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::HOSTS)) {
            $DB->doQuery("CREATE TABLE `" . self::HOSTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite des lectures',
                `is_recursive` tinyint NOT NULL DEFAULT 1,
                `source` varchar(32) NOT NULL DEFAULT '' COMMENT 'proxmox ou vcenter',
                `" . self::CONNECTION_FK . "` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Connexion lue',
                `host_key` varchar(255) NOT NULL DEFAULT '' COMMENT 'Identifiant dans l hyperviseur',
                `name` varchar(255) NOT NULL DEFAULT '',
                `cluster` varchar(255) NOT NULL DEFAULT '',
                `state` varchar(64) NOT NULL DEFAULT '' COMMENT 'Etat de connexion lu',
                `ha_enabled` tinyint DEFAULT NULL COMMENT 'Haute disponibilite du cluster, NULL inconnue',
                `date_import` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `source` (`source`),
                KEY `" . self::CONNECTION_FK . "` (`" . self::CONNECTION_FK . "`),
                KEY `name` (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::VMS)) {
            $DB->doQuery("CREATE TABLE `" . self::VMS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite des lectures',
                `is_recursive` tinyint NOT NULL DEFAULT 1,
                `source` varchar(32) NOT NULL DEFAULT '' COMMENT 'proxmox ou vcenter',
                `" . self::CONNECTION_FK . "` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Connexion lue',
                `vm_key` varchar(255) NOT NULL DEFAULT '' COMMENT 'Identifiant dans l hyperviseur',
                `name` varchar(255) NOT NULL DEFAULT '',
                `guest_type` varchar(16) NOT NULL DEFAULT '' COMMENT 'qemu, lxc ou vmware',
                `host` varchar(255) NOT NULL DEFAULT '' COMMENT 'Hote qui fait tourner la VM',
                `cluster` varchar(255) NOT NULL DEFAULT '',
                `power_state` varchar(32) NOT NULL DEFAULT '',
                `guest_os` varchar(255) NOT NULL DEFAULT '',
                `guest_hostname` varchar(255) NOT NULL DEFAULT '',
                `guest_ips` text COMMENT 'Adresses IP vues par l outil invite, separees par des virgules',
                `bios_uuid` varchar(64) NOT NULL DEFAULT '' COMMENT 'Identifiant SMBIOS',
                `is_template` tinyint NOT NULL DEFAULT 0,
                `ha` varchar(16) NOT NULL DEFAULT '' COMMENT 'protected, none ou unknown',
                `ha_state` varchar(64) NOT NULL DEFAULT '' COMMENT 'Etat HA lu (Proxmox VE)',
                `snapshot_count` int DEFAULT NULL COMMENT 'NULL : non disponible',
                `date_snapshot_oldest` timestamp NULL DEFAULT NULL,
                `date_import` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `source` (`source`),
                KEY `" . self::CONNECTION_FK . "` (`" . self::CONNECTION_FK . "`),
                KEY `bios_uuid` (`bios_uuid`),
                KEY `host` (`host`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            Virtualization::class,
            Virtualization::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Lit les hotes et VM de Proxmox VE et vCenter (lecture seule)',
                'mode'    => CronTask::MODE_EXTERNAL,
                'state'   => CronTask::STATE_DISABLE,
            ]
        );
    }

    public static function migrate(Migration $migration): void
    {
        // Issue #1635 : connexion qui a lu chaque hôte et chaque VM.
        foreach ([self::HOSTS, self::VMS] as $table) {
            $migration->addField($table, self::CONNECTION_FK, 'fkey', [
                'after'   => 'source',
                'comment' => 'Connexion lue',
            ]);
            $migration->addKey($table, self::CONNECTION_FK);
            $migration->migrationOneTable($table);
        }
        // Anciens réglages uniques : première connexion de chaque produit, lectures rattachées.
        VirtualizationConnections::migrateLegacySettings();
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::CONNECTIONS);
        $migration->dropTable(self::HOSTS);
        $migration->dropTable(self::VMS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [];
    }
}
