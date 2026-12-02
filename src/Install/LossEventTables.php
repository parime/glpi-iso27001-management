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
use Migration;

/**
 * Issue #1183 : base des événements de perte (pertes, quasi-accidents, gains). Table créée si
 * absente à chaque installation ou mise à jour (rejouable), supprimée à la désinstallation avec les
 * critères quantitatifs de la configuration.
 *
 * Une ligne par événement : sa nature, sa date, son montant (perte réelle, gain ; rien pour un
 * quasi-accident), le risque du registre concerné et, au choix, le ticket, le problème, le
 * changement ou l'incident de sécurité de GLPI qui le documente.
 *
 * Lot 2 : perte annuelle attendue enregistrée sur chaque risque (colonne annual_loss_expectancy,
 * vide sans perte sur trois ans) pour trier et filtrer le registre ; recalculée à chaque saisie
 * et chaque nuit (tâche automatique), les événements sortant peu à peu de la fenêtre.
 */
final class LossEventTables implements FeatureTables
{
    public const EVENTS = 'glpi_plugin_grcmanager_lossevents';
    public const RISKS = 'glpi_plugin_grcmanager_risks';
    public const ALE_FIELD = 'annual_loss_expectancy';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if ($DB->tableExists(self::EVENTS)) {
            return;
        }
        $DB->doQuery("CREATE TABLE `" . self::EVENTS . "` (
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `entities_id` int {$keySign} NOT NULL DEFAULT 0,
            `is_recursive` tinyint NOT NULL DEFAULT 0,
            `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Ce qui s est passe',
            `event_type` varchar(16) NOT NULL DEFAULT 'loss' COMMENT 'loss, near_miss, gain',
            `event_date` date DEFAULT NULL COMMENT 'Date de survenue',
            `amount` decimal(14,2) NOT NULL DEFAULT 0.00 COMMENT 'Perte reelle ou gain',
            `plugin_grcmanager_risks_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Risque concerne',
            `tickets_id` int {$keySign} NOT NULL DEFAULT 0,
            `problems_id` int {$keySign} NOT NULL DEFAULT 0,
            `changes_id` int {$keySign} NOT NULL DEFAULT 0,
            `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
            `description` text,
            `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de la saisie',
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `entities_id` (`entities_id`),
            KEY `is_recursive` (`is_recursive`),
            KEY `event_type` (`event_type`),
            KEY `event_date` (`event_date`),
            KEY `plugin_grcmanager_risks_id` (`plugin_grcmanager_risks_id`),
            KEY `tickets_id` (`tickets_id`),
            KEY `problems_id` (`problems_id`),
            KEY `changes_id` (`changes_id`),
            KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`),
            KEY `users_id` (`users_id`),
            KEY `date_creation` (`date_creation`),
            KEY `date_mod` (`date_mod`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        if ($DB->tableExists(self::RISKS) && !$DB->fieldExists(self::RISKS, self::ALE_FIELD)) {
            $migration->addField(self::RISKS, self::ALE_FIELD, 'decimal(14,2) DEFAULT NULL', [
                'nodefault' => true,
                'comment'   => 'Perte annuelle attendue sur trois ans, vide sans perte reelle',
            ]);
            $migration->addKey(self::RISKS, self::ALE_FIELD);
            $migration->migrationOneTable(self::RISKS);
            \GlpiPlugin\Grcmanager\LossEvent::refreshAnnualLossExpectancy();
        }
        CronTask::Register(
            \GlpiPlugin\Grcmanager\LossEvent::class,
            \GlpiPlugin\Grcmanager\LossEvent::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Recalcule la perte annuelle attendue des risques (fenetre de trois ans)',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );
    }

    public static function uninstall(Migration $migration): void
    {
        // La colonne annual_loss_expectancy part avec la table des risques (Installer::uninstall()).
        $migration->dropTable(self::EVENTS);
        \GlpiPlugin\Grcmanager\Services\Risk\LossCriteriaConfig::uninstall();
    }

    public static function pluginClasses(): array
    {
        return [\GlpiPlugin\Grcmanager\LossEvent::class];
    }
}
