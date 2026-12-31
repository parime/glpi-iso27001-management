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
 * Issue #862 : état des services (« météo des services ») affiché aux utilisateurs pendant une panne.
 * - états : un par service affiché (processus métier), avec son message court, le Problème GLPI et
 *   l'incident de sécurité liés ; pas de ligne = service opérationnel ;
 * - historique : chaque changement d'état (avant, après, message, auteur, date), avec
 *   is_automatic = 1 quand le service est repassé seul en Opérationnel à la résolution du
 *   Problème lié (lot 3, ajouté par migrate() aux installations existantes).
 * Créées si absentes (rejouable), supprimées à la désinstallation avec les réglages.
 */
final class ServiceStatusTables implements FeatureTables
{
    public const STATUSES = 'glpi_plugin_grcmanager_servicestatuses';
    public const HISTORY = 'glpi_plugin_grcmanager_servicestatushistories';
    public const PROCESS_FK = 'plugin_grcmanager_businessprocesses_id';
    public const STATUS_FK = 'plugin_grcmanager_servicestatuses_id';

    /** Réglages (configuration du plugin, onglet Risques et incidents). */
    public const CONFIG_KEYS = [
        'service_status_enabled',
        'service_status_processes',
        // Lot 3 : retour automatique en Opérationnel quand le Problème lié est résolu.
        'service_status_auto_operational',
        // Message affiché quand un service repasse en Opérationnel.
        'service_status_back_message',
    ];

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $suffix = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        $processFk = self::PROCESS_FK;
        $statusFk = self::STATUS_FK;
        if (!$DB->tableExists(self::STATUSES)) {
            $DB->doQuery("CREATE TABLE `" . self::STATUSES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite du processus metier',
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `{$processFk}` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Service affiche',
                `status` varchar(16) NOT NULL DEFAULT 'operational'
                    COMMENT 'operational, degraded, outage, maintenance',
                `message` varchar(255) NOT NULL DEFAULT '' COMMENT 'Message court montre aux utilisateurs',
                `problems_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Probleme GLPI lie',
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Incident de securite (crise) lie',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur du dernier changement d etat',
                `date_status` timestamp NULL DEFAULT NULL COMMENT 'Date du dernier changement d etat',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `{$processFk}` (`{$processFk}`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `status` (`status`),
                KEY `problems_id` (`problems_id`),
                KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`),
                KEY `users_id` (`users_id`),
                KEY `date_status` (`date_status`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::HISTORY)) {
            $DB->doQuery("CREATE TABLE `" . self::HISTORY . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `{$statusFk}` int {$keySign} NOT NULL DEFAULT 0,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `status_before` varchar(16) NOT NULL DEFAULT '',
                `status` varchar(16) NOT NULL DEFAULT '',
                `message` varchar(255) NOT NULL DEFAULT '',
                `problems_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_automatic` tinyint NOT NULL DEFAULT 0 COMMENT 'Retour automatique a la resolution du Probleme',
                `date_change` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `{$statusFk}` (`{$statusFk}`),
                KEY `entities_id` (`entities_id`),
                KEY `problems_id` (`problems_id`),
                KEY `users_id` (`users_id`),
                KEY `date_change` (`date_change`)
            ) {$suffix}");
        }
    }

    /**
     * Lot 3 : colonne is_automatic ajoutée à l'historique créé par le lot 1.
     */
    public static function migrate(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::HISTORY) || $DB->fieldExists(self::HISTORY, 'is_automatic')) {
            return;
        }
        $migration->addField(self::HISTORY, 'is_automatic', 'tinyint NOT NULL DEFAULT 0', [
            'comment' => 'Retour automatique a la resolution du Probleme',
            'after'   => 'users_id',
        ]);
        $migration->migrationOneTable(self::HISTORY);
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::STATUSES);
        $migration->dropTable(self::HISTORY);
        Config::deleteConfigurationValues('plugin:grcmanager', self::CONFIG_KEYS);
    }

    public static function pluginClasses(): array
    {
        return [\GlpiPlugin\Grcmanager\ServiceStatus::class];
    }
}
