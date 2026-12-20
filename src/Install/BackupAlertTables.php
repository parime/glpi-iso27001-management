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
use GlpiPlugin\Grcmanager\BackupAlert;
use GlpiPlugin\Grcmanager\NotificationTargetBackupAlert;
use Migration;

/**
 * Issue #1637 : alerte quand une sauvegarde attendue n'arrive pas (voir \GlpiPlugin\Grcmanager\BackupAlert).
 *
 * - ALERTS : alertes envoyées (une par entité et par passage), avec les actifs signalés ; historique
 *   conservé un an, objet de la notification « Expected backup missing ».
 * - STATES : retards déjà signalés, un par actif, avec la dernière sauvegarde réussie connue lors du
 *   signalement ; la ligne disparaît quand le retard se résout (anti-répétition).
 *
 * Tâche automatique « backupalert », toutes les heures, enregistrée désactivée : l'interrupteur de la
 * configuration du plugin (onglet Parc) l'active. Tables créées si absentes (rejouable), supprimées
 * avec la notification et son modèle à la désinstallation. La notification est créée avec les autres
 * (NotificationTemplateDefaults, clé « backup_overdue »).
 */
final class BackupAlertTables implements FeatureTables
{
    public const ALERTS = 'glpi_plugin_grcmanager_backupalerts';

    public const STATES = 'glpi_plugin_grcmanager_backupalertstates';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::ALERTS)) {
            $DB->doQuery("CREATE TABLE `" . self::ALERTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite des actifs signales',
                `assets` mediumtext COMMENT 'Actifs signales (JSON)',
                `total` int NOT NULL DEFAULT 0 COMMENT 'Actifs en retard dans l entite, deja signales compris',
                `is_sent` tinyint NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::STATES)) {
            $DB->doQuery("CREATE TABLE `" . self::STATES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `last_success` timestamp NULL DEFAULT NULL COMMENT 'Derniere reussite connue au signalement',
                `gap` varchar(32) NOT NULL DEFAULT '' COMMENT 'no_backup ou frequency',
                `date_alerted` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `item` (`itemtype`, `items_id`),
                KEY `entities_id` (`entities_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            BackupAlert::class,
            BackupAlert::CRON_NAME,
            HOUR_TIMESTAMP,
            [
                'comment' => 'Previent quand une sauvegarde attendue (profil de sauvegarde) n est pas arrivee',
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
        global $DB;

        $migration->dropTable(self::ALERTS);
        $migration->dropTable(self::STATES);
        $notification = new \Notification();
        $where = ['itemtype' => BackupAlert::class];
        foreach ($DB->request(['FROM' => 'glpi_notifications', 'WHERE' => $where]) as $row) {
            $notification->delete(['id' => $row['id']], true);
        }
        $template = new \NotificationTemplate();
        foreach ($DB->request(['FROM' => 'glpi_notificationtemplates', 'WHERE' => $where]) as $row) {
            $template->delete(['id' => $row['id']], true);
        }
    }

    public static function pluginClasses(): array
    {
        return [BackupAlert::class, NotificationTargetBackupAlert::class];
    }
}
