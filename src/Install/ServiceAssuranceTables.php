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

use GlpiPlugin\Grcmanager\ServiceAssurance;
use Migration;

/**
 * Issue #1900 : disponibilité et capacité des services (ISO/IEC 20000-1). Un service est une application
 * de GLPI (Appliance) : pas de second registre, et l'entité est toujours celle de l'application.
 *
 * - une ligne au plus par application : objectif, calendrier de service, responsable, revue du plan ;
 * - ses arrêts, planifiés ou non ;
 * - ses mois confirmés, avec les chiffres et l'objectif figés à la confirmation ;
 * - les ressources de son plan de capacité et leurs mesures datées (une par jour au plus).
 */
final class ServiceAssuranceTables implements FeatureTables
{
    public const SERVICES = 'glpi_plugin_grcmanager_serviceassurances';
    public const OUTAGES = 'glpi_plugin_grcmanager_serviceoutages';
    public const MONTHS = 'glpi_plugin_grcmanager_servicemonths';
    public const CAPACITIES = 'glpi_plugin_grcmanager_servicecapacities';
    public const MEASURES = 'glpi_plugin_grcmanager_servicecapacitymeasures';

    public const CAPACITY_FK = 'plugin_grcmanager_servicecapacities_id';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $suffix = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        if (!$DB->tableExists(self::SERVICES)) {
            $DB->doQuery("CREATE TABLE `" . self::SERVICES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `appliances_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Application GLPI : le service',
                `target` decimal(6,3) DEFAULT NULL COMMENT 'Objectif de disponibilite, % ; NULL : aucun',
                `calendars_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Heures de service ; 0 : en continu',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable du service',
                `comment` text COMMENT 'Methode de mesure et remarques',
                `demand` text COMMENT 'Demande attendue et moyens a prevoir',
                `review_months` int NOT NULL DEFAULT 12 COMMENT 'Delai entre deux revues du plan de capacite',
                `date_review` date DEFAULT NULL COMMENT 'Derniere revue du plan de capacite',
                `users_id_review` int {$keySign} NOT NULL DEFAULT 0,
                `review_comment` text COMMENT 'Conclusion de la derniere revue',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `appliances_id` (`appliances_id`),
                KEY `calendars_id` (`calendars_id`),
                KEY `users_id` (`users_id`),
                KEY `users_id_review` (`users_id_review`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::OUTAGES)) {
            $DB->doQuery("CREATE TABLE `" . self::OUTAGES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `appliances_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_begin` timestamp NULL DEFAULT NULL,
                `date_end` timestamp NULL DEFAULT NULL COMMENT 'NULL : arret en cours',
                `is_planned` tinyint NOT NULL DEFAULT 0 COMMENT 'Arret planifie, exclu du temps de service',
                `comment` text COMMENT 'Cause ou motif',
                `tickets_id` int {$keySign} NOT NULL DEFAULT 0,
                `changes_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de la saisie',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `appliances_id` (`appliances_id`),
                KEY `date_begin` (`date_begin`),
                KEY `date_end` (`date_end`),
                KEY `tickets_id` (`tickets_id`),
                KEY `changes_id` (`changes_id`),
                KEY `users_id` (`users_id`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::MONTHS)) {
            $DB->doQuery("CREATE TABLE `" . self::MONTHS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `appliances_id` int {$keySign} NOT NULL DEFAULT 0,
                `month` varchar(7) NOT NULL DEFAULT '' COMMENT 'AAAA-MM',
                `source` varchar(16) NOT NULL DEFAULT 'outages' COMMENT 'outages : journal des arrets, entered : releve',
                `rate` decimal(6,3) DEFAULT NULL COMMENT 'Disponibilite, % ; NULL : aucune heure de service',
                `target` decimal(6,3) DEFAULT NULL COMMENT 'Objectif au moment de la confirmation',
                `service_seconds` int NOT NULL DEFAULT 0,
                `planned_seconds` int NOT NULL DEFAULT 0,
                `down_seconds` int NOT NULL DEFAULT 0,
                `comment` varchar(255) NOT NULL DEFAULT '' COMMENT 'Outil et rapport du taux releve',
                `is_stale` tinyint NOT NULL DEFAULT 0 COMMENT 'Arrets changes depuis la confirmation',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Qui a confirme le mois',
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`appliances_id`, `month`),
                KEY `month` (`month`),
                KEY `users_id` (`users_id`),
                KEY `date_mod` (`date_mod`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::CAPACITIES)) {
            $DB->doQuery("CREATE TABLE `" . self::CAPACITIES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `appliances_id` int {$keySign} NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '',
                `kind` varchar(16) NOT NULL DEFAULT 'other' COMMENT 'Voir ServiceCapacityRules::KINDS',
                `unit` varchar(32) NOT NULL DEFAULT '',
                `capacity` decimal(15,3) NOT NULL DEFAULT 0 COMMENT 'Capacite disponible',
                `threshold` int NOT NULL DEFAULT 80 COMMENT 'Seuil d alerte, %',
                `softwarelicenses_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Licence GLPI lue sur demande',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable de l action',
                `action` text COMMENT 'Action prevue',
                `action_date` date DEFAULT NULL,
                `changes_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `appliances_id` (`appliances_id`),
                KEY `name` (`name`),
                KEY `softwarelicenses_id` (`softwarelicenses_id`),
                KEY `users_id` (`users_id`),
                KEY `changes_id` (`changes_id`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::MEASURES)) {
            $DB->doQuery("CREATE TABLE `" . self::MEASURES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `" . self::CAPACITY_FK . "` int {$keySign} NOT NULL DEFAULT 0,
                `date_measure` date DEFAULT NULL,
                `used` decimal(15,3) NOT NULL DEFAULT 0,
                `capacity` decimal(15,3) NOT NULL DEFAULT 0 COMMENT 'Capacite disponible ce jour-la',
                `is_automatic` tinyint NOT NULL DEFAULT 0 COMMENT 'Lue dans les licences de GLPI',
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`" . self::CAPACITY_FK . "`, `date_measure`),
                KEY `users_id` (`users_id`),
                KEY `date_creation` (`date_creation`)
            ) {$suffix}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        foreach ([self::MEASURES, self::CAPACITIES, self::MONTHS, self::OUTAGES, self::SERVICES] as $table) {
            $migration->dropTable($table);
        }
    }

    public static function pluginClasses(): array
    {
        return [ServiceAssurance::class];
    }
}
