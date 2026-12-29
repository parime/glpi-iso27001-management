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

use GlpiPlugin\Grcmanager\ServiceAgreement;
use GlpiPlugin\Grcmanager\ServiceReport;
use GlpiPlugin\Grcmanager\ServiceReview;
use Migration;

/**
 * Issue #1901 : tables des accords de service par client (ISO/IEC 20000-1).
 *
 * - accords : client (entité GLPI, fournisseur ou contact), interlocuteurs, contrat, période, fréquence
 *   des rapports et des revues, prochaines dates (calculées) ;
 * - éléments d'un accord : services couverts (applications de GLPI) et engagements (SLA de GLPI avec
 *   l'objectif convenu) ;
 * - rapports de service : période, analyse, chiffres figés (JSON) à l'émission ;
 * - revues de service : compte rendu figé à la clôture, et non-conformités qui en portent les actions.
 * is_recursive reste à 0 : un accord n'est jamais montré aux sous-entités, qui peuvent être d'autres
 * clients. Création rejouable (tables créées si absentes).
 */
final class ServiceAgreementTables implements FeatureTables
{
    public const AGREEMENTS = 'glpi_plugin_grcmanager_serviceagreements';
    public const ITEMS = 'glpi_plugin_grcmanager_serviceagreementitems';
    public const REPORTS = 'glpi_plugin_grcmanager_servicereports';
    public const REVIEWS = 'glpi_plugin_grcmanager_servicereviews';
    public const REVIEW_ACTIONS = 'glpi_plugin_grcmanager_servicereviewactions';

    private const AGREEMENT_FK = 'plugin_grcmanager_serviceagreements_id';
    private const REVIEW_FK = 'plugin_grcmanager_servicereviews_id';

    /** Colonnes communes de début et de fin. */
    private const HEAD = [
        'id'           => 'int %u NOT NULL AUTO_INCREMENT',
        'entities_id'  => 'int %u NOT NULL DEFAULT 0',
        'is_recursive' => "tinyint NOT NULL DEFAULT 0 COMMENT 'Toujours 0'",
        'name'         => "varchar(255) NOT NULL DEFAULT ''",
    ];
    private const TAIL = [
        'users_id'      => "int %u NOT NULL DEFAULT 0 COMMENT 'Saisi par'",
        'date_creation' => 'timestamp NULL DEFAULT NULL',
        'date_mod'      => 'timestamp NULL DEFAULT NULL',
    ];

    private const AGREEMENT_COLUMNS = [
        'status'            => "varchar(16) NOT NULL DEFAULT 'draft' COMMENT 'draft, active, ended'",
        'customer_type'     => "varchar(16) NOT NULL DEFAULT 'entity' COMMENT 'entity, supplier, contact'",
        'customer_items_id' => "int %u NOT NULL DEFAULT 0 COMMENT 'Fournisseur ou contact client'",
        'with_children'     => "tinyint NOT NULL DEFAULT 0 COMMENT 'Sous-entites du client comptees'",
        'customer_contacts' => "text COMMENT 'Interlocuteurs du client'",
        'users_id_owner'    => "int %u NOT NULL DEFAULT 0 COMMENT 'Responsable de l''accord'",
        'contracts_id'      => "int %u NOT NULL DEFAULT 0 COMMENT 'Contrat de GLPI'",
        'start_date'        => 'date DEFAULT NULL',
        'end_date'          => 'date DEFAULT NULL',
        'report_months'     => 'tinyint NOT NULL DEFAULT 3',
        'review_months'     => 'tinyint NOT NULL DEFAULT 12',
        'next_report_date'  => "date DEFAULT NULL COMMENT 'Calcule'",
        'next_review_date'  => "date DEFAULT NULL COMMENT 'Calcule'",
        'comment'           => "text COMMENT 'Contenu convenu, exclusions'",
    ];

    private const ITEM_COLUMNS = [
        'id'               => 'int %u NOT NULL AUTO_INCREMENT',
        self::AGREEMENT_FK => 'int %u NOT NULL DEFAULT 0',
        'itemtype'         => "varchar(100) NOT NULL DEFAULT '' COMMENT 'Appliance ou SLA'",
        'items_id'         => 'int %u NOT NULL DEFAULT 0',
        'target_rate'      => "decimal(5,2) DEFAULT NULL COMMENT 'Objectif convenu (%)'",
    ];

    private const REPORT_COLUMNS = [
        self::AGREEMENT_FK => 'int %u NOT NULL DEFAULT 0',
        'status'           => "varchar(16) NOT NULL DEFAULT 'draft' COMMENT 'draft, issued'",
        'period_start'     => 'date DEFAULT NULL',
        'period_end'       => 'date DEFAULT NULL',
        'comment'          => "text COMMENT 'Analyse et tendances'",
        'data'             => "longtext COMMENT 'Chiffres figes a l''emission (JSON)'",
        'date_issued'      => 'timestamp NULL DEFAULT NULL',
        'users_id_issuer'  => "int %u NOT NULL DEFAULT 0 COMMENT 'Emis par'",
    ];

    private const REVIEW_COLUMNS = [
        self::AGREEMENT_FK                    => 'int %u NOT NULL DEFAULT 0',
        'plugin_grcmanager_servicereports_id' => "int %u NOT NULL DEFAULT 0 COMMENT 'Rapport examine'",
        'status'                              => "varchar(16) NOT NULL DEFAULT 'planned' COMMENT 'planned, closed'",
        'review_date'                         => 'date DEFAULT NULL',
        'participants'                        => 'text',
        'performance'                         => "text COMMENT 'Performance et tendances'",
        'complaints'                          => "text COMMENT 'Satisfaction et reclamations'",
        'upcoming_changes'                    => "text COMMENT 'Changements a venir et besoins'",
        'conclusions'                         => "text COMMENT 'Constats et decisions'",
        'data'                                => "longtext COMMENT 'Actions figees a la cloture (JSON)'",
        'date_closed'                         => 'timestamp NULL DEFAULT NULL',
        'users_id_closer'                     => "int %u NOT NULL DEFAULT 0 COMMENT 'Cloturee par'",
    ];

    private const ACTION_COLUMNS = [
        'id'                 => 'int %u NOT NULL AUTO_INCREMENT',
        self::REVIEW_FK      => 'int %u NOT NULL DEFAULT 0',
        'nonconformities_id' => 'int %u NOT NULL DEFAULT 0',
    ];

    private const KEYS = [
        self::AGREEMENTS     => [
            'entities_id', 'is_recursive', 'status', 'customer_items_id', 'users_id_owner', 'contracts_id',
            'next_report_date', 'next_review_date', 'users_id', 'date_creation', 'date_mod',
        ],
        self::ITEMS          => [self::AGREEMENT_FK, 'items_id'],
        self::REPORTS        => [
            'entities_id', 'is_recursive', self::AGREEMENT_FK, 'status', 'period_end', 'users_id_issuer', 'users_id',
            'date_creation', 'date_mod',
        ],
        self::REVIEWS        => [
            'entities_id', 'is_recursive', self::AGREEMENT_FK, 'plugin_grcmanager_servicereports_id', 'status',
            'review_date', 'users_id_closer', 'users_id', 'date_creation', 'date_mod',
        ],
        self::REVIEW_ACTIONS => [self::REVIEW_FK, 'nonconformities_id'],
    ];

    /** @return array<string, array<string, string>> table => colonnes */
    private static function tables(): array
    {
        return [
            self::AGREEMENTS     => self::HEAD + self::AGREEMENT_COLUMNS + self::TAIL,
            self::ITEMS          => self::ITEM_COLUMNS,
            self::REPORTS        => self::HEAD + self::REPORT_COLUMNS + self::TAIL,
            self::REVIEWS        => self::HEAD + self::REVIEW_COLUMNS + self::TAIL,
            self::REVIEW_ACTIONS => self::ACTION_COLUMNS,
        ];
    }

    public static function install(string $keySign, string $charset, string $collation): void
    {
        foreach (self::tables() as $table => $columns) {
            SimpleTable::createTable($table, $columns, self::KEYS[$table], $keySign, $charset, $collation);
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        foreach (array_keys(self::tables()) as $table) {
            $migration->dropTable($table);
        }
    }

    public static function pluginClasses(): array
    {
        return [ServiceAgreement::class, ServiceReport::class, ServiceReview::class];
    }
}
