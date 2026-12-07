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
use GlpiPlugin\Grcmanager\SupplierPosture;
use Migration;

/**
 * Issue #875 : posture externe passive des fournisseurs GLPI. Un domaine par fournisseur, avec le
 * résultat de la dernière lecture (DNS publics, certificat du port 443, expiration RDAP). Créée si
 * absente (rejouable), supprimée à la désinstallation. La tâche automatique de revue périodique est
 * enregistrée désactivée : elle suit l'interrupteur de l'onglet Connecteurs (désactivé par défaut).
 */
final class SupplierPostureTables implements FeatureTables
{
    public const POSTURES = 'glpi_plugin_grcmanager_supplierpostures';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::POSTURES)) {
            $DB->doQuery("CREATE TABLE `" . self::POSTURES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite du fournisseur',
                `domain` varchar(253) NOT NULL DEFAULT '',
                `last_check` timestamp NULL DEFAULT NULL,
                `result` mediumtext NULL COMMENT 'Derniere lecture passive (JSON)',
                `worst` varchar(16) NOT NULL DEFAULT '' COMMENT 'Gravite la plus forte de la derniere lecture',
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `suppliers_id` (`suppliers_id`),
                KEY `entities_id` (`entities_id`),
                KEY `last_check` (`last_check`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            SupplierPosture::class,
            SupplierPosture::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Revue periodique de la posture externe passive des fournisseurs',
                'mode'    => CronTask::MODE_EXTERNAL,
                'state'   => SupplierPosture::isEnabled() ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE,
            ]
        );
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::POSTURES);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [SupplierPosture::class];
    }
}
