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
 * Issues #1338 et #1339 (partie de #1292) : sources qui réduisent les faux positifs des
 * vulnérabilités du parc.
 * - distrofixes : correctifs Debian et Ubuntu lus au format OSV, une ligne par CVE, écosystème
 *   (« Debian:12 ») et paquet source ; distrofixchecks : dernière lecture par CVE et distribution ;
 * - parkcvedismissals : CVE écartées pour une version installée, avec la raison (distribution,
 *   version corrigée) affichée à l'écran ;
 * - cverecords : produits des enregistrements CVE (CNA, CISA-ADP) des logiciels de la liste fixe,
 *   pour les CVE sans plage de versions dans NVD ;
 * - colonne `origin` de la table des CVE du parc (créée par Installer::install(), qui la porte
 *   déjà pour une installation neuve ; ajoutée ici à une installation plus ancienne) : « nvd » ou
 *   « cna ». Ajoutée ici (rejouable), elle part avec la table à la désinstallation ;
 * - vendorversions (issue #1350) : version de référence publiée par l'éditeur (Chrome, Edge), par
 *   plateforme, avec sa date de publication (début du délai de déploiement, issue #1351).
 */
final class ParkCveSourcesTables implements FeatureTables
{
    public const PARK_CVES = 'glpi_plugin_grcmanager_parkcves';

    public const DISTRO_FIXES = 'glpi_plugin_grcmanager_distrofixes';

    public const DISTRO_CHECKS = 'glpi_plugin_grcmanager_distrofixchecks';

    public const DISMISSALS = 'glpi_plugin_grcmanager_parkcvedismissals';

    public const CVE_RECORDS = 'glpi_plugin_grcmanager_cverecords';

    public const VENDOR_VERSIONS = 'glpi_plugin_grcmanager_vendorversions';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::DISTRO_FIXES)) {
            $DB->doQuery("CREATE TABLE `" . self::DISTRO_FIXES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `cve_id` varchar(20) NOT NULL DEFAULT '',
                `ecosystem` varchar(40) NOT NULL DEFAULT '' COMMENT 'Ecosysteme OSV, par exemple Debian:12',
                `package` varchar(100) NOT NULL DEFAULT '' COMMENT 'Paquet source',
                `fixed_version` varchar(100) NOT NULL DEFAULT '' COMMENT 'Version corrigee, vide si aucune',
                `affected` mediumtext COMMENT 'JSON - plages, versions et paquets binaires',
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`cve_id`, `ecosystem`, `package`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::DISTRO_CHECKS)) {
            $DB->doQuery("CREATE TABLE `" . self::DISTRO_CHECKS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `cve_id` varchar(20) NOT NULL DEFAULT '',
                `distro` varchar(16) NOT NULL DEFAULT '' COMMENT 'debian ou ubuntu',
                `status` varchar(16) NOT NULL DEFAULT '' COMMENT 'ok, none (aucun enregistrement) ou error',
                `checked_at` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`cve_id`, `distro`),
                KEY `checked_at` (`checked_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::DISMISSALS)) {
            $DB->doQuery("CREATE TABLE `" . self::DISMISSALS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_canonicalproducts_id` int {$keySign} NOT NULL DEFAULT 0,
                `version` varchar(100) NOT NULL DEFAULT '',
                `cve_id` varchar(20) NOT NULL DEFAULT '',
                `origin` varchar(8) NOT NULL DEFAULT 'nvd' COMMENT 'nvd ou cna',
                `reasons` text COMMENT 'JSON - distribution, version, paquet et version corrigee',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_canonicalproducts_id`, `version`, `cve_id`),
                KEY `cve_id` (`cve_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::CVE_RECORDS)) {
            $DB->doQuery("CREATE TABLE `" . self::CVE_RECORDS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `cve_id` varchar(20) NOT NULL DEFAULT '',
                `product_key` varchar(32) NOT NULL DEFAULT '' COMMENT 'Logiciel de la liste fixe',
                `status` varchar(16) NOT NULL DEFAULT '' COMMENT 'ok, none (pas de produit utile) ou error',
                `products` mediumtext COMMENT 'JSON - produits retenus du CNA et de CISA-ADP',
                `fetched_at` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`cve_id`, `product_key`),
                KEY `product_key` (`product_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::VENDOR_VERSIONS)) {
            $DB->doQuery("CREATE TABLE `" . self::VENDOR_VERSIONS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `product` varchar(16) NOT NULL DEFAULT '' COMMENT 'chrome ou edge',
                `platform` varchar(16) NOT NULL DEFAULT '' COMMENT 'windows, mac ou linux',
                `version` varchar(40) NOT NULL DEFAULT '',
                `released_at` date DEFAULT NULL COMMENT 'Publication de la version par l editeur',
                `fetched_at` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`product`, `platform`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::PARK_CVES) || $DB->fieldExists(self::PARK_CVES, 'origin')) {
            return;
        }
        $migration->addField(self::PARK_CVES, 'origin', 'string', [
            'value'   => 'nvd',
            'after'   => 'cve_id',
            'comment' => 'nvd ou cna (enregistrement CVE)',
        ]);
        $migration->migrationOneTable(self::PARK_CVES);
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::DISTRO_FIXES);
        $migration->dropTable(self::DISTRO_CHECKS);
        $migration->dropTable(self::DISMISSALS);
        $migration->dropTable(self::CVE_RECORDS);
        $migration->dropTable(self::VENDOR_VERSIONS);
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
