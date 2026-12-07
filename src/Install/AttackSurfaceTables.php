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
use GlpiPlugin\Grcmanager\ExternalAttackSurface;
use Migration;

/**
 * Issue #856 : surface d'attaque externe passive. Domaines surveillés (activés un par un), noms
 * découverts dans les journaux de transparence des certificats ou dans un export importé, et services
 * exposés lus dans un export Shodan ou Censys. Tables créées si absentes (rejouable), supprimées à la
 * désinstallation. La tâche automatique est enregistrée désactivée : elle suit l'interrupteur de
 * l'onglet Connecteurs (désactivé par défaut).
 */
final class AttackSurfaceTables implements FeatureTables
{
    public const DOMAINS = 'glpi_plugin_grcmanager_attacksurfacedomains';
    public const HOSTS = 'glpi_plugin_grcmanager_attacksurfacehosts';
    public const SERVICES = 'glpi_plugin_grcmanager_attacksurfaceservices';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::DOMAINS)) {
            $DB->doQuery("CREATE TABLE `" . self::DOMAINS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `name` varchar(253) NOT NULL DEFAULT '',
                `is_active` tinyint NOT NULL DEFAULT 0,
                `last_check` timestamp NULL DEFAULT NULL,
                `last_status` varchar(32) NOT NULL DEFAULT '',
                `hosts_found` int NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`entities_id`, `name`),
                KEY `is_active` (`is_active`),
                KEY `last_check` (`last_check`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::HOSTS)) {
            $DB->doQuery("CREATE TABLE `" . self::HOSTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_attacksurfacedomains_id` int {$keySign} NOT NULL DEFAULT 0,
                `hostname` varchar(253) NOT NULL DEFAULT '',
                `sources` varchar(64) NOT NULL DEFAULT '',
                `is_wildcard` tinyint NOT NULL DEFAULT 0,
                `cert_count` int NOT NULL DEFAULT 0,
                `first_seen` timestamp NULL DEFAULT NULL,
                `cert_expiry` timestamp NULL DEFAULT NULL,
                `issuer` varchar(255) NOT NULL DEFAULT '',
                `is_reviewed` tinyint NOT NULL DEFAULT 0,
                `review_comment` varchar(255) NOT NULL DEFAULT '',
                `users_id_review` int {$keySign} NOT NULL DEFAULT 0,
                `date_review` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`entities_id`, `hostname`),
                KEY `plugin_grcmanager_attacksurfacedomains_id` (`plugin_grcmanager_attacksurfacedomains_id`),
                KEY `users_id_review` (`users_id_review`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::SERVICES)) {
            $DB->doQuery("CREATE TABLE `" . self::SERVICES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `source` varchar(16) NOT NULL DEFAULT '',
                `ip` varchar(64) NOT NULL DEFAULT '',
                `port` int NOT NULL DEFAULT 0,
                `transport` varchar(8) NOT NULL DEFAULT 'tcp',
                `service` varchar(128) NOT NULL DEFAULT '',
                `product` varchar(255) NOT NULL DEFAULT '',
                `hostnames` text,
                `vulns` text,
                `observed_at` timestamp NULL DEFAULT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_import` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`entities_id`, `source`, `ip`, `port`, `transport`),
                KEY `ip` (`ip`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            ExternalAttackSurface::class,
            ExternalAttackSurface::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Recherche periodique des sous-domaines dans les journaux de transparence',
                'mode'    => CronTask::MODE_EXTERNAL,
                'state'   => ExternalAttackSurface::isEnabled() ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE,
            ]
        );
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::SERVICES);
        $migration->dropTable(self::HOSTS);
        $migration->dropTable(self::DOMAINS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [ExternalAttackSurface::class];
    }
}
