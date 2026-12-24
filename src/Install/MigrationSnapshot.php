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

use GlpiPlugin\Grcmanager\Services\DataBackup\SnapshotPolicy;
use Plugin;
use RuntimeException;

/**
 * Issue #1800 : copie des tables du plugin avant chaque migration, et retour arrière.
 *
 * MariaDB et MySQL n'annulent pas une modification de structure (ALTER, CREATE, DROP valident
 * d'eux-mêmes) : une migration qui échoue à mi-chemin laisse un schéma à moitié migré. Avant de
 * migrer, chaque table `glpi_plugin_grcmanager_<nom>` est copiée dans `grcbak_<nom>` (structure et
 * contenu), et l'état de la copie est noté dans `grcbak__state` :
 * - « running » pendant la migration : si elle échoue, l'état reste « running » et le prochain essai
 *   garde la copie (elle seule est antérieure à l'échec) ;
 * - « done » quand la migration a réussi : la prochaine migration remplace la copie.
 * Une seule copie existe donc à la fois. Voir SnapshotPolicy pour la règle, PHP pur.
 *
 * Toutes les requêtes de cette classe sont des ordres de structure (CREATE TABLE ... LIKE, DROP
 * TABLE) ou des copies de table entière (INSERT ... SELECT), qui n'existent pas dans le
 * constructeur de requêtes de GLPI : elles relèvent de la migration, comme celles de l'Installer.
 * Les noms de tables viennent de information_schema, filtrés sur le préfixe du plugin, et sont
 * vérifiés (lettres minuscules, chiffres et « _ ») avant d'être placés dans une requête.
 */
final class MigrationSnapshot
{
    /**
     * Avant la migration : copie les tables, ou garde la copie d'un essai qui a échoué.
     *
     * @return array{action: string, tables: int, rows: int, seconds: float}
     */
    public static function beforeMigrationTables(string $toVersion): array
    {
        $start = microtime(true);
        $state = self::state();
        $action = SnapshotPolicy::decide(DataBackup::pluginTables() !== [], $state['status'] ?? null);
        $result = ['action' => $action, 'tables' => 0, 'rows' => 0, 'seconds' => 0.0];
        if ($action === SnapshotPolicy::ACTION_KEEP) {
            $result['tables'] = (int) ($state['table_count'] ?? 0);
            $result['rows'] = (int) ($state['row_count'] ?? 0);

            return $result;
        }
        if ($action === SnapshotPolicy::ACTION_NONE) {
            return $result;
        }

        // Version d'origine : celle de la dernière migration réussie (GLPI a déjà remplacé la
        // version enregistrée du plugin par celle des fichiers avant d'appeler l'installation).
        $fromVersion = (string) ($state['to_version'] ?? '');
        self::dropCopyTables();
        $copied = self::copyPluginTables();
        self::writeStateTable([
            'status'       => SnapshotPolicy::STATUS_RUNNING,
            'from_version' => $fromVersion,
            'to_version'   => $toVersion,
            'table_count'  => $copied['tables'],
            'row_count'    => $copied['rows'],
        ]);
        $result['tables'] = $copied['tables'];
        $result['rows'] = $copied['rows'];
        $result['seconds'] = round(microtime(true) - $start, 2);

        return $result;
    }

    /** Après une migration réussie : la prochaine migration pourra remplacer la copie. */
    public static function markMigrationTablesDone(string $version): void
    {
        global $DB;

        if (!self::stateTableExists()) {
            // Installation neuve : rien n'a été copié ; l'état sert de version d'origine à la suivante.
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

    /** @return array<string, mixed>|null état de la copie, null s'il n'y en a pas */
    public static function state(): ?array
    {
        global $DB;

        if (!self::stateTableExists()) {
            return null;
        }
        $row = $DB->request(['FROM' => SnapshotPolicy::STATE_TABLE, 'WHERE' => ['id' => 1]])->current();

        return is_array($row) ? $row : null;
    }

    /** @return list<string> copies présentes (sans la table d'état) */
    public static function copyTables(): array
    {
        global $DB;

        $copies = [];
        foreach ($DB->listTables('grcbak\_%') as $row) {
            $name = (string) $row['TABLE_NAME'];
            if ($name !== SnapshotPolicy::STATE_TABLE) {
                $copies[] = $name;
            }
        }
        sort($copies);

        return $copies;
    }

    /**
     * Retour arrière : remet chaque table du plugin dans l'état de la copie, et supprime les tables
     * créées depuis. Sans $apply, simulation : rien n'est modifié.
     *
     * @param bool $markPluginToUpdate après l'écriture, GLPI demande de relancer la mise à jour
     *     (le schéma est revenu à la version d'origine) ; faux dans les tests
     * @return array{state: array<string, mixed>|null, restore: array<string, int>, drop: list<string>, applied: bool}
     */
    public static function rollbackTables(bool $apply, bool $markPluginToUpdate = true): array
    {
        global $DB;

        $state = self::state();
        $copies = self::copyTables();
        if ($state === null || $copies === []) {
            throw new RuntimeException(__('No copy of the plugin tables is available.', 'grcmanager'));
        }
        $restore = [];
        foreach ($copies as $copy) {
            $row = $DB->request(['COUNT' => 'cpt', 'FROM' => $copy])->current();
            $restore[SnapshotPolicy::originalName($copy)] = (int) ($row['cpt'] ?? 0);
        }
        $drop = array_values(array_diff(DataBackup::pluginTables(), array_keys($restore)));
        $report = ['state' => $state, 'restore' => $restore, 'drop' => $drop, 'applied' => false];
        if (!$apply) {
            return $report;
        }

        foreach ($drop as $table) {
            self::dropTable($table);
        }
        foreach (array_keys($restore) as $table) {
            self::restoreTableFromCopy($table);
        }
        $DB->clearSchemaCache();
        if ($markPluginToUpdate) {
            // Le schéma est revenu à la version d'origine : GLPI doit relancer la mise à jour (ou
            // les fichiers de la version d'origine doivent être remis) avant toute utilisation.
            $DB->update('glpi_plugins', ['state' => Plugin::NOTUPDATED], ['directory' => 'grcmanager']);
        }
        $report['applied'] = true;

        return $report;
    }

    /**
     * Après la désinstallation : supprime les copies, sauf celles d'une migration qui a échoué
     * (seule image saine des données, gardée pour la procédure de retour arrière en SQL).
     */
    public static function dropCopyTablesAfterUninstall(): void
    {
        $state = self::state();
        if (($state['status'] ?? null) === SnapshotPolicy::STATUS_RUNNING) {
            return;
        }
        self::dropCopyTables();
        self::dropTable(SnapshotPolicy::STATE_TABLE);
    }

    /** @return array{tables: int, rows: int} */
    private static function copyPluginTables(): array
    {
        global $DB;

        $tables = 0;
        $rows = 0;
        foreach (DataBackup::pluginTables() as $table) {
            $copy = SnapshotPolicy::copyName(self::checkedTableName($table));
            // Structure identique (colonnes, index, moteur, interclassement) : CREATE TABLE ... LIKE.
            $DB->doQuery('CREATE TABLE `' . $copy . '` LIKE `' . $table . '`');
            // Contenu : copie de table entière côté serveur, sans passer par PHP.
            $DB->doQuery('INSERT INTO `' . $copy . '` SELECT * FROM `' . $table . '`');
            $count = $DB->request(['COUNT' => 'cpt', 'FROM' => $copy])->current();
            $rows += (int) ($count['cpt'] ?? 0);
            $tables++;
        }
        $DB->clearSchemaCache();

        return ['tables' => $tables, 'rows' => $rows];
    }

    private static function restoreTableFromCopy(string $table): void
    {
        global $DB;

        $copy = SnapshotPolicy::copyName(self::checkedTableName($table));
        self::dropTable($table);
        // Ordres de structure et copie de table entière, voir l'en-tête de la classe.
        $DB->doQuery('CREATE TABLE `' . $table . '` LIKE `' . $copy . '`');
        $DB->doQuery('INSERT INTO `' . $table . '` SELECT * FROM `' . $copy . '`');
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

    /** @param array<string, string|int> $values */
    private static function writeStateTable(array $values): void
    {
        global $DB;

        if (!self::stateTableExists()) {
            // Table d'état de la copie, créée à la première migration : ordre de structure.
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
            $DB->clearSchemaCache();
        }
        $now = date('Y-m-d H:i:s');
        $DB->delete(SnapshotPolicy::STATE_TABLE, ['id' => 1]);
        $DB->insert(SnapshotPolicy::STATE_TABLE, ['id' => 1, 'date_creation' => $now, 'date_mod' => $now] + $values);
    }

    private static function stateTableExists(): bool
    {
        global $DB;

        return $DB->tableExists(SnapshotPolicy::STATE_TABLE, false);
    }

    private static function checkedTableName(string $table): string
    {
        if (preg_match('/^[a-z0-9_]{1,64}$/', $table) !== 1) {
            throw new RuntimeException('Unexpected table name: ' . $table);
        }

        return $table;
    }
}
