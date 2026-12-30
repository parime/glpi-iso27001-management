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

use Migration;

/**
 * Issue #836 : dernière lecture de l'outil de supervision (Zabbix, ou OpManager depuis l'issue #1254 ;
 * photographie, lecture seule) : hôtes, problèmes de la
 * période et disponibilité des services (SLA). Une lecture complète remplace la précédente dans
 * l'entité des lectures ; les liens créés dans GLPI (incident ou ticket proposé depuis un problème,
 * processus métier d'un service) sont gardés d'une lecture à l'autre. Aucun jeton n'y est stocké.
 * Créées si absentes (rejouable), supprimées à la désinstallation.
 */
final class ZabbixTables implements FeatureTables
{
    public const HOSTS = 'glpi_plugin_grcmanager_zabbixhosts';
    public const PROBLEMS = 'glpi_plugin_grcmanager_zabbixproblems';
    public const SERVICES = 'glpi_plugin_grcmanager_zabbixservices';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::HOSTS)) {
            $DB->doQuery("CREATE TABLE `" . self::HOSTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite des lectures',
                `is_recursive` tinyint NOT NULL DEFAULT 1,
                `source` varchar(32) NOT NULL DEFAULT 'zabbix' COMMENT 'Outil lu : zabbix, opmanager',
                `hostid` varchar(255) NOT NULL DEFAULT '' COMMENT 'Identifiant dans l outil',
                `host` varchar(255) NOT NULL DEFAULT '' COMMENT 'Nom technique',
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Nom visible',
                `ips` text COMMENT 'Adresses IP des interfaces, separees par des virgules',
                `dns` text COMMENT 'Noms DNS des interfaces, separes par des virgules',
                `serial` varchar(255) NOT NULL DEFAULT '' COMMENT 'Numero de serie de l inventaire Zabbix',
                `is_monitored` tinyint NOT NULL DEFAULT 0,
                `availability` varchar(64) NOT NULL DEFAULT '' COMMENT 'Etat des interfaces (0, 1, 2)',
                `measured_availability` decimal(8,4) DEFAULT NULL COMMENT 'Disponibilite mesuree par l outil, %',
                `availability_method` varchar(16) NOT NULL DEFAULT '' COMMENT 'Mesure : icmp, agent, tool',
                `availability_seconds` int NOT NULL DEFAULT 0 COMMENT 'Duree mesuree, secondes',
                `is_pending` tinyint NOT NULL DEFAULT 0 COMMENT 'Pas encore controle par l outil',
                `is_in_maintenance` tinyint NOT NULL DEFAULT 0 COMMENT 'Maintenance en cours dans l outil',
                `maintenance_from` timestamp NULL DEFAULT NULL COMMENT 'Maintenance en cours ou prochaine',
                `maintenance_until` timestamp NULL DEFAULT NULL COMMENT 'Fin de cette maintenance',
                `date_import` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `hostid` (`hostid`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::PROBLEMS)) {
            $DB->doQuery("CREATE TABLE `" . self::PROBLEMS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 1,
                `source` varchar(32) NOT NULL DEFAULT 'zabbix' COMMENT 'Outil lu : zabbix, opmanager',
                `eventid` varchar(255) NOT NULL DEFAULT '' COMMENT 'Evenement ou alarme du probleme',
                `hostid` varchar(255) NOT NULL DEFAULT '',
                `name` varchar(255) NOT NULL DEFAULT '',
                `severity` tinyint NOT NULL DEFAULT 0 COMMENT '0 a 5, gravite Zabbix',
                `date_problem` timestamp NULL DEFAULT NULL,
                `date_recovery` timestamp NULL DEFAULT NULL,
                `is_open` tinyint NOT NULL DEFAULT 0,
                `is_acknowledged` tinyint NOT NULL DEFAULT 0,
                `capacity` varchar(16) NOT NULL DEFAULT '' COMMENT 'storage, memory, cpu ou vide',
                `problem_code` varchar(255) NOT NULL DEFAULT '' COMMENT 'Code du probleme (recurrence)',
                `is_in_maintenance` tinyint NOT NULL DEFAULT 0 COMMENT 'Maintenance en cours dans l outil',
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Incident cree sur clic',
                `tickets_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Ticket cree sur clic',
                `date_import` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `eventid` (`eventid`),
                KEY `hostid` (`hostid`),
                KEY `severity` (`severity`),
                KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`),
                KEY `tickets_id` (`tickets_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::SERVICES)) {
            $DB->doQuery("CREATE TABLE `" . self::SERVICES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 1,
                `source` varchar(32) NOT NULL DEFAULT 'zabbix' COMMENT 'Outil lu : zabbix, opmanager',
                `slaid` varchar(255) NOT NULL DEFAULT '',
                `sla_name` varchar(255) NOT NULL DEFAULT '',
                `slo` decimal(8,4) DEFAULT NULL COMMENT 'Objectif en %',
                `serviceid` varchar(255) NOT NULL DEFAULT '',
                `service_name` varchar(255) NOT NULL DEFAULT '',
                `sli` decimal(8,4) DEFAULT NULL COMMENT 'Disponibilite de la periode en cours, %',
                `sli_previous` decimal(8,4) DEFAULT NULL COMMENT 'Disponibilite de la periode precedente, %',
                `downtime` int NOT NULL DEFAULT 0 COMMENT 'Secondes d arret de la periode en cours',
                `period_from` timestamp NULL DEFAULT NULL,
                `period_to` timestamp NULL DEFAULT NULL,
                `plugin_grcmanager_businessprocesses_id` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Processus metier choisi dans GLPI',
                `date_import` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `serviceid` (`serviceid`),
                KEY `plugin_grcmanager_businessprocesses_id` (`plugin_grcmanager_businessprocesses_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::HOSTS);
        $migration->dropTable(self::PROBLEMS);
        $migration->dropTable(self::SERVICES);
    }

    /** Identifiants de chaque table, passés de varchar(32) à varchar(255) (issue #1254). */
    private const IDENTIFIERS = [
        self::HOSTS    => ['hostid' => 'Identifiant dans l outil'],
        self::PROBLEMS => ['eventid' => 'Evenement ou alarme du probleme', 'hostid' => ''],
        self::SERVICES => ['slaid' => '', 'serviceid' => ''],
    ];

    /**
     * Issue #1254 : colonne « source » (outil lu) et identifiants en varchar(255) (OpManager désigne
     * un équipement par son nom, souvent un nom DNS). Rejouable : rien n'est fait sur une table déjà
     * à jour ; les lignes existantes viennent de Zabbix.
     */
    public static function migrate(Migration $migration): void
    {
        global $DB;

        foreach (self::IDENTIFIERS as $table => $fields) {
            if (!$DB->tableExists($table) || $DB->fieldExists($table, 'source')) {
                continue;
            }
            $migration->addField($table, 'source', "varchar(32) NOT NULL DEFAULT 'zabbix'", [
                'comment' => 'Outil lu : zabbix, opmanager',
                'after'   => 'is_recursive',
            ]);
            // Commentaires identiques à ceux d'une installation neuve.
            foreach ($fields as $field => $comment) {
                $migration->changeField(
                    $table,
                    $field,
                    $field,
                    "varchar(255) NOT NULL DEFAULT ''",
                    $comment !== '' ? ['comment' => $comment] : []
                );
            }
            $migration->migrationOneTable($table);
        }

        // Issue #1281 : code du problème (OpManager : alarmcode), pour repérer la même alarme qui
        // revient sur un appareil. Rejouable.
        if ($DB->tableExists(self::PROBLEMS) && !$DB->fieldExists(self::PROBLEMS, 'problem_code')) {
            $migration->addField(self::PROBLEMS, 'problem_code', "varchar(255) NOT NULL DEFAULT ''", [
                'comment' => 'Code du probleme (recurrence)',
                'after'   => 'capacity',
            ]);
            $migration->migrationOneTable(self::PROBLEMS);
        }

        // Issue #945 : disponibilité de chaque hôte mesurée par l'outil (ping ICMP ou de l'agent
        // dans Zabbix). Mêmes définitions et commentaires qu'une installation neuve. Rejouable.
        if ($DB->tableExists(self::HOSTS) && !$DB->fieldExists(self::HOSTS, 'measured_availability')) {
            foreach (self::AVAILABILITY_FIELDS as $field => [$type, $comment, $after]) {
                $migration->addField(self::HOSTS, $field, $type, ['comment' => $comment, 'after' => $after]);
            }
            $migration->migrationOneTable(self::HOSTS);
        }

        // Issue #1969 : hôte pas encore contrôlé et maintenances (Centreon). Mêmes définitions qu'une
        // installation neuve ; les lignes existantes gardent « non ». Rejouable.
        foreach (self::MAINTENANCE_FIELDS as $table => $fields) {
            if (!$DB->tableExists($table) || $DB->fieldExists($table, 'is_in_maintenance')) {
                continue;
            }
            foreach ($fields as $field => [$type, $comment, $after]) {
                $migration->addField($table, $field, $type, ['comment' => $comment, 'after' => $after]);
            }
            $migration->migrationOneTable($table);
        }
    }

    /** Issue #1969 : colonnes de l'attente et des maintenances (type, commentaire, colonne précédente). */
    private const MAINTENANCE_FIELDS = [
        self::HOSTS    => [
            'is_pending'        => [
                'tinyint NOT NULL DEFAULT 0', 'Pas encore controle par l outil', 'availability_seconds',
            ],
            'is_in_maintenance' => ['tinyint NOT NULL DEFAULT 0', 'Maintenance en cours dans l outil', 'is_pending'],
            'maintenance_from'  => [
                'timestamp NULL DEFAULT NULL', 'Maintenance en cours ou prochaine', 'is_in_maintenance',
            ],
            'maintenance_until' => ['timestamp NULL DEFAULT NULL', 'Fin de cette maintenance', 'maintenance_from'],
        ],
        self::PROBLEMS => [
            'is_in_maintenance' => ['tinyint NOT NULL DEFAULT 0', 'Maintenance en cours dans l outil', 'problem_code'],
        ],
    ];

    /** Issue #945 : colonnes de la disponibilité mesurée (type, commentaire, colonne précédente). */
    private const AVAILABILITY_FIELDS = [
        'measured_availability' => [
            'decimal(8,4) DEFAULT NULL', 'Disponibilite mesuree par l outil, %', 'availability',
        ],
        'availability_method'   => [
            "varchar(16) NOT NULL DEFAULT ''", 'Mesure : icmp, agent, tool', 'measured_availability',
        ],
        'availability_seconds'  => ['int NOT NULL DEFAULT 0', 'Duree mesuree, secondes', 'availability_method'],
    ];

    public static function pluginClasses(): array
    {
        return [];
    }
}
