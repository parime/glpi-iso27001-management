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
use GlpiPlugin\Grcmanager\ConnectorAlert;
use GlpiPlugin\Grcmanager\NotificationTargetConnectorAlert;
use Migration;

/**
 * Pannes des connecteurs déjà signalées (voir \GlpiPlugin\Grcmanager\ConnectorAlert), une ligne par connecteur.
 *
 * Tâche automatique « connectoralert », toutes les 15 minutes, enregistrée désactivée : elle suit l'interrupteur
 * de l'onglet Connecteurs. Table créée si absente (rejouable), supprimée avec les notifications et leurs modèles à
 * la désinstallation. Les notifications sont créées avec les autres (NotificationTemplateDefaults).
 */
final class ConnectorAlertTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_connectoralerts';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite du connecteur',
                `source_key` varchar(64) NOT NULL DEFAULT '' COMMENT 'Cle de ConnectorHealth',
                `source_group` varchar(32) NOT NULL DEFAULT '',
                `name` varchar(255) NOT NULL DEFAULT '',
                `is_failing` tinyint NOT NULL DEFAULT 0 COMMENT 'Panne signalee, pas encore finie',
                `reasons` text COMMENT 'Raisons au moment du message',
                `date_failure` timestamp NULL DEFAULT NULL,
                `date_success` timestamp NULL DEFAULT NULL COMMENT 'Derniere lecture reussie connue',
                `date_recovery` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `source_key` (`source_key`),
                KEY `entities_id` (`entities_id`),
                KEY `name` (`name`),
                KEY `is_failing` (`is_failing`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::register(ConnectorAlert::class, ConnectorAlert::CRON_NAME, 15 * MINUTE_TIMESTAMP, [
            'comment' => 'Previent une fois quand la lecture automatique d un connecteur echoue',
            'mode'    => CronTask::MODE_EXTERNAL,
            'state'   => CronTask::STATE_DISABLE,
        ]);
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        global $DB;

        $migration->dropTable(self::TABLE);
        foreach (
            [
                'glpi_notifications'         => new \Notification(),
                'glpi_notificationtemplates' => new \NotificationTemplate(),
            ] as $table => $item
        ) {
            foreach ($DB->request(['FROM' => $table, 'WHERE' => ['itemtype' => ConnectorAlert::class]]) as $row) {
                $item->delete(['id' => $row['id']], true);
            }
        }
    }

    public static function pluginClasses(): array
    {
        return [ConnectorAlert::class, NotificationTargetConnectorAlert::class];
    }
}
