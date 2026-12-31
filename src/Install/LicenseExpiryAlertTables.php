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
use GlpiPlugin\Grcmanager\LicenseExpiryAlert;
use GlpiPlugin\Grcmanager\NotificationTargetLicenseExpiryAlert;
use Migration;

/**
 * Issue #2007 : alertes des licences logicielles arrivant à échéance (LicenseExpiryAlert), une ligne
 * par entité et par envoi, objet de la notification et mémoire des licences déjà signalées.
 *
 * Tâche automatique « licenseexpiry », quotidienne, enregistrée désactivée : l'interrupteur de la
 * configuration du plugin (onglet Parc) l'active. Table créée si absente (rejouable), supprimée avec
 * la notification et son modèle à la désinstallation. La notification est créée avec les autres
 * (NotificationTemplateDefaults, clé « license_expiring »).
 */
final class LicenseExpiryAlertTables implements FeatureTables
{
    public const ALERTS = 'glpi_plugin_grcmanager_licenseexpiryalerts';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::ALERTS)) {
            $DB->doQuery("CREATE TABLE `" . self::ALERTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite des licences signalees',
                `licences` mediumtext COMMENT 'Licences signalees et leur echeance (JSON)',
                `is_sent` tinyint NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            LicenseExpiryAlert::class,
            LicenseExpiryAlert::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Previent avant l echeance d une licence logicielle utilisee et non renouvelee',
                'mode'    => CronTask::MODE_EXTERNAL,
                'state'   => CronTask::STATE_DISABLE,
            ]
        );
    }

    public static function migrate(Migration $migration): void
    {
        // Rien : la table naît complète (install(), rejouée à chaque mise à jour).
    }

    public static function uninstall(Migration $migration): void
    {
        global $DB;

        $migration->dropTable(self::ALERTS);
        $classes = [
            'glpi_notifications'         => \Notification::class,
            'glpi_notificationtemplates' => \NotificationTemplate::class,
        ];
        foreach ($classes as $table => $class) {
            $item = new $class();
            foreach ($DB->request(['FROM' => $table, 'WHERE' => ['itemtype' => LicenseExpiryAlert::class]]) as $row) {
                $item->delete(['id' => $row['id']], true);
            }
        }
    }

    public static function pluginClasses(): array
    {
        return [LicenseExpiryAlert::class, NotificationTargetLicenseExpiryAlert::class];
    }
}
