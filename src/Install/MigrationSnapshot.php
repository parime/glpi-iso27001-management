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

use Config;
use Glpi\DBAL\QueryExpression;
use GlpiPlugin\Grcmanager\Services\DataBackup\SnapshotPolicy;
use Plugin;
use RuntimeException;

/**
 * Issue #1800 : copie des tables du plugin avant chaque migration, et retour arrière.
 *
 * MariaDB et MySQL n'annulent pas une modification de structure (ALTER, CREATE, DROP valident
 * d'eux-mêmes) : une migration qui échoue à mi-chemin laisse un schéma à moitié migré. Avant de
 * migrer :
 * - la structure de chaque table `glpi_plugin_grcmanager_<nom>` (SHOW CREATE TABLE) est notée dans
 *   `grcbak__tables` ;
 * - le contenu de chaque table non vide est copié dans `grcbak_<nom>` (CREATE TABLE ... SELECT, un
 *   seul ordre par table, exécuté par le serveur). Une table vide n'a pas de copie : une création
 *   de table coûte bien plus cher que sa structure notée, et le plugin a plusieurs centaines de
 *   tables, vides pour la plupart. À la migration suivante, une copie de mêmes colonnes est
 *   réutilisée (vidée puis remplie, ordres de données) au lieu d'être recréée ;
 * - l'état de la copie est noté dans `grcbak__state` : « running » pendant la migration (il le
 *   reste si elle échoue, et le prochain essai garde alors la copie, seule antérieure à l'échec),
 *   « done » quand elle a réussi (la prochaine migration remplace la copie). Une seule copie existe
 *   donc à la fois. Voir SnapshotPolicy pour la règle, PHP pur.
 *
 * Les requêtes brutes de cette classe sont des ordres de structure (SHOW CREATE TABLE, CREATE
 * TABLE, DROP TABLE) ou des copies de table entière (INSERT ... SELECT), absents du constructeur de
 * requêtes de GLPI : elles relèvent de la migration, comme celles de l'Installer. Les noms de tables
 * viennent de information_schema, filtrés sur le préfixe du plugin, et sont vérifiés (lettres
 * minuscules, chiffres et « _ ») avant d'être placés dans une requête ; une structure notée n'est
 * rejouée que si elle commence par la création de la table attendue.
 */
final class MigrationSnapshot
{
    /** Issue #1860 : contexte réservé à la version des données (voir recordDataVersion()). */
    public const CONFIG_CONTEXT = 'plugin:grcmanager:backup';
    public const DATA_VERSION = 'data_version';

    /**
     * Avant la migration : copie les tables, ou garde la copie d'un essai qui a échoué.
     *
     * @return array{action: string, tables: int, copied: int, rows: int, seconds: float}
     */
    public static function beforeMigrationTables(string $toVersion): array
    {
        $start = microtime(true);
        $state = self::state();
        $action = SnapshotPolicy::decide(DataBackup::pluginTables() !== [], $state['status'] ?? null);
        $result = ['action' => $action, 'tables' => 0, 'copied' => 0, 'rows' => 0, 'seconds' => 0.0];
        if ($action === SnapshotPolicy::ACTION_KEEP) {
            $result['tables'] = (int) ($state['table_count'] ?? 0);
            $result['rows'] = (int) ($state['row_count'] ?? 0);

            return $result;
        }
        if ($action === SnapshotPolicy::ACTION_NONE) {
            return $result;
        }

        // Version d'origine : celle des données (GLPI a déjà remplacé la version enregistrée du
        // plugin par celle des fichiers avant d'appeler l'installation). Issue #1860 : après un
        // retour arrière, c'est la version d'avant la migration annulée, pas sa version cible.
        $fromVersion = self::dataVersion() ?? '';
        self::installStateTables();
        $copied = self::copyPluginTables();
        self::writeStateTable([
            'status'       => SnapshotPolicy::STATUS_RUNNING,
            'from_version' => $fromVersion,
            'to_version'   => $toVersion,
            'table_count'  => $copied['tables'],
            'row_count'    => $copied['rows'],
        ]);

        return [
            'action'  => $action,
            'tables'  => $copied['tables'],
            'copied'  => $copied['copied'],
            'rows'    => $copied['rows'],
            'seconds' => round(microtime(true) - $start, 2),
        ];
    }

    /** Après une migration réussie : la prochaine migration pourra remplacer la copie. */
    public static function markMigrationTablesDone(string $version): void
    {
        global $DB;

        if (!self::copyTableExists(SnapshotPolicy::STATE_TABLE)) {
            // Installation neuve : rien n'a été copié ; l'état sert de version d'origine à la suivante.
            self::installStateTables();
            self::writeStateTable([
                'status' => SnapshotPolicy::STATUS_DONE, 'from_version' => '', 'to_version' => $version,
                'table_count' => 0, 'row_count' => 0,
            ]);

            return;
        }
        $DB->update(SnapshotPolicy::STATE_TABLE, [
            'status'   => SnapshotPolicy::STATUS_DONE,
            'date_mod' => date('Y-m-d H:i:s'),
        ], ['id' => 1]);
    }

    /**
     * Issue #1860 : version des données des tables du plugin, null si elle n'est pas connue
     * (migration en cours ou échouée). Voir SnapshotPolicy::dataVersion().
     */
    public static function dataVersion(): ?string
    {
        $recorded = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::DATA_VERSION]);

        return SnapshotPolicy::dataVersion(
            isset($recorded[self::DATA_VERSION]) ? (string) $recorded[self::DATA_VERSION] : null,
            self::state()
        );
    }

    /**
     * Issue #1860 : note la version des données (fin d'installation, restauration, retour arrière).
     * Contexte réservé, hors de celui des réglages (`plugin:grcmanager`) : ni exporté ni restauré
     * avec eux, la version des données d'un fichier est portée par son en-tête.
     */
    public static function recordDataVersion(string $version): void
    {
        if ($version === '') {
            self::forgetDataVersion();

            return;
        }
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [self::DATA_VERSION => $version]);
    }

    /** Issue #1860 : retire la version des données (désinstallation). */
    public static function forgetDataVersion(): void
    {
        Config::deleteConfigurationValues(self::CONFIG_CONTEXT, [self::DATA_VERSION]);
    }

    /** @return array<string, mixed>|null état de la copie, null s'il n'y en a pas */
    public static function state(): ?array
    {
        global $DB;

        if (!self::copyTableExists(SnapshotPolicy::STATE_TABLE)) {
            return null;
        }
        $row = $DB->request(['FROM' => SnapshotPolicy::STATE_TABLE, 'WHERE' => ['id' => 1]])->current();

        return is_array($row) ? $row : null;
    }

    /** @return list<string> copies de contenu présentes (sans les tables d'état) */
    public static function copyTables(): array
    {
        global $DB;

        $copies = [];
        foreach ($DB->listTables('grcbak\_%') as $row) {
            $name = (string) $row['TABLE_NAME'];
            if (!SnapshotPolicy::isStateTable($name)) {
                $copies[] = $name;
            }
        }
        sort($copies);

        return $copies;
    }

    /**
     * Retour arrière : remet chaque table du plugin dans l'état de la copie (structure notée, puis
     * contenu copié s'il y en a un), et supprime les tables créées depuis. Sans $apply, simulation :
     * rien n'est modifié.
     *
     * @param bool $markPluginToUpdate après l'écriture, GLPI demande de relancer la mise à jour
     *     (le schéma est revenu à la version d'origine) ; faux dans les tests
     * @return array{state: array<string, mixed>|null, restore: array<string, int>, drop: list<string>, applied: bool}
     */
    public static function rollbackTables(bool $apply, bool $markPluginToUpdate = true): array
    {
        global $DB;

        $state = self::state();
        $tables = self::recordedTables();
        if ($state === null || $tables === []) {
            throw new RuntimeException(__('No copy of the plugin tables is available.', 'grcmanager'));
        }
        $restore = [];
        foreach ($tables as $table => $record) {
            $restore[$table] = $record['rows'];
        }
        $drop = array_values(array_diff(DataBackup::pluginTables(), array_keys($restore)));
        $report = ['state' => $state, 'restore' => $restore, 'drop' => $drop, 'applied' => false];
        if (!$apply) {
            return $report;
        }

        foreach ($drop as $table) {
            self::dropTable($table);
        }
        foreach ($tables as $table => $record) {
            self::restoreTableFromCopy($table, $record['definition'], $record['copied']);
        }
        $DB->clearSchemaCache();
        // Issue #1860 : les données sont revenues à la version d'avant la migration (identiques à la
        // copie) ; la prochaine migration part de cette version, pas de la cible de celle annulée.
        $DB->update(SnapshotPolicy::STATE_TABLE, [
            'status'   => SnapshotPolicy::STATUS_ROLLED_BACK,
            'date_mod' => date('Y-m-d H:i:s'),
        ], ['id' => 1]);
        self::recordDataVersion((string) ($state['from_version'] ?? ''));
        if ($markPluginToUpdate) {
            // Le schéma est revenu à la version d'origine : GLPI doit relancer la mise à jour (ou
            // les fichiers de la version d'origine doivent être remis) avant toute utilisation.
            $DB->update('glpi_plugins', ['state' => Plugin::NOTUPDATED], ['directory' => 'grcmanager']);
        }
        $report['applied'] = true;

        return $report;
    }

    /**
     * Après la désinstallation : supprime la copie, sauf celle d'une migration qui a échoué (seule
     * image saine des données, gardée pour la procédure de retour arrière en SQL).
     */
    public static function dropCopyTablesAfterUninstall(): void
    {
        $state = self::state();
        if (($state['status'] ?? null) === SnapshotPolicy::STATUS_RUNNING) {
            return;
        }
        self::dropCopyTables();
        self::dropTable(SnapshotPolicy::SCHEMA_TABLE);
        self::dropTable(SnapshotPolicy::STATE_TABLE);
    }

    /** @return array<string, array{definition: string, copied: bool, rows: int}> */
    private static function recordedTables(): array
    {
        global $DB;

        if (!self::copyTableExists(SnapshotPolicy::SCHEMA_TABLE)) {
            return [];
        }
        $tables = [];
        foreach ($DB->request(['FROM' => SnapshotPolicy::SCHEMA_TABLE, 'ORDER' => 'table_name']) as $row) {
            $tables[(string) $row['table_name']] = [
                'definition' => (string) $row['definition'],
                'copied'     => (bool) $row['copied'],
                'rows'       => (int) $row['row_count'],
            ];
        }

        return $tables;
    }

    /**
     * Copie du contenu. Une copie laissée par la migration précédente et de mêmes colonnes est
     * réutilisée : vidée puis remplie (ordres de données, dans une seule transaction), sans
     * création de table. Seules les tables nouvelles ou modifiées depuis sont recréées, et une
     * copie dont la table a disparu est supprimée.
     *
     * @return array{tables: int, copied: int, rows: int}
     */
    private static function copyPluginTables(): array
    {
        global $DB;

        $previous = array_flip(self::copyTables());
        $records = [];
        $refill = [];
        $rows = 0;
        foreach (DataBackup::pluginTables() as $table) {
            $table = self::checkedTableName($table);
            $copy = SnapshotPolicy::copyName($table);
            // Structure exacte (colonnes, index, moteur, interclassement) : ordre de structure.
            $create = $DB->doQuery('SHOW CREATE TABLE `' . $table . '`')->fetch_row();
            // Table de travail : structure notée, contenu jamais copié (une ancienne copie est supprimée).
            $withContent = !in_array($table, DataBackup::WITHOUT_CONTENT, true);
            $count = $withContent
                ? (int) ($DB->request(['COUNT' => 'cpt', 'FROM' => $table])->current()['cpt'] ?? 0) : 0;
            $hasCopy = $withContent && isset($previous[$copy]);
            if ($withContent) {
                unset($previous[$copy]);
            }
            if ($hasCopy && self::sameColumnsTable($table, $copy)) {
                $refill[] = $table;
            } else {
                if ($hasCopy) {
                    self::dropTable($copy);
                }
                if ($count > 0) {
                    // Création et copie en un seul ordre, exécuté par le serveur sans passer par PHP.
                    $DB->doQuery('CREATE TABLE `' . $copy . '` AS SELECT * FROM `' . $table . '`');
                    $hasCopy = true;
                } else {
                    $hasCopy = false;
                }
            }
            $records[] = [
                'table_name' => $table,
                'definition' => self::definitionOf($table, (string) ($create[1] ?? '')),
                'copied'     => $hasCopy ? 1 : 0,
                'row_count'  => $count,
            ];
            $rows += $count;
        }
        foreach (array_keys($previous) as $orphan) {
            self::dropTable($orphan);
        }
        $DB->clearSchemaCache();

        // Copies réutilisées et structures notées : une seule transaction, une seule validation.
        $DB->beginTransaction();
        try {
            foreach ($refill as $table) {
                self::refillCopyTable($table);
            }
            $DB->delete(SnapshotPolicy::SCHEMA_TABLE, [new QueryExpression('true')]);
            foreach ($records as $record) {
                $DB->insert(SnapshotPolicy::SCHEMA_TABLE, $record);
            }
            $DB->commit();
        } catch (\Throwable $e) {
            $DB->rollBack();
            throw $e;
        }

        return [
            'tables' => count($records),
            'copied' => count(array_filter($records, static fn (array $r): bool => $r['copied'] === 1)),
            'rows'   => $rows,
        ];
    }

    /** Vide une copie existante et la remplit de nouveau (ordres de données, copie de table entière). */
    private static function refillCopyTable(string $table): void
    {
        global $DB;

        $copy = SnapshotPolicy::copyName(self::checkedTableName($table));
        $DB->delete($copy, [new QueryExpression('true')]);
        $DB->doQuery('INSERT INTO `' . $copy . '` SELECT * FROM `' . $table . '`');
    }

    /** Mêmes colonnes, dans le même ordre et de mêmes types : la copie peut être réutilisée. */
    private static function sameColumnsTable(string $table, string $copy): bool
    {
        global $DB;

        $shape = static function (string $name) use ($DB): array {
            $columns = [];
            foreach ($DB->listFields($name, false) as $field => $definition) {
                $columns[] = $field . ' ' . strtolower((string) ($definition['Type'] ?? ''));
            }

            return $columns;
        };

        return $shape($table) === $shape($copy);
    }

    /**
     * Structure notée sans « CREATE TABLE » : GLPI cherche ces mots dans toute requête, valeurs
     * comprises, et signalerait les anciennes clés signées en enregistrant la structure.
     */
    private static function definitionOf(string $table, string $createSql): string
    {
        $prefix = 'CREATE TABLE ';
        if (!str_starts_with($createSql, $prefix . '`' . $table . '` (')) {
            throw new RuntimeException('Unexpected structure for ' . $table);
        }

        return substr($createSql, strlen($prefix));
    }

    private static function restoreTableFromCopy(string $table, string $definition, bool $copied): void
    {
        global $DB;

        $table = self::checkedTableName($table);
        if (!str_starts_with($definition, '`' . $table . '` (')) {
            throw new RuntimeException('Unexpected structure recorded for ' . $table);
        }
        self::dropTable($table);
        // Structure notée avant la migration, rejouée telle quelle (anciennes clés signées ou
        // colonnes datetime comprises, que GLPI signale sur une création), puis contenu copié.
        $signed = $DB->allow_signed_keys;
        $datetime = $DB->allow_datetime;
        $DB->allow_signed_keys = true;
        $DB->allow_datetime = true;
        try {
            $DB->doQuery('CREATE TABLE ' . $definition);
        } finally {
            $DB->allow_signed_keys = $signed;
            $DB->allow_datetime = $datetime;
        }
        if ($copied) {
            $DB->doQuery('INSERT INTO `' . $table . '` SELECT * FROM `' . SnapshotPolicy::copyName($table) . '`');
        }
    }

    private static function dropCopyTables(): void
    {
        foreach (self::copyTables() as $copy) {
            self::dropTable($copy);
        }
    }

    private static function dropTable(string $table): void
    {
        global $DB;

        // Ordre de structure (DROP TABLE), voir l'en-tête de la classe.
        $DB->doQuery('DROP TABLE IF EXISTS `' . self::checkedTableName($table) . '`');
    }

    /** Tables d'état et des structures notées, créées à la première migration : ordres de structure. */
    private static function installStateTables(): void
    {
        global $DB;

        if (!self::copyTableExists(SnapshotPolicy::STATE_TABLE)) {
            $DB->doQuery('CREATE TABLE `' . SnapshotPolicy::STATE_TABLE . '` (
                `id` int unsigned NOT NULL,
                `status` varchar(16) NOT NULL,
                `from_version` varchar(32) NOT NULL DEFAULT \'\',
                `to_version` varchar(32) NOT NULL DEFAULT \'\',
                `table_count` int unsigned NOT NULL DEFAULT 0,
                `row_count` bigint unsigned NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB');
        }
        if (!self::copyTableExists(SnapshotPolicy::SCHEMA_TABLE)) {
            $DB->doQuery('CREATE TABLE `' . SnapshotPolicy::SCHEMA_TABLE . '` (
                `table_name` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                `definition` mediumtext NOT NULL,
                `copied` tinyint NOT NULL DEFAULT 0,
                `row_count` bigint unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`table_name`)
            ) ENGINE=InnoDB');
        }
        $DB->clearSchemaCache();
    }

    /** @param array<string, string|int> $values */
    private static function writeStateTable(array $values): void
    {
        global $DB;

        $now = date('Y-m-d H:i:s');
        $DB->delete(SnapshotPolicy::STATE_TABLE, ['id' => 1]);
        $DB->insert(SnapshotPolicy::STATE_TABLE, ['id' => 1, 'date_creation' => $now, 'date_mod' => $now] + $values);
    }

    /**
     * DBmysql::tableExists() ne voit pas ces tables quand son cache est vide : il ne liste alors que
     * les tables `glpi_*`. Recherche exacte dans information_schema (« _ » échappé dans le LIKE).
     */
    private static function copyTableExists(string $table): bool
    {
        global $DB;

        foreach ($DB->listTables(str_replace('_', '\\_', $table)) as $row) {
            if ((string) $row['TABLE_NAME'] === $table) {
                return true;
            }
        }

        return false;
    }

    private static function checkedTableName(string $table): string
    {
        if (preg_match('/^[a-z0-9_]{1,64}$/', $table) !== 1) {
            throw new RuntimeException('Unexpected table name: ' . $table);
        }

        return $table;
    }
}
