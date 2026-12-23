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

use GlpiPlugin\Grcmanager\WorkIncident;
use Migration;

/**
 * Issue #1508 (lot 2) : table des accidents du travail, incidents et presque-accidents (ISO 45001,
 * 10.2). Un événement par ligne : type, date, unité de travail et lieu de GLPI, risque du registre
 * lié, faits, mesures immédiates, analyse des causes, actions décidées, jours d'arrêt (accident avec
 * arrêt), référence de la déclaration, responsable, statut, non-conformité liée. Aucune donnée de
 * santé : ni nom de victime, ni nature de lésion, ni diagnostic. Création rejouable.
 */
final class WorkIncidentTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_workincidents';

    /**
     * Colonnes de la table : nom => définition SQL (`%u` remplacé par l'attribut de signe des clés).
     */
    private const COLUMNS = [
        'id'                                     => 'int %u NOT NULL AUTO_INCREMENT',
        'entities_id'                            => 'int %u NOT NULL DEFAULT 0',
        'is_recursive'                           => 'tinyint NOT NULL DEFAULT 0',
        'name'                                   => "varchar(255) NOT NULL DEFAULT '' COMMENT 'Evenement'",
        'event_type'                             => "varchar(16) NOT NULL DEFAULT 'near_miss' COMMENT 'Type'",
        'event_date'                             => 'date DEFAULT NULL',
        'work_unit'                              => "varchar(255) NOT NULL DEFAULT '' COMMENT 'Unite de travail'",
        'locations_id'                           => "int %u NOT NULL DEFAULT 0 COMMENT 'Lieu de GLPI'",
        'plugin_grcmanager_occupationalrisks_id' => "int %u NOT NULL DEFAULT 0 COMMENT 'Risque du registre'",
        'description'                            => "text COMMENT 'Faits, sans donnee de sante'",
        'immediate_actions'                      => "text COMMENT 'Mesures immediates'",
        'analysis'                               => "text COMMENT 'Analyse des causes'",
        'actions'                                => "text COMMENT 'Actions decidees'",
        'lost_days'                              => 'int %u NOT NULL DEFAULT 0',
        'declaration_reference'                  => "varchar(255) NOT NULL DEFAULT '' COMMENT 'Declaration'",
        'users_id_owner'                         => "int %u NOT NULL DEFAULT 0 COMMENT 'Responsable du suivi'",
        'status'                                 => "varchar(16) NOT NULL DEFAULT 'reported' COMMENT 'Statut'",
        'nonconformities_id'                     => "int %u NOT NULL DEFAULT 0 COMMENT 'Non-conformite liee'",
        'users_id'                               => "int %u NOT NULL DEFAULT 0 COMMENT 'Saisi par'",
        'date_creation'                          => 'timestamp NULL DEFAULT NULL',
        'date_mod'                               => 'timestamp NULL DEFAULT NULL',
    ];

    /** Colonnes indexées (une clé simple chacune). */
    private const KEYS = [
        'entities_id', 'is_recursive', 'event_type', 'event_date', 'locations_id',
        'plugin_grcmanager_occupationalrisks_id', 'users_id_owner', 'status', 'nonconformities_id', 'users_id',
        'date_creation', 'date_mod',
    ];

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if ($DB->tableExists(self::TABLE)) {
            return;
        }
        $lines = [];
        foreach (self::COLUMNS as $column => $definition) {
            $lines[] = '`' . $column . '` ' . str_replace('%u', $keySign, $definition);
        }
        $lines[] = 'PRIMARY KEY (`id`)';
        foreach (self::KEYS as $key) {
            $lines[] = 'KEY `' . $key . '` (`' . $key . '`)';
        }
        $DB->doQuery('CREATE TABLE `' . self::TABLE . "` (\n    " . implode(",\n    ", $lines)
            . "\n) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::TABLE);
    }

    public static function pluginClasses(): array
    {
        return [WorkIncident::class];
    }
}
