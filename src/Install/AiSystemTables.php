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
use GlpiPlugin\Grcmanager\AiSystem;
use Migration;

/**
 * Issue #621 : registre des systèmes d'IA utilisés ou fournis (règlement (UE) 2024/1689, ISO/IEC
 * 42001). Une ligne par système, dans une entité ; liens vers le fournisseur, le logiciel et
 * l'application de GLPI, le traitement du registre RGPD et le risque du registre. Table créée si
 * absente (rejouable), supprimée à la désinstallation avec la tâche de revue périodique.
 */
final class AiSystemTables implements FeatureTables
{
    public const SYSTEMS = 'glpi_plugin_grcmanager_aisystems';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::SYSTEMS)) {
            $DB->doQuery("CREATE TABLE `" . self::SYSTEMS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '',
                `org_role` varchar(16) NOT NULL DEFAULT 'deployer'
                    COMMENT 'Role de l organisation : deployer, provider, importer, distributor',
                `risk_category` varchar(16) NOT NULL DEFAULT ''
                    COMMENT 'prohibited, high, limited, minimal ; vide : non classe',
                `category_justification` text COMMENT 'Justification de la categorie',
                `status` varchar(16) NOT NULL DEFAULT 'evaluation' COMMENT 'evaluation, approved, refused',
                `purpose` text COMMENT 'Finalite et usage',
                `user_services` text COMMENT 'Services utilisateurs',
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Fournisseur du coeur',
                `softwares_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Logiciel du coeur',
                `appliances_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Application du coeur',
                `users_id_owner` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable du systeme',
                `plugin_grcmanager_processingactivities_id` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Traitement du registre RGPD',
                `data_description` text COMMENT 'Donnees utilisees',
                `max_data_level` varchar(8) NOT NULL DEFAULT ''
                    COMMENT 'Confidentialite maximale des donnees saisies : low, medium, high',
                `human_oversight` text COMMENT 'Mesures de controle humain',
                `plugin_grcmanager_risks_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Risque du registre',
                `review_months` int NOT NULL DEFAULT 12 COMMENT 'Cycle de revue en mois, 0 : aucun',
                `last_review_date` date DEFAULT NULL,
                `review_tickets_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Ticket de revue ouvert',
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `name` (`name`),
                KEY `org_role` (`org_role`),
                KEY `risk_category` (`risk_category`),
                KEY `status` (`status`),
                KEY `suppliers_id` (`suppliers_id`),
                KEY `softwares_id` (`softwares_id`),
                KEY `appliances_id` (`appliances_id`),
                KEY `users_id_owner` (`users_id_owner`),
                KEY `plugin_grcmanager_processingactivities_id` (`plugin_grcmanager_processingactivities_id`),
                KEY `plugin_grcmanager_risks_id` (`plugin_grcmanager_risks_id`),
                KEY `review_tickets_id` (`review_tickets_id`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            AiSystem::class,
            AiSystem::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Ouvre un ticket de revue des systemes d IA a l echeance de leur revue',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::SYSTEMS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [AiSystem::class];
    }
}
