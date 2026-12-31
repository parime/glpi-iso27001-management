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
use GlpiPlugin\Grcmanager\PrivacyDeadlineReminder;
use Migration;

/**
 * Issue #2026 : dossiers de vie privée confiés à un groupe (celui du DPO par exemple).
 * - demandes de droits et violations de données : groupe chargé, dernier rappel d'échéance envoyé ;
 * - analyses d'impact : personne qui a signé l'avis du DPO, et titulaire si un remplaçant a signé ;
 * - tâche automatique horaire des échéances (une violation se notifie en 72 h).
 *
 * Appelée par Installer.php après la création des trois tables, qu'il gère lui-même : cette classe
 * n'est donc pas de celles que FeatureTablesRegistry découvre.
 */
final class PrivacyAssignmentColumns
{
    private const CASES = ['glpi_plugin_grcmanager_datasubjectrequests', 'glpi_plugin_grcmanager_databreaches'];
    private const DPIAS = 'glpi_plugin_grcmanager_dpias';

    public static function migrate(Migration $migration): void
    {
        global $DB;

        foreach (self::CASES as $table) {
            if (!$DB->fieldExists($table, 'groups_id', false)) {
                $migration->addField($table, 'groups_id', 'fkey', [
                    'after' => 'users_id', 'comment' => 'Groupe charge du dossier',
                ]);
                $migration->addKey($table, 'groups_id');
            }
            if (!$DB->fieldExists($table, 'reminder_key', false)) {
                $migration->addField($table, 'reminder_key', "varchar(40) NOT NULL DEFAULT ''", [
                    'comment' => 'Dernier rappel d echeance envoye (etat et date)',
                ]);
            }
        }
        if (!$DB->fieldExists(self::DPIAS, 'users_id_dpo_signer', false)) {
            $migration->addField(self::DPIAS, 'users_id_dpo_signer', 'fkey', [
                'after' => 'date_dpo_opinion', 'comment' => 'Personne qui a signe l avis du DPO',
            ]);
            $migration->addField(self::DPIAS, 'users_id_dpo_holder', 'fkey', [
                'after' => 'users_id_dpo_signer', 'comment' => 'Titulaire absent remplace, 0 : aucun',
            ]);
            $migration->addField(self::DPIAS, 'date_dpo_signature', 'timestamp NULL DEFAULT NULL', [
                'after' => 'users_id_dpo_holder',
            ]);
            $migration->addKey(self::DPIAS, 'users_id_dpo_signer');
            $migration->addKey(self::DPIAS, 'users_id_dpo_holder');
        }
        $migration->executeMigration();

        CronTask::Register(
            PrivacyDeadlineReminder::class,
            PrivacyDeadlineReminder::CRON_NAME,
            HOUR_TIMESTAMP,
            [
                'comment' => 'Rappelle les échéances des demandes de droits et des violations de données',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );
    }
}
