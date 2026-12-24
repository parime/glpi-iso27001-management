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
 * Issue #1783 (lots 3 et 4) : qui voit une politique en bibliothèque, et qui l'a ouverte.
 *
 * - `confidentiality` : publique, interne ou restreinte. Interne par défaut, y compris pour les
 *   politiques existantes : la bibliothèque reste réservée aux destinataires de la diffusion.
 * - `log_consultations` : journal de consultation, désactivé par défaut.
 * - glpi_plugin_grcmanager_policyconsultations : qui a ouvert la politique, quand, et quelle
 *   version. Écrit seulement quand la case de la politique est cochée ; lu par les gestionnaires
 *   (onglet de la politique). Données personnelles : supprimées avec la politique et à la
 *   désinstallation.
 */
final class PolicyLibraryAccessTables implements FeatureTables
{
    public const CONSULTATIONS = 'glpi_plugin_grcmanager_policyconsultations';
    private const POLICIES = 'glpi_plugin_grcmanager_policies';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::CONSULTATIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::CONSULTATIONS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_policies_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `version` varchar(32) NOT NULL DEFAULT '',
                `date_consultation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_policies_id` (`plugin_grcmanager_policies_id`),
                KEY `users_id` (`users_id`),
                KEY `date_consultation` (`date_consultation`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::POLICIES)) {
            return;
        }
        $changed = false;
        if (!$DB->fieldExists(self::POLICIES, 'confidentiality')) {
            $migration->addField(self::POLICIES, 'confidentiality', "varchar(16) NOT NULL DEFAULT 'internal'", [
                'comment' => 'Classification : public, internal, restricted (issue 1783)',
            ]);
            $migration->addKey(self::POLICIES, 'confidentiality');
            $changed = true;
        }
        if (!$DB->fieldExists(self::POLICIES, 'log_consultations')) {
            $migration->addField(self::POLICIES, 'log_consultations', 'bool', [
                'value'   => 0,
                'comment' => 'Journal de consultation de Mes politiques (issue 1783)',
            ]);
            $changed = true;
        }
        if ($changed) {
            $migration->migrationOneTable(self::POLICIES);
        }
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::CONSULTATIONS);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [\GlpiPlugin\Grcmanager\PolicyConsultation::class];
    }
}
