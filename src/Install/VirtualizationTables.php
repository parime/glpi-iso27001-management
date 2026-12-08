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
use GlpiPlugin\Grcmanager\Virtualization;
use Migration;

/**
 * Issue #840 : dernière lecture de Proxmox VE et de vCenter (photographie, lecture seule) : hôtes
 * et VM. Une lecture complète d'une source remplace la précédente de cette source dans l'entité des
 * lectures. Aucun secret n'y est stocké. Créées si absentes (rejouable), supprimées à la
 * désinstallation ; tâche automatique enregistrée désactivée.
 */
final class VirtualizationTables implements FeatureTables
{
    public const HOSTS = 'glpi_plugin_grcmanager_virtualhosts';
    public const VMS = 'glpi_plugin_grcmanager_virtualmachines';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::HOSTS)) {
            $DB->doQuery("CREATE TABLE `" . self::HOSTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite des lectures',
                `is_recursive` tinyint NOT NULL DEFAULT 1,
                `source` varchar(32) NOT NULL DEFAULT '' COMMENT 'proxmox ou vcenter',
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
                KEY `name` (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::VMS)) {
            $DB->doQuery("CREATE TABLE `" . self::VMS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite des lectures',
                `is_recursive` tinyint NOT NULL DEFAULT 1,
                `source` varchar(32) NOT NULL DEFAULT '' COMMENT 'proxmox ou vcenter',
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
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::HOSTS);
        $migration->dropTable(self::VMS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [];
    }
}
