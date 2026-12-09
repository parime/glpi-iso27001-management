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
 * Issue #1398 : abonnements à l'état des services (suite de #862). Une ligne par personne et par
 * service affiché (processus métier) ; l'entité du processus est gardée pour les nettoyages. Le
 * réglage « abonnements activés » (désactivé par défaut) est dans le bloc « État des services ».
 *
 * Désinstallation : table, réglage, puis notification « Changement d'état d'un service » et son
 * modèle, par les classes du cœur (leurs nettoyages suppriment cibles, liens et traductions).
 */
final class ServiceStatusSubscriptionTables implements FeatureTables
{
    public const SUBSCRIPTIONS = 'glpi_plugin_grcmanager_servicestatussubscriptions';

    /** Réglage : abonnements activés ('1') ou non (absent ou '0', par défaut). */
    public const CONFIG_KEYS = ['service_status_subscriptions'];

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if ($DB->tableExists(self::SUBSCRIPTIONS)) {
            return;
        }
        $processFk = ServiceStatusTables::PROCESS_FK;
        $DB->doQuery("CREATE TABLE `" . self::SUBSCRIPTIONS . "` (
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Personne abonnee',
            `{$processFk}` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Service affiche',
            `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite du processus metier',
            `date_creation` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unicity` (`users_id`, `{$processFk}`),
            KEY `{$processFk}` (`{$processFk}`),
            KEY `entities_id` (`entities_id`),
            KEY `date_creation` (`date_creation`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        global $DB;

        $migration->dropTable(self::SUBSCRIPTIONS);
        Config::deleteConfigurationValues('plugin:grcmanager', self::CONFIG_KEYS);
        $itemtype = \GlpiPlugin\Grcmanager\ServiceStatus::class;
        $notification = new \Notification();
        foreach ($DB->request(['FROM' => 'glpi_notifications', 'WHERE' => ['itemtype' => $itemtype]]) as $row) {
            $notification->delete(['id' => $row['id']], true);
        }
        $template = new \NotificationTemplate();
        foreach ($DB->request(['FROM' => 'glpi_notificationtemplates', 'WHERE' => ['itemtype' => $itemtype]]) as $row) {
            $template->delete(['id' => $row['id']], true);
        }
    }

    public static function pluginClasses(): array
    {
        return [
            \GlpiPlugin\Grcmanager\ServiceStatusSubscription::class,
            \GlpiPlugin\Grcmanager\NotificationTargetServiceStatus::class,
        ];
    }
}
