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
 * Issue #832 : paramètres VPN d'un flux de la matrice des flux (une ligne au plus par flux) :
 * population et authentification d'un VPN d'accès à distance, paramètres cryptographiques des
 * tunnels. Aucune clé ni aucun secret n'est jamais stocké : seulement les noms des algorithmes et
 * des méthodes. Créée si absente (rejouable), supprimée à la désinstallation ; la ligne d'un flux
 * est supprimée avec lui (NetworkFlow::cleanDBonPurge()).
 */
final class NetworkFlowVpnTables implements FeatureTables
{
    public const VPNS = 'glpi_plugin_grcmanager_networkflowvpns';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::VPNS)) {
            $DB->doQuery("CREATE TABLE `" . self::VPNS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_networkflows_id` int {$keySign} NOT NULL DEFAULT 0,
                `technology` varchar(16) NOT NULL DEFAULT '' COMMENT 'Voir NetworkFlowVpnRules::TECHNOLOGIES',
                `groups_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Population d un VPN d acces a distance',
                `auth_method` varchar(32) NOT NULL DEFAULT '' COMMENT 'psk, certificate, login, certificate_login',
                `has_mfa` tinyint NOT NULL DEFAULT 0,
                `ike_version` varchar(32) NOT NULL DEFAULT '' COMMENT 'ikev2, ikev1_main, ikev1_aggressive',
                `encryption` varchar(255) NOT NULL DEFAULT '' COMMENT 'Cles separees par des virgules',
                `integrity` varchar(255) NOT NULL DEFAULT '' COMMENT 'Cles separees par des virgules',
                `dh_groups` varchar(255) NOT NULL DEFAULT '' COMMENT 'Groupes DH, phase 1 et PFS',
                `pfs` varchar(8) NOT NULL DEFAULT '' COMMENT 'yes, no ou vide (inconnu)',
                `lifetime_phase1` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Secondes, 0 : inconnue',
                `lifetime_phase2` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Secondes, 0 : inconnue',
                `tls_versions` varchar(255) NOT NULL DEFAULT '' COMMENT 'Cles separees par des virgules',
                `tls_ciphers` varchar(255) NOT NULL DEFAULT '' COMMENT 'Suites de chiffrement, texte libre',
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `plugin_grcmanager_networkflows_id` (`plugin_grcmanager_networkflows_id`),
                KEY `groups_id` (`groups_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::VPNS);
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
