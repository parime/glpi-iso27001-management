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
 * Prise de connaissance des politiques : le public est suivi pendant la campagne.
 *
 * `date_left` (ligne d'une campagne) : la personne est sortie du public sans avoir confirmé. Elle
 * n'est plus attendue ni relancée ; sa ligne est conservée. NULL pour les lignes existantes : la
 * tâche quotidienne des relances les met à jour.
 *
 * La colonne disparaît avec sa table à la désinstallation (Installer.php).
 */
final class PolicyAudienceTables implements FeatureTables
{
    public const DATE_LEFT = 'date_left';
    private const LINES = 'glpi_plugin_grcmanager_policycampaigns_users';

    public static function install(string $keySign, string $charset, string $collation): void
    {
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::LINES) || $DB->fieldExists(self::LINES, self::DATE_LEFT)) {
            return;
        }
        $migration->addField(self::LINES, self::DATE_LEFT, 'timestamp', [
            'null'    => true,
            'comment' => 'Sortie du public avant toute confirmation',
        ]);
        $migration->migrationOneTable(self::LINES);
    }

    public static function uninstall(Migration $migration): void
    {
        // Colonne de glpi_plugin_grcmanager_policycampaigns_users, supprimée avec la table par Installer.php.
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [];
    }
}
