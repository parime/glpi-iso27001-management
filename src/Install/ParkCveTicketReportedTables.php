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
 * Issue #1266 : CVE déjà signalées sur le ticket d'un logiciel (à sa création ou par un suivi),
 * pour qu'une nouvelle CVE au-delà des seuils donne un suivi. La table des tickets est créée par
 * Installer::install() avant les fonctionnalités découvertes : seule une colonne s'y ajoute ici
 * (rejouable), et elle part avec la table à la désinstallation. NULL pour les tickets d'avant :
 * la liste est posée au passage suivant, sans suivi.
 */
final class ParkCveTicketReportedTables implements FeatureTables
{
    public const TICKETS = 'glpi_plugin_grcmanager_parkcvetickets';

    public static function install(string $keySign, string $charset, string $collation): void
    {
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::TICKETS) || $DB->fieldExists(self::TICKETS, 'reported_cves')) {
            return;
        }
        $migration->addField(self::TICKETS, 'reported_cves', 'mediumtext', [
            'null'    => true,
            'after'   => 'resolved_notified',
            'comment' => 'JSON - CVE deja signalees sur le ticket',
        ]);
        $migration->migrationOneTable(self::TICKETS);
    }

    public static function uninstall(Migration $migration): void
    {
        // La colonne disparaît avec la table des tickets (Installer::uninstall()).
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
