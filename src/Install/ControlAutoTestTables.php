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
use GlpiPlugin\Grcmanager\ControlAutoTest;
use Migration;

/**
 * Issue #1440 : tests automatiques des mesures de l'Annexe A.
 *
 * - glpi_plugin_grcmanager_controlautotests : règle d'une mesure (indicateur lu, condition d'échec,
 *   dernier résultat, début de l'échec en cours, état de la notification, ticket et non-conformité
 *   ouverts sur clic) ;
 * - glpi_plugin_grcmanager_controlautotestresults : historique des relevés, un par test et par jour,
 *   avec la condition appliquée ce jour-là (preuve de surveillance, clause 9.1 et A.5.36) ;
 * - tâche automatique quotidienne « controlautotest ».
 *
 * Créées si absentes à chaque installation ou mise à jour, supprimées à la désinstallation.
 */
final class ControlAutoTestTables implements FeatureTables
{
    public const TESTS = 'glpi_plugin_grcmanager_controlautotests';
    public const RESULTS = 'glpi_plugin_grcmanager_controlautotestresults';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::TESTS)) {
            $DB->doQuery("CREATE TABLE `" . self::TESTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_controls_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Mesure testee',
                `plugin_grcmanager_riskindicators_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Indicateur lu',
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Ce que le test verifie',
                `fail_level` varchar(16) NOT NULL DEFAULT 'red' COMMENT 'red, orange, threshold',
                `threshold` decimal(20,4) NULL DEFAULT NULL COMMENT 'Seuil propre (fail_level threshold)',
                `is_active` tinyint NOT NULL DEFAULT 1,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Personne qui a cree le test',
                `last_result` varchar(16) NOT NULL DEFAULT '' COMMENT 'passed, failed, not_measured',
                `last_value` decimal(20,4) NULL DEFAULT NULL,
                `last_check_date` date NULL DEFAULT NULL,
                `failing_since` date NULL DEFAULT NULL COMMENT 'Debut de l echec en cours',
                `notified_level` tinyint NOT NULL DEFAULT 0 COMMENT '0 personne, 1 responsable, 2 RSSI',
                `tickets_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Ticket cree sur clic',
                `plugin_grcmanager_nonconformities_id` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Non-conformite ouverte sur clic',
                `documents_id_evidence` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Dernier historique archive en preuve',
                `evidence_hash` varchar(64) NOT NULL DEFAULT '' COMMENT 'Empreinte de l historique archive',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_controls_id` (`plugin_grcmanager_controls_id`),
                KEY `plugin_grcmanager_riskindicators_id` (`plugin_grcmanager_riskindicators_id`),
                KEY `is_active` (`is_active`),
                KEY `last_result` (`last_result`),
                KEY `users_id` (`users_id`),
                KEY `tickets_id` (`tickets_id`),
                KEY `plugin_grcmanager_nonconformities_id` (`plugin_grcmanager_nonconformities_id`),
                KEY `documents_id_evidence` (`documents_id_evidence`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::RESULTS)) {
            $DB->doQuery("CREATE TABLE `" . self::RESULTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_controlautotests_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_controls_id` int {$keySign} NOT NULL DEFAULT 0,
                `check_date` date NOT NULL COMMENT 'Jour du releve (un par test et par jour)',
                `result` varchar(16) NOT NULL DEFAULT '' COMMENT 'passed, failed, not_measured',
                `value` decimal(20,4) NULL DEFAULT NULL COMMENT 'Valeur lue',
                `value_date` date NULL DEFAULT NULL COMMENT 'Date de la valeur de l indicateur',
                `kri_status` varchar(16) NOT NULL DEFAULT '' COMMENT 'Statut de l indicateur pour la valeur',
                `fail_level` varchar(16) NOT NULL DEFAULT '' COMMENT 'Condition appliquee ce jour-la',
                `threshold` decimal(20,4) NULL DEFAULT NULL COMMENT 'Seuil applique ce jour-la',
                `is_automatic` tinyint NOT NULL DEFAULT 0 COMMENT '1 : tache automatique',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Personne qui a lance le releve',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_controlautotests_id`, `check_date`),
                KEY `plugin_grcmanager_controls_id` (`plugin_grcmanager_controls_id`),
                KEY `check_date` (`check_date`),
                KEY `result` (`result`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            ControlAutoTest::class,
            ControlAutoTest::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Releve chaque jour les tests automatiques des mesures et previent en cas d echec',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );
    }

    /** Issue #2012 : historique archivé en preuve de la mesure. */
    public static function migrate(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::TESTS) || $DB->fieldExists(self::TESTS, 'documents_id_evidence')) {
            return;
        }
        $keySign = \DBConnection::getDefaultPrimaryKeySignOption();
        $migration->addField(self::TESTS, 'documents_id_evidence', "int {$keySign} NOT NULL DEFAULT 0", [
            'after'   => 'plugin_grcmanager_nonconformities_id',
            'comment' => 'Dernier historique archive en preuve',
        ]);
        $migration->addField(self::TESTS, 'evidence_hash', "varchar(64) NOT NULL DEFAULT ''", [
            'after'   => 'documents_id_evidence',
            'comment' => 'Empreinte de l historique archive',
        ]);
        $migration->addKey(self::TESTS, 'documents_id_evidence');
        $migration->migrationOneTable(self::TESTS);
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::RESULTS);
        $migration->dropTable(self::TESTS);
    }

    public static function pluginClasses(): array
    {
        return [ControlAutoTest::class];
    }
}
