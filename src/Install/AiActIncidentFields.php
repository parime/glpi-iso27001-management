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
 * Issue #1888 : champs « incident grave (AI Act) » de l'incident de sécurité. Ajoutés s'ils manquent
 * (rejouable), appelés par Installer juste après la création de la table des incidents, que les
 * FeatureTables précèdent. Supprimés avec la table à la désinstallation.
 */
final class AiActIncidentFields
{
    public const INCIDENTS = 'glpi_plugin_grcmanager_securityincidents';

    public static function install(Migration $migration, string $keySign): void
    {
        global $DB;

        $timestamp = 'timestamp NULL DEFAULT NULL';
        $columns = [
            'ai_act_case'                 => "varchar(16) NOT NULL DEFAULT ''",
            'ai_act_role'                 => "varchar(16) NOT NULL DEFAULT ''",
            'ai_act_annex'                => "varchar(8) NOT NULL DEFAULT 'annex3'",
            'ai_act_provider_unreachable' => 'tinyint NOT NULL DEFAULT 0',
            'plugin_grcmanager_aisystems_id' => "int {$keySign} NOT NULL DEFAULT 0",
            'ai_act_report_at'            => $timestamp,
            'ai_act_complete_report_at'   => $timestamp,
            'ai_act_inform_provider_at'   => $timestamp,
            'ai_act_inform_authority_at'  => $timestamp,
        ];
        foreach ($columns as $field => $definition) {
            if (!$DB->fieldExists(self::INCIDENTS, $field, false)) {
                $migration->addField(self::INCIDENTS, $field, $definition);
            }
        }
        $migration->addKey(self::INCIDENTS, 'plugin_grcmanager_aisystems_id');
        // Colonnes ajoutées tout de suite : la suite de l'installation relit la table.
        $migration->migrationOneTable(self::INCIDENTS);
    }
}
