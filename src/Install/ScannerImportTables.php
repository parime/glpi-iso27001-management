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
 * Issue #543 : imports des rapports de scanners de vulnérabilités (Greenbone / OpenVAS d'abord) et
 * constats, un par outil, hôte, port et test (finding_key) dans l'entité de l'import : rejouer un
 * rapport, ou importer l'analyse suivante, met à jour le constat au lieu d'en créer un autre. Un
 * même rapport (report_uuid) n'a qu'une ligne d'import par entité. Le fichier n'est pas conservé.
 *
 * Issue #841 : formats du commerce (Nessus, Qualys, InsightVM). Suivi d'un import à l'autre : constats
 * apparus (ou réapparus) et persistants comptés par import, à côté des corrigés ; origine du score
 * de chaque constat (CVSS v3, v2, niveau de l'outil ou inconnu).
 *
 * Issue #1439 : tests d'intrusion et analyses applicatives (ZAP, Nuclei, Nmap, Burp, CSV générique,
 * saisie manuelle) : adresse et confiance de chaque constat, contre-test daté (date, résultat,
 * commentaire, auteur) qui clôt un constat corrigé.
 *
 * Issue #2012 : historique de tous les contre-tests (table à part, le constat garde le dernier), faux
 * positif motivé, dérogation qui porte l'acceptation du risque et non-conformité ouverte sur clic.
 *
 * Issue #2017 : test d'intrusion du calendrier de conformité auquel un rapport est rattaché.
 *
 * Tables créées si absentes (rejouable), supprimées à la désinstallation. Aucune autre table n'est
 * modifiée.
 */
final class ScannerImportTables implements FeatureTables
{
    public const IMPORTS = 'glpi_plugin_grcmanager_scannerimports';

    public const FINDINGS = 'glpi_plugin_grcmanager_scannerfindings';

    public const RETESTS = 'glpi_plugin_grcmanager_scannerfindingretests';

    public const FK = 'plugin_grcmanager_scannerimports_id';

    /** Test d'intrusion du calendrier de conformité (ComplianceEvent), issue #2017. */
    public const EVENT_FK = 'plugin_grcmanager_complianceevents_id';

    public const FINDING_FK = 'plugin_grcmanager_scannerfindings_id';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::IMPORTS)) {
            $DB->doQuery("CREATE TABLE `" . self::IMPORTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite active lors de l import',
                `scanner` varchar(32) NOT NULL DEFAULT '',
                `report_uuid` varchar(64) NOT NULL DEFAULT '' COMMENT 'Identifiant du rapport chez l outil',
                `task_name` varchar(255) NOT NULL DEFAULT '',
                `scan_start` timestamp NULL DEFAULT NULL,
                `scan_end` timestamp NULL DEFAULT NULL,
                `host_count` int NOT NULL DEFAULT 0,
                `unmatched_count` int NOT NULL DEFAULT 0 COMMENT 'Hotes sans ordinateur GLPI',
                `finding_count` int NOT NULL DEFAULT 0,
                `critical_count` int NOT NULL DEFAULT 0,
                `high_count` int NOT NULL DEFAULT 0,
                `medium_count` int NOT NULL DEFAULT 0,
                `low_count` int NOT NULL DEFAULT 0,
                `resolved_count` int NOT NULL DEFAULT 0 COMMENT 'Constats absents de cette analyse',
                `new_count` int NOT NULL DEFAULT 0,
                `persistent_count` int NOT NULL DEFAULT 0,
                `file_name` varchar(255) NOT NULL DEFAULT '',
                `file_sha256` char(64) NOT NULL DEFAULT '',
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_import` timestamp NULL DEFAULT NULL,
                `" . self::EVENT_FK . "` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Test d intrusion rattache',
                PRIMARY KEY (`id`),
                UNIQUE KEY `report` (`entities_id`, `scanner`, `report_uuid`),
                KEY `scan_start` (`scan_start`),
                KEY `users_id` (`users_id`),
                KEY `" . self::EVENT_FK . "` (`" . self::EVENT_FK . "`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::FINDINGS)) {
            $DB->doQuery("CREATE TABLE `" . self::FINDINGS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `scanner` varchar(32) NOT NULL DEFAULT '',
                `finding_key` char(64) NOT NULL DEFAULT '' COMMENT 'Outil, hote, port et test',
                `host` varchar(255) NOT NULL DEFAULT '' COMMENT 'Adresse IP ou nom analyse',
                `hostname` varchar(255) NOT NULL DEFAULT '',
                `port` varchar(64) NOT NULL DEFAULT '',
                `test_id` varchar(128) NOT NULL DEFAULT '' COMMENT 'Identifiant du test (OID NVT)',
                `name` varchar(255) NOT NULL DEFAULT '',
                `family` varchar(128) NOT NULL DEFAULT '',
                `severity` decimal(3,1) NOT NULL DEFAULT 0.0 COMMENT 'Score CVSS 0 a 10',
                `score_source` varchar(16) NOT NULL DEFAULT '',
                `qod` int DEFAULT NULL COMMENT 'Qualite de detection (%)',
                `cves` text,
                `solution_type` varchar(32) NOT NULL DEFAULT '',
                `solution` text,
                `computers_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_resolved` tinyint NOT NULL DEFAULT 0 COMMENT 'Absent d une analyse plus recente de l hote',
                `first_seen` timestamp NULL DEFAULT NULL,
                `last_seen` timestamp NULL DEFAULT NULL,
                `date_resolved` timestamp NULL DEFAULT NULL,
                `" . self::FK . "` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Dernier import qui l a vu',
                `tickets_id` int {$keySign} NOT NULL DEFAULT 0,
                `location` varchar(255) NOT NULL DEFAULT '' COMMENT 'Adresse ou chemin concerne',
                `confidence` varchar(16) NOT NULL DEFAULT '' COMMENT 'Confiance donnee par l outil',
                `retest_date` date DEFAULT NULL COMMENT 'Dernier contre-test',
                `retest_result` varchar(16) NOT NULL DEFAULT '' COMMENT 'fixed ou present',
                `retest_comment` text,
                `retest_users_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_false_positive` tinyint NOT NULL DEFAULT 0,
                `false_positive_reason` text,
                `false_positive_date` timestamp NULL DEFAULT NULL,
                `users_id_falsepositive` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur du faux positif',
                `plugin_grcmanager_waivers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Risque accepte',
                `plugin_grcmanager_nonconformities_id` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Non-conformite ouverte sur clic',
                PRIMARY KEY (`id`),
                UNIQUE KEY `finding` (`entities_id`, `finding_key`),
                KEY `host` (`host`),
                KEY `computers_id` (`computers_id`),
                KEY `is_resolved` (`is_resolved`),
                KEY `" . self::FK . "` (`" . self::FK . "`),
                KEY `tickets_id` (`tickets_id`),
                KEY `is_false_positive` (`is_false_positive`),
                KEY `users_id_falsepositive` (`users_id_falsepositive`),
                KEY `plugin_grcmanager_waivers_id` (`plugin_grcmanager_waivers_id`),
                KEY `plugin_grcmanager_nonconformities_id` (`plugin_grcmanager_nonconformities_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::RETESTS)) {
            $DB->doQuery("CREATE TABLE `" . self::RETESTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `" . self::FINDING_FK . "` int {$keySign} NOT NULL DEFAULT 0,
                `retest_date` date NOT NULL,
                `result` varchar(16) NOT NULL DEFAULT '' COMMENT 'fixed ou present',
                `comment` text,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `" . self::FINDING_FK . "` (`" . self::FINDING_FK . "`),
                KEY `retest_date` (`retest_date`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    /**
     * Issue #841 : colonnes ajoutées aux tables créées par #543.
     */
    public static function migrate(Migration $migration): void
    {
        global $DB;

        if ($DB->tableExists(self::IMPORTS) && !$DB->fieldExists(self::IMPORTS, 'new_count')) {
            $migration->addField(self::IMPORTS, 'new_count', 'int NOT NULL DEFAULT 0', ['after' => 'resolved_count']);
            $migration->addField(self::IMPORTS, 'persistent_count', 'int NOT NULL DEFAULT 0', [
                'after' => 'new_count',
            ]);
            $migration->migrationOneTable(self::IMPORTS);
        }
        if ($DB->tableExists(self::FINDINGS) && !$DB->fieldExists(self::FINDINGS, 'score_source')) {
            $migration->addField(self::FINDINGS, 'score_source', "varchar(16) NOT NULL DEFAULT ''", [
                'after' => 'severity',
            ]);
            $migration->migrationOneTable(self::FINDINGS);
        }
        if ($DB->tableExists(self::IMPORTS) && !$DB->fieldExists(self::IMPORTS, self::EVENT_FK)) {
            $keySign = \DBConnection::getDefaultPrimaryKeySignOption();
            $migration->addField(self::IMPORTS, self::EVENT_FK, "int {$keySign} NOT NULL DEFAULT 0", [
                'after'   => 'date_import',
                'comment' => 'Test d intrusion rattache',
            ]);
            $migration->addKey(self::IMPORTS, self::EVENT_FK);
            $migration->migrationOneTable(self::IMPORTS);
        }
        self::migrateRetest($migration);
        self::migrateDecisions($migration);
        self::copyLastRetests();
    }

    /**
     * Issue #2012 : faux positif, dérogation et non-conformité d'un constat.
     */
    private static function migrateDecisions(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::FINDINGS) || $DB->fieldExists(self::FINDINGS, 'is_false_positive')) {
            return;
        }
        $keySign = \DBConnection::getDefaultPrimaryKeySignOption();
        $id = "int {$keySign} NOT NULL DEFAULT 0";
        $after = 'retest_users_id';
        foreach (
            [
                'is_false_positive'                    => ['tinyint NOT NULL DEFAULT 0', ''],
                'false_positive_reason'                => ['text', ''],
                'false_positive_date'                  => ['timestamp NULL DEFAULT NULL', ''],
                'users_id_falsepositive'               => [$id, 'Auteur du faux positif'],
                'plugin_grcmanager_waivers_id'         => [$id, 'Risque accepte'],
                'plugin_grcmanager_nonconformities_id' => [$id, 'Non-conformite ouverte sur clic'],
            ] as $field => [$type, $comment]
        ) {
            $options = ['after' => $after] + ($comment === '' ? [] : ['comment' => $comment]);
            $migration->addField(self::FINDINGS, $field, $type, $options);
            $after = $field;
        }
        $keys = [
            'is_false_positive', 'users_id_falsepositive', 'plugin_grcmanager_waivers_id',
            'plugin_grcmanager_nonconformities_id',
        ];
        foreach ($keys as $key) {
            $migration->addKey(self::FINDINGS, $key);
        }
        $migration->migrationOneTable(self::FINDINGS);
    }

    /**
     * Issue #2012 : le contre-test déjà enregistré sur un constat devient la première ligne de son
     * historique. Rejouable : un constat qui a déjà un historique n'est pas repris.
     */
    private static function copyLastRetests(): void
    {
        global $DB;

        if (!$DB->tableExists(self::FINDINGS) || !$DB->tableExists(self::RETESTS)) {
            return;
        }
        foreach (
            $DB->request([
                'SELECT' => ['id', 'retest_date', 'retest_result', 'retest_comment', 'retest_users_id'],
                'FROM'   => self::FINDINGS,
                'WHERE'  => ['NOT' => ['retest_date' => null], 'retest_result' => ['<>', '']],
            ]) as $row
        ) {
            if (countElementsInTable(self::RETESTS, [self::FINDING_FK => (int) $row['id']]) > 0) {
                continue;
            }
            $DB->insert(self::RETESTS, [
                self::FINDING_FK => (int) $row['id'],
                'retest_date'    => $row['retest_date'],
                'result'         => $row['retest_result'],
                'comment'        => $row['retest_comment'],
                'users_id'       => (int) $row['retest_users_id'],
                'date_creation'  => $row['retest_date'] . ' 00:00:00',
            ]);
        }
    }

    /**
     * Issue #1439 : adresse, confiance et contre-test des constats.
     */
    private static function migrateRetest(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::FINDINGS) || $DB->fieldExists(self::FINDINGS, 'retest_date')) {
            return;
        }
        $keySign = \DBConnection::getDefaultPrimaryKeySignOption();
        // Mêmes commentaires que dans le CREATE : une base mise à jour doit égaler une installation neuve.
        $migration->addField(self::FINDINGS, 'location', "varchar(255) NOT NULL DEFAULT ''", [
            'after'   => 'tickets_id',
            'comment' => 'Adresse ou chemin concerne',
        ]);
        $migration->addField(self::FINDINGS, 'confidence', "varchar(16) NOT NULL DEFAULT ''", [
            'after'   => 'location',
            'comment' => 'Confiance donnee par l outil',
        ]);
        $migration->addField(self::FINDINGS, 'retest_date', 'date DEFAULT NULL', [
            'after'   => 'confidence',
            'comment' => 'Dernier contre-test',
        ]);
        $migration->addField(self::FINDINGS, 'retest_result', "varchar(16) NOT NULL DEFAULT ''", [
            'after'   => 'retest_date',
            'comment' => 'fixed ou present',
        ]);
        $migration->addField(self::FINDINGS, 'retest_comment', 'text', ['after' => 'retest_result']);
        $migration->addField(self::FINDINGS, 'retest_users_id', "int {$keySign} NOT NULL DEFAULT 0", [
            'after' => 'retest_comment',
        ]);
        $migration->migrationOneTable(self::FINDINGS);
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::RETESTS);
        $migration->dropTable(self::FINDINGS);
        $migration->dropTable(self::IMPORTS);
    }

    /**
     * @return list<class-string>
     */
    public static function pluginClasses(): array
    {
        return [];
    }
}
