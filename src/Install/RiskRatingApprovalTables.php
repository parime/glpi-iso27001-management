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
 * Issue #885 : demandes de modification de cotation d'un risque et décisions de leurs valideurs.
 * Tables créées si absentes à chaque installation ou mise à jour (rejouable), supprimées à la
 * désinstallation avec les réglages.
 *
 * - Une demande garde la cotation avant et après (probabilité et impact, initial et résiduel ;
 *   valeur vide : non modifiée par la demande, ou résiduel « À évaluer »), les niveaux d'alors, le
 *   motif, son auteur, l'étape en cours et les groupes valideurs figés à la demande (un changement
 *   des réglages ne touche pas les demandes en cours).
 * - Une décision par étape franchie : qui, quand, validée ou refusée, motif, et le suppléant qui
 *   l'a prise pour le compte d'un valideur absent (issue #1361).
 */
final class RiskRatingApprovalTables implements FeatureTables
{
    public const REQUESTS = 'glpi_plugin_grcmanager_riskratingrequests';
    public const DECISIONS = 'glpi_plugin_grcmanager_riskratingdecisions';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::REQUESTS)) {
            $DB->doQuery("CREATE TABLE `" . self::REQUESTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_risks_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Risque concerne',
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite du risque a la demande',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de la demande',
                `status` varchar(16) NOT NULL DEFAULT 'pending' COMMENT 'pending approved rejected withdrawn cancelled',
                `current_step` tinyint NOT NULL DEFAULT 1 COMMENT 'Etape en attente, a partir de 1',
                `total_steps` tinyint NOT NULL DEFAULT 1 COMMENT 'Nombre d etapes a la demande',
                `step_groups` text COMMENT 'Groupes valideurs des etapes (JSON), figes a la demande',
                `changes` text COMMENT 'Champs modifies, valeurs avant et apres (JSON)',
                `levels` text COMMENT 'Niveaux initial et residuel avant et apres (JSON)',
                `comment` text COMMENT 'Motif de la modification',
                `date_decision` timestamp NULL DEFAULT NULL COMMENT 'Cloture de la demande',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_risks_id` (`plugin_grcmanager_risks_id`),
                KEY `entities_id` (`entities_id`),
                KEY `users_id` (`users_id`),
                KEY `status` (`status`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::DECISIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::DECISIONS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_riskratingrequests_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Demande',
                `step` tinyint NOT NULL DEFAULT 1 COMMENT 'Etape tranchee',
                `groups_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Groupe valideur de l etape',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Valideur',
                `decision` varchar(16) NOT NULL DEFAULT 'approved' COMMENT 'approved, rejected',
                `comment` text COMMENT 'Motif de la decision',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_riskratingrequests_id` (`plugin_grcmanager_riskratingrequests_id`),
                KEY `groups_id` (`groups_id`),
                KEY `users_id` (`users_id`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    /**
     * Issue #1361 : suppléant qui a tranché une étape pour le compte du titulaire absent (users_id),
     * 0 si le titulaire a tranché lui-même. Ajouté ici, installation neuve comme mise à jour, comme
     * pour les réponses aux approbations de politique et de DdA (DelegationTables).
     */
    public static function migrate(Migration $migration): void
    {
        global $DB;

        if ($DB->tableExists(self::DECISIONS) && !$DB->fieldExists(self::DECISIONS, 'users_id_substitute')) {
            $migration->addField(self::DECISIONS, 'users_id_substitute', 'fkey', ['after' => 'users_id']);
            $migration->addKey(self::DECISIONS, 'users_id_substitute');
            $migration->migrationOneTable(self::DECISIONS);
        }
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::DECISIONS);
        $migration->dropTable(self::REQUESTS);
        \GlpiPlugin\Grcmanager\Services\Risk\RatingApprovalSettings::uninstall();
    }

    public static function pluginClasses(): array
    {
        return [\GlpiPlugin\Grcmanager\RiskRatingRequest::class];
    }
}
