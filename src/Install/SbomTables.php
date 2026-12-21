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

use GlpiPlugin\Grcmanager\Services\Sbom\SbomParser;
use GlpiPlugin\Grcmanager\Services\Sbom\VexRules;
use Migration;

/**
 * Issue #869 : nomenclatures logicielles (SBOM) des applications développées ou fournies par
 * l'organisation (applications du cœur, comme le développement sécurisé), par version, et
 * déclarations VEX sur leurs vulnérabilités.
 *
 * - sboms : un import (CycloneDX ou SPDX en JSON) pour une application et une version ;
 * - sbomcomponents : composants lus dans le fichier (nom, version, purl, CPE, licences) ;
 * - sbomvulnerabilities : vulnérabilités citées par le fichier lui-même (CycloneDX) ;
 * - vexstatements : déclarations VEX (saisies ou importées), par application, version et vulnérabilité.
 *
 * Issue #1443 : une nomenclature ou une déclaration appartient soit à une application
 * (appliances_id), soit à un fournisseur GLPI (suppliers_id) ; voir migrate().
 */
final class SbomTables implements FeatureTables
{
    public const SBOMS = 'glpi_plugin_grcmanager_sboms';
    public const COMPONENTS = 'glpi_plugin_grcmanager_sbomcomponents';
    public const VULNERABILITIES = 'glpi_plugin_grcmanager_sbomvulnerabilities';
    public const VEX = 'glpi_plugin_grcmanager_vexstatements';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::SBOMS)) {
            $DB->doQuery("CREATE TABLE `" . self::SBOMS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `appliances_id` int {$keySign} NOT NULL DEFAULT 0,
                `product_version` varchar(100) NOT NULL DEFAULT '',
                `format` varchar(16) NOT NULL DEFAULT '' COMMENT 'cyclonedx ou spdx',
                `spec_version` varchar(32) NOT NULL DEFAULT '',
                `document_name` varchar(255) NOT NULL DEFAULT '',
                `file_name` varchar(255) NOT NULL DEFAULT '',
                `components` int NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `appliances_id` (`appliances_id`),
                KEY `product_version` (`product_version`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::COMPONENTS)) {
            $DB->doQuery("CREATE TABLE `" . self::COMPONENTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_sboms_id` int {$keySign} NOT NULL DEFAULT 0,
                `bom_ref` varchar(255) NOT NULL DEFAULT '',
                `name` varchar(255) NOT NULL DEFAULT '',
                `version` varchar(100) NOT NULL DEFAULT '',
                `type` varchar(32) NOT NULL DEFAULT '',
                `purl` varchar(512) NOT NULL DEFAULT '',
                `cpe` varchar(512) NOT NULL DEFAULT '',
                `supplier` varchar(255) NOT NULL DEFAULT '',
                `licenses` varchar(255) NOT NULL DEFAULT '',
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_sboms_id` (`plugin_grcmanager_sboms_id`),
                KEY `name` (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::VULNERABILITIES)) {
            $DB->doQuery("CREATE TABLE `" . self::VULNERABILITIES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_sboms_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_sbomcomponents_id` int {$keySign} NOT NULL DEFAULT 0,
                `vulnerability_id` varchar(64) NOT NULL DEFAULT '',
                `cvss` decimal(3,1) DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_sboms_id` (`plugin_grcmanager_sboms_id`),
                KEY `vulnerability_id` (`vulnerability_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::VEX)) {
            $DB->doQuery("CREATE TABLE `" . self::VEX . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `appliances_id` int {$keySign} NOT NULL DEFAULT 0,
                `product_version` varchar(100) NOT NULL DEFAULT '' COMMENT 'Vide : toutes les versions',
                `vulnerability_id` varchar(64) NOT NULL DEFAULT '',
                `component` varchar(512) NOT NULL DEFAULT '' COMMENT 'bom-ref, purl ou nom ; vide : le produit',
                `status` varchar(32) NOT NULL DEFAULT '' COMMENT 'not_affected, affected, fixed, under_investigation',
                `justification` varchar(64) NOT NULL DEFAULT '',
                `detail` text,
                `source` varchar(16) NOT NULL DEFAULT 'manual' COMMENT 'manual, cyclonedx ou openvex',
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `appliances_id` (`appliances_id`),
                KEY `vulnerability_id` (`vulnerability_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    /**
     * Issue #1443 : nomenclatures et VEX reçus d'un fournisseur GLPI (et non d'une application
     * développée), rapprochées d'un logiciel du parc. Rejouable : chaque colonne n'est ajoutée que
     * si elle manque.
     *
     * - sboms : fournisseur, produit décrit (nom, purl, CPE, clé d'identité pour la réimportation),
     *   logiciel et version du parc retenus, état et méthode du rapprochement ;
     * - vexstatements : fournisseur et produit visé (clé d'identité, vide : tous ses produits).
     */
    public static function migrate(Migration $migration): void
    {
        global $DB;

        if ($DB->tableExists(self::SBOMS)) {
            $fields = [
                'suppliers_id'        => ['fkey', ['after' => 'appliances_id']],
                'product_key'         => ["varchar(255) NOT NULL DEFAULT ''", [
                    'after' => 'product_version', 'comment' => 'purl sans version ou nom normalise',
                ]],
                'product_name'        => ["varchar(255) NOT NULL DEFAULT ''", ['after' => 'product_key']],
                'product_purl'        => ["varchar(512) NOT NULL DEFAULT ''", ['after' => 'product_name']],
                'product_cpe'         => ["varchar(512) NOT NULL DEFAULT ''", ['after' => 'product_purl']],
                'softwares_id'        => ['fkey', ['after' => 'product_cpe']],
                'softwareversions_id' => ['fkey', ['after' => 'softwares_id']],
                'match_status'        => ["varchar(16) NOT NULL DEFAULT ''", [
                    'after' => 'softwareversions_id', 'comment' => 'matched, ambiguous, not_found ou manual',
                ]],
                'match_method'        => ["varchar(16) NOT NULL DEFAULT ''", [
                    'after' => 'match_status', 'comment' => 'cpe, purl ou name',
                ]],
            ];
            foreach ($fields as $name => [$type, $options]) {
                if (!$DB->fieldExists(self::SBOMS, $name)) {
                    $migration->addField(self::SBOMS, $name, $type, $options);
                }
            }
            foreach (['suppliers_id', 'softwares_id'] as $key) {
                $migration->addKey(self::SBOMS, $key);
            }
            $migration->migrationOneTable(self::SBOMS);
        }

        if ($DB->tableExists(self::VEX)) {
            if (!$DB->fieldExists(self::VEX, 'suppliers_id')) {
                $migration->addField(self::VEX, 'suppliers_id', 'fkey', ['after' => 'appliances_id']);
            }
            if (!$DB->fieldExists(self::VEX, 'product_key')) {
                $migration->addField(self::VEX, 'product_key', "varchar(255) NOT NULL DEFAULT ''", [
                    'after' => 'product_version', 'comment' => 'Fournisseur : produit vise, vide pour tous',
                ]);
            }
            // Issue #1679 : origine de la déclaration et date du document, pour qu'un réimport de
            // nomenclature n'écrase plus un VEX reçu à part.
            if (!$DB->fieldExists(self::VEX, 'origin')) {
                $migration->addField(self::VEX, 'origin', "varchar(8) NOT NULL DEFAULT ''", [
                    'after' => 'source', 'comment' => 'sbom, vex ou manual',
                ]);
            }
            if (!$DB->fieldExists(self::VEX, 'document_date')) {
                $migration->addField(self::VEX, 'document_date', 'timestamp', [
                    'after' => 'origin', 'null' => true, 'comment' => 'Date du document, UTC',
                ]);
            }
            $migration->addKey(self::VEX, 'suppliers_id');
            $migration->migrationOneTable(self::VEX);
            // Déclarations déjà enregistrées : origine déduite du format (OpenVEX et CSAF ne viennent que
            // d'un import VEX ; CycloneDX est compté comme analyse de nomenclature). Rejouable : seules
            // les lignes sans origine sont touchées.
            foreach (
                [
                    VexRules::ORIGIN_MANUAL => [VexRules::SOURCE_MANUAL],
                    VexRules::ORIGIN_VEX    => [SbomParser::FORMAT_OPENVEX, SbomParser::FORMAT_CSAF],
                ] as $origin => $sources
            ) {
                $DB->update(self::VEX, ['origin' => $origin], ['origin' => '', 'source' => $sources]);
            }
            $DB->update(self::VEX, ['origin' => VexRules::ORIGIN_SBOM], ['origin' => '']);
        }
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::SBOMS);
        $migration->dropTable(self::COMPONENTS);
        $migration->dropTable(self::VULNERABILITIES);
        $migration->dropTable(self::VEX);
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [];
    }
}
