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

use GlpiPlugin\Grcmanager\CustomerFeedback;
use Migration;

/**
 * Issue #1507 (lot 6) : table des retours clients (ISO 9001, 9.1.2 satisfaction du client).
 *
 * Un retour par ligne : enquête de satisfaction (période, questionnaires envoyés, répondants, note
 * moyenne sur 5), réclamation, compliment ou suggestion ; client ou segment, date, ticket de GLPI
 * facultatif, analyse et actions décidées, date de réponse au client, statut, non-conformité liée.
 * Les enquêtes de satisfaction des tickets de GLPI ne sont pas recopiées : leurs indicateurs sont lus
 * dans glpi_ticketsatisfactions, et un résultat n'entre au registre que si l'utilisateur l'enregistre.
 * Création rejouable (table créée si absente).
 */
final class CustomerFeedbackTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_customerfeedbacks';

    /**
     * Colonnes de la table : nom => définition SQL (`%u` remplacé par l'attribut de signe des clés).
     * Décrites en tableau pour garder la requête de création courte et lisible.
     */
    private const COLUMNS = [
        'id'                 => 'int %u NOT NULL AUTO_INCREMENT',
        'entities_id'        => 'int %u NOT NULL DEFAULT 0',
        'is_recursive'       => 'tinyint NOT NULL DEFAULT 0',
        'name'               => "varchar(255) NOT NULL DEFAULT '' COMMENT 'Objet du retour'",
        'feedback_type'      => "varchar(16) NOT NULL DEFAULT 'complaint' COMMENT 'Type du retour'",
        'origin'             => "varchar(16) NOT NULL DEFAULT 'manual' COMMENT 'manual ou tickets'",
        'customer'           => "varchar(255) NOT NULL DEFAULT '' COMMENT 'Client ou segment'",
        'feedback_date'      => 'date DEFAULT NULL',
        'period_start'       => "date DEFAULT NULL COMMENT 'Debut de la periode (enquete)'",
        'surveys_sent'       => 'int %u NOT NULL DEFAULT 0',
        'respondents'        => 'int %u NOT NULL DEFAULT 0',
        'score'              => "decimal(4,2) DEFAULT NULL COMMENT 'Note moyenne sur 5'",
        'tickets_id'         => "int %u NOT NULL DEFAULT 0 COMMENT 'Ticket de GLPI'",
        'description'        => 'text',
        'analysis'           => "text COMMENT 'Analyse et actions decidees'",
        'users_id_owner'     => "int %u NOT NULL DEFAULT 0 COMMENT 'Responsable du suivi'",
        'response_date'      => "date DEFAULT NULL COMMENT 'Reponse au client'",
        'status'             => "varchar(16) NOT NULL DEFAULT 'new' COMMENT 'new, analysed, closed'",
        'nonconformities_id' => "int %u NOT NULL DEFAULT 0 COMMENT 'Non-conformite liee'",
        'users_id'           => "int %u NOT NULL DEFAULT 0 COMMENT 'Saisi par'",
        'date_creation'      => 'timestamp NULL DEFAULT NULL',
        'date_mod'           => 'timestamp NULL DEFAULT NULL',
    ];

    /** Colonnes indexées (une clé simple chacune). */
    private const KEYS = [
        'entities_id', 'is_recursive', 'feedback_type', 'origin', 'feedback_date', 'tickets_id',
        'users_id_owner', 'status', 'nonconformities_id', 'users_id', 'date_creation', 'date_mod',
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
        return [CustomerFeedback::class];
    }
}
