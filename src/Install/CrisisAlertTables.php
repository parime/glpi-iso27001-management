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
use CronTask;
use GlpiPlugin\Grcmanager\CrisisAlert;
use GlpiPlugin\Grcmanager\NotificationTargetCrisisAlert;
use Migration;

/**
 * Issue #1897 : alerte de crise avec accusé de réception (voir \GlpiPlugin\Grcmanager\CrisisAlert).
 *
 * - ALERTS : une alerte lancée depuis une cellule de crise, un exercice ou un plan de continuité.
 * - RECIPIENTS : personnes à appeler, par chaîne (titulaire puis suppléants) et niveau, et leur réponse.
 *   Aucun numéro de téléphone ni adresse n'y est copié.
 *
 * Tâche automatique « crisisalert », chaque minute, enregistrée désactivée : le réglage de la
 * configuration du plugin (onglet Risques et incidents) l'active. Désinstallation : tables, réglages,
 * notification et modèle. La notification est créée avec les autres (NotificationTemplateDefaults).
 */
final class CrisisAlertTables implements FeatureTables
{
    public const ALERTS = 'glpi_plugin_grcmanager_crisisalerts';
    public const RECIPIENTS = 'glpi_plugin_grcmanager_crisisalertrecipients';

    public const ALERT_FK = 'plugin_grcmanager_crisisalerts_id';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::ALERTS)) {
            $DB->doQuery("CREATE TABLE `" . self::ALERTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'Cellule de crise ou plan de continuite',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `subject` varchar(255) NOT NULL DEFAULT '',
                `message` mediumtext,
                `is_exercise` tinyint NOT NULL DEFAULT 0,
                `is_auto` tinyint NOT NULL DEFAULT 0 COMMENT 'Cascade poursuivie par la tache automatique',
                `delay_minutes` int NOT NULL DEFAULT 15 COMMENT 'Delai avant le suppleant',
                `status` varchar(16) NOT NULL DEFAULT 'running',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Personne qui a lance l alerte',
                `started_at` timestamp NULL DEFAULT NULL,
                `ended_at` timestamp NULL DEFAULT NULL,
                `end_reason` varchar(16) NOT NULL DEFAULT '' COMMENT 'manual, closed ou expired',
                `users_id_end` int {$keySign} NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `item` (`itemtype`, `items_id`),
                KEY `status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::RECIPIENTS)) {
            $DB->doQuery("CREATE TABLE `" . self::RECIPIENTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `" . self::ALERT_FK . "` int {$keySign} NOT NULL DEFAULT 0,
                `chain` int NOT NULL DEFAULT 0 COMMENT 'Titulaire et ses suppleants',
                `chain_label` varchar(255) NOT NULL DEFAULT '',
                `level` int NOT NULL DEFAULT 0 COMMENT '0 = titulaire, 1 et plus = suppleants',
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `state` varchar(16) NOT NULL DEFAULT 'pending',
                `has_email` tinyint NOT NULL DEFAULT 0 COMMENT 'Courriel prepare lors de l appel',
                `notified_at` timestamp NULL DEFAULT NULL,
                `answered_at` timestamp NULL DEFAULT NULL COMMENT 'Derniere reponse',
                `confirmed_at` timestamp NULL DEFAULT NULL COMMENT 'Premiere confirmation en vigueur',
                PRIMARY KEY (`id`),
                KEY `alert` (`" . self::ALERT_FK . "`, `chain`, `level`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            CrisisAlert::class,
            CrisisAlert::CRON_NAME,
            MINUTE_TIMESTAMP,
            [
                'comment' => 'Poursuit l appel en cascade des alertes de crise deja lancees',
                'mode'    => CronTask::MODE_EXTERNAL,
                'state'   => CronTask::STATE_DISABLE,
            ]
        );
    }

    public static function migrate(Migration $migration): void
    {
        // Rien : les tables naissent complètes (install(), rejouée à chaque mise à jour).
    }

    public static function uninstall(Migration $migration): void
    {
        global $DB;

        $migration->dropTable(self::RECIPIENTS);
        $migration->dropTable(self::ALERTS);
        Config::deleteConfigurationValues(CrisisAlert::CONFIG_CONTEXT, CrisisAlert::CONFIG_KEYS);
        $where = ['itemtype' => CrisisAlert::class];
        $notification = new \Notification();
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
        return [CrisisAlert::class, NotificationTargetCrisisAlert::class];
    }
}
