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

use Glpi\DBAL\QueryExpression;
use Glpi\DBAL\QuerySubQuery;
use GlpiPlugin\Grcmanager\Services\DataBackup\BackupFileReader;
use GlpiPlugin\Grcmanager\Services\DataBackup\BackupFileWriter;
use GlpiPlugin\Grcmanager\Services\DataBackup\SnapshotPolicy;
use RuntimeException;
use Throwable;

/**
 * Issue #1800 : export des données du plugin dans un fichier (avant la désinstallation, ou à la
 * demande) et restauration de ce fichier après réinstallation.
 *
 * Contenu : toutes les tables `glpi_plugin_grcmanager_*`, et les lignes du plugin que la
 * désinstallation efface dans les tables de GLPI (réglages, droits des profils, notes, recherches
 * enregistrées, liens vers les documents et les tickets, suivis, solutions, historique, règles).
 * Lecture et écriture par le constructeur de requêtes de GLPI uniquement, aucun SQL brut.
 *
 * Les valeurs sont recopiées telles qu'elles sont en base : les secrets chiffrés par la clé de GLPI
 * restent chiffrés dans le fichier, et ne se relisent qu'avec la même clé (config/glpicrypt.key).
 */
final class DataBackup
{
    public const MODE_REPLACE = 'replace';
    public const MODE_MERGE = 'merge';

    private const TABLE_PATTERN = 'glpi\_plugin\_grcmanager\_%';
    /** Lignes lues par requête à l'export (mémoire bornée sur les grosses tables). */
    private const PAGE = 2000;
    /** Identifiants vérifiés par requête lors de la recherche de conflits à la restauration. */
    private const ID_CHUNK = 500;

    /**
     * Tables gardées par la désinstallation (journal d'audit chaîné des incidents et empreintes de
     * leurs preuves, voir Installer) : la restauration n'y ajoute que les lignes absentes, elle
     * n'efface jamais une entrée écrite depuis.
     */
    public const APPEND_ONLY_TABLES = [
        'glpi_plugin_grcmanager_auditlogs',
        'glpi_plugin_grcmanager_securityincidentevidences',
    ];

    /**
     * Tables de travail, vidées en une heure : compteurs de débit et sel du canal d'alerte. Leur contenu
     * n'est ni exporté ni copié avant une migration, il ne sert à rien une fois restauré.
     */
    public const WITHOUT_CONTENT = [WhistleblowingTables::THROTTLES, WhistleblowingTables::SALTS];

    public static function directory(): string
    {
        return GLPI_PLUGIN_DOC_DIR . '/grcmanager/backups';
    }

    /**
     * Lignes du plugin dans les tables de GLPI, effacées par Installer::uninstall() (purgeCoreRows,
     * droits des profils). Ordre utile à la restauration : les critères et actions des règles avant
     * les règles, leur sélection passant par les règles encore en place.
     *
     * @return array<string, array{mode: string, where: array<mixed>}>
     */
    public static function coreScope(): array
    {
        $itemtype = static fn (string $column): array => ['OR' => [
            [$column => ['LIKE', 'PluginGrcmanager%']],
            [$column => ['LIKE', 'GlpiPlugin\\\\Grcmanager\\\\%']],
        ]];
        $rules = new QuerySubQuery([
            'SELECT' => 'id',
            'FROM'   => 'glpi_rules',
            'WHERE'  => ['sub_type' => ['LIKE', 'RulePluginGrcmanager%']],
        ]);

        return [
            'glpi_configs'        => ['mode' => self::MODE_REPLACE, 'where' => ['context' => 'plugin:grcmanager']],
            'glpi_profilerights'  => ['mode' => self::MODE_REPLACE, 'where' => ['OR' => [
                ['name' => ['LIKE', 'plugin\\_grcmanager%']],
                ['name' => ['LIKE', 'rule\\_grcmanager%']],
            ]]],
            'glpi_rulecriterias'  => ['mode' => self::MODE_REPLACE, 'where' => ['rules_id' => $rules]],
            'glpi_ruleactions'    => ['mode' => self::MODE_REPLACE, 'where' => ['rules_id' => $rules]],
            'glpi_rules'          => [
                'mode'  => self::MODE_REPLACE,
                'where' => ['sub_type' => ['LIKE', 'RulePluginGrcmanager%']],
            ],
            'glpi_notepads'       => ['mode' => self::MODE_MERGE, 'where' => $itemtype('itemtype')],
            'glpi_savedsearches'  => ['mode' => self::MODE_MERGE, 'where' => $itemtype('itemtype')],
            'glpi_documents_items' => ['mode' => self::MODE_MERGE, 'where' => $itemtype('itemtype')],
            'glpi_items_tickets'  => ['mode' => self::MODE_MERGE, 'where' => $itemtype('itemtype')],
            'glpi_itilfollowups'  => ['mode' => self::MODE_MERGE, 'where' => $itemtype('itemtype')],
            'glpi_itilsolutions'  => ['mode' => self::MODE_MERGE, 'where' => $itemtype('itemtype')],
            'glpi_logs'           => ['mode' => self::MODE_MERGE, 'where' => ['OR' => [
                $itemtype('itemtype'),
                $itemtype('itemtype_link'),
            ]]],
        ];
    }

    /**
     * Issue #1860 : fichiers d'export du dossier, du plus récent au plus ancien, avec la version de
     * leurs données lue dans l'en-tête (null si inconnue). Un fichier illisible est listé tout de même
     * (`readable` faux) : l'administrateur doit le voir pour le supprimer.
     *
     * @return list<array{
     *     name: string,
     *     bytes: int,
     *     created_at: string,
     *     data_version: string|null,
     *     plugin_version: string,
     *     readable: bool
     * }>
     */
    public static function listFiles(?string $directory = null): array
    {
        $directory ??= self::directory();
        $paths = glob($directory . '/grcmanager-*.jsonl.gz') ?: [];
        $files = [];
        foreach ($paths as $path) {
            $line = [
                'name'           => basename($path),
                'bytes'          => (int) filesize($path),
                'created_at'     => date('c', (int) filemtime($path)),
                'data_version'   => null,
                'plugin_version' => '',
                'readable'       => false,
            ];
            try {
                $header = (new BackupFileReader($path))->header();
                $line['created_at'] = (string) ($header['created_at'] ?? $line['created_at']);
                $line['data_version'] = SnapshotPolicy::fileDataVersion($header);
                $line['plugin_version'] = (string) ($header['plugin_version'] ?? '');
                $line['readable'] = ($header['plugin'] ?? '') === 'grcmanager';
            } catch (Throwable) {
                // Fichier tronqué ou étranger : listé comme illisible.
            }
            $files[] = $line;
        }
        usort($files, static fn (array $a, array $b): int => strcmp($b['created_at'], $a['created_at']));

        return $files;
    }

    /** @return list<string> tables du plugin présentes en base, triées */
    public static function pluginTables(): array
    {
        global $DB;

        $tables = [];
        foreach ($DB->listTables(self::TABLE_PATTERN) as $row) {
            $tables[] = (string) $row['TABLE_NAME'];
        }
        sort($tables);

        return $tables;
    }

    /**
     * Exporte les données dans un nouveau fichier du dossier donné (dossier des sauvegardes du
     * plugin par défaut). Lève une RuntimeException si le fichier ne peut pas être écrit en entier :
     * aucun fichier partiel n'est laissé.
     *
     * @param list<string>|null $onlyTables tables à exporter (toutes si null) ; sert aux tests
     * @return array{path: string, tables: int, rows: int, seconds: float, bytes: int}
     */
    public static function export(?string $directory = null, ?array $onlyTables = null): array
    {
        global $DB;

        $start = microtime(true);
        $directory ??= self::directory();
        if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create the backup folder ' . $directory);
        }
        if (!is_writable($directory)) {
            throw new RuntimeException('The backup folder is not writable: ' . $directory);
        }
        $path = $directory . '/grcmanager-' . PLUGIN_GRCMANAGER_VERSION . '-' . date('Ymd-His') . '-'
            . bin2hex(random_bytes(3)) . '.jsonl.gz';

        $writer = new BackupFileWriter($path, [
            'plugin'         => 'grcmanager',
            // Issue #1860 : version du code qui écrit le fichier, et version des données exportées
            // (différentes si la mise à jour n'a pas été lancée ; vide si elle a échoué).
            'plugin_version' => PLUGIN_GRCMANAGER_VERSION,
            'data_version'   => MigrationSnapshot::dataVersion() ?? '',
            'glpi_version'   => defined('GLPI_VERSION') ? GLPI_VERSION : '',
            'created_at'     => date('c'),
            'secrets'        => 'encrypted with the GLPI key (config/glpicrypt.key)',
        ]);
        try {
            foreach (self::plan($onlyTables) as $table => $scope) {
                if (!$DB->tableExists($table)) {
                    continue;
                }
                $columns = array_keys($DB->listFields($table, false));
                $writer->beginTable($table, $scope['mode'], $columns);
                if (in_array($table, self::WITHOUT_CONTENT, true)) {
                    continue;
                }
                foreach (self::readRows($table, $columns, $scope['where']) as $row) {
                    $writer->row($row);
                }
            }
            $totals = $writer->finish();
        } catch (Throwable $e) {
            $writer->abort();
            throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage(), 0, $e);
        }

        return $totals + [
            'path'    => $path,
            'seconds' => round(microtime(true) - $start, 2),
            'bytes'   => (int) filesize($path),
        ];
    }

    /**
     * Restaure un fichier d'export. Sans $apply, simulation : rien n'est écrit, le rapport dit ce
     * qui serait fait. Avec $apply, la simulation est d'abord refaite ; s'il reste un problème
     * bloquant, rien n'est écrit. L'écriture se fait dans une transaction : tout ou rien.
     *
     * - table du plugin : son contenu est remplacé par celui du fichier (sauf tables en ajout seul) ;
     * - lignes du plugin dans les tables de GLPI : remplacées (réglages, droits, règles) ou ajoutées
     *   si absentes (notes, liens, historique...) ;
     * - une ligne dont l'identifiant est déjà pris par une autre donnée est ignorée et comptée
     *   (« conflits ») ; une colonne inconnue de la version installée est ignorée et signalée.
     *
     * @param list<string>|null $onlyTables tables à restaurer (toutes si null) ; sert aux tests
     * @return array{
     *     header: array<string, mixed>,
     *     applied: bool,
     *     blocking: list<string>,
     *     warnings: list<string>,
     *     tables: array<string, array{mode: string, rows: int, deleted: int, conflicts: int, inserted: int}>
     * }
     */
    public static function restore(
        string $path,
        bool $apply,
        ?array $onlyTables = null,
        bool $allowVersionMismatch = false
    ): array {
        global $DB;

        $report = self::simulate(new BackupFileReader($path), $onlyTables, $allowVersionMismatch);
        if (!$apply || $report['blocking'] !== []) {
            return $report;
        }

        $DB->beginTransaction();
        try {
            foreach ((new BackupFileReader($path))->tables() as $section) {
                $table = $section['table'];
                if (!isset($report['tables'][$table])) {
                    continue;
                }
                $mode = $report['tables'][$table]['mode'];
                $where = self::scopeWhere($table);
                if ($mode === self::MODE_REPLACE) {
                    $report['tables'][$table]['deleted'] = self::countScope($table);
                    $DB->delete($table, $where);
                }
                $fields = $DB->listFields($table, false);
                $inserted = 0;
                foreach (self::chunks($section['rows']) as $rows) {
                    $taken = self::takenIds($table, $rows);
                    foreach ($rows as $row) {
                        if (isset($row['id']) && isset($taken[(string) $row['id']])) {
                            continue;
                        }
                        $DB->insert($table, array_intersect_key($row, $fields));
                        $inserted++;
                    }
                }
                $report['tables'][$table]['inserted'] = $inserted;
            }
            $DB->commit();
        } catch (Throwable $e) {
            $DB->rollBack();
            throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage(), 0, $e);
        }
        // Issue #1860 : les données restaurées sont écrites dans le schéma de la version installée.
        MigrationSnapshot::recordDataVersion(PLUGIN_GRCMANAGER_VERSION);
        $report['applied'] = true;

        return $report;
    }

    /**
     * @param list<string>|null $onlyTables
     * @return array<string, array{mode: string, where: array<mixed>}>
     */
    private static function plan(?array $onlyTables): array
    {
        $plan = [];
        foreach (self::pluginTables() as $table) {
            $plan[$table] = ['mode' => self::modeOf($table), 'where' => [new QueryExpression('true')]];
        }
        $plan += self::coreScope();
        if ($onlyTables !== null) {
            $plan = array_intersect_key($plan, array_flip($onlyTables));
        }

        return $plan;
    }

    private static function modeOf(string $table): string
    {
        if (in_array($table, self::APPEND_ONLY_TABLES, true)) {
            return self::MODE_MERGE;
        }

        return self::coreScope()[$table]['mode'] ?? self::MODE_REPLACE;
    }

    /** @return array<mixed> lignes du plugin dans la table (toutes pour une table du plugin) */
    private static function scopeWhere(string $table): array
    {
        return self::coreScope()[$table]['where'] ?? [new QueryExpression('true')];
    }

    private static function isAllowed(string $table): bool
    {
        return (str_starts_with($table, 'glpi_plugin_grcmanager_') && preg_match('/^[a-z0-9_]+$/', $table) === 1)
            || isset(self::coreScope()[$table]);
    }

    /**
     * Lecture par pages : par identifiant croissant quand la table en a un, sinon par décalage.
     *
     * @param list<string> $columns
     * @param array<mixed> $where
     * @return \Generator<int, list<mixed>>
     */
    private static function readRows(string $table, array $columns, array $where): \Generator
    {
        global $DB;

        $hasId = in_array('id', $columns, true);
        $lastId = 0;
        $offset = 0;
        do {
            $criteria = ['FROM' => $table, 'WHERE' => $where, 'LIMIT' => self::PAGE];
            if ($hasId) {
                $criteria['WHERE'] = [$where, 'id' => ['>', $lastId]];
                $criteria['ORDER'] = 'id';
            } else {
                $criteria['START'] = $offset;
            }
            $count = 0;
            foreach ($DB->request($criteria) as $row) {
                $count++;
                if ($hasId) {
                    $lastId = (int) $row['id'];
                }
                $values = [];
                foreach ($columns as $column) {
                    $values[] = $row[$column] ?? null;
                }
                yield $values;
            }
            $offset += $count;
        } while ($count === self::PAGE);
    }

    /**
     * @param list<string>|null $onlyTables
     * @return array{
     *     header: array<string, mixed>,
     *     applied: bool,
     *     blocking: list<string>,
     *     warnings: list<string>,
     *     tables: array<string, array{mode: string, rows: int, deleted: int, conflicts: int, inserted: int}>
     * }
     */
    private static function simulate(BackupFileReader $reader, ?array $onlyTables, bool $allowVersionMismatch): array
    {
        global $DB;

        $header = $reader->header();
        $report = ['header' => $header, 'applied' => false, 'blocking' => [], 'warnings' => [], 'tables' => []];
        if (($header['plugin'] ?? '') !== 'grcmanager') {
            $report['blocking'][] = __('This file was not written by the GRC Manager plugin.', 'grcmanager');

            return $report;
        }
        // Issue #1860 : comparaison sur la version des données du fichier, pas sur celle du code
        // qui l'a écrit (les fichiers plus anciens n'ont que la seconde).
        $version = SnapshotPolicy::fileDataVersion($header);
        if ($version !== PLUGIN_GRCMANAGER_VERSION) {
            $message = sprintf(
                __('The file comes from version %1$s and the installed plugin is version %2$s.', 'grcmanager'),
                $version ?? __('unknown', 'grcmanager'),
                PLUGIN_GRCMANAGER_VERSION
            );
            if ($allowVersionMismatch) {
                $report['warnings'][] = $message;
            } else {
                $report['blocking'][] = $message . ' ' . __(
                    'Install the same version first, restore, then update; or use --allow-version-mismatch.',
                    'grcmanager'
                );
            }
        }
        if (self::pluginTables() === []) {
            $report['blocking'][] = __(
                'The plugin is not installed: install it (and activate it) before restoring.',
                'grcmanager'
            );

            return $report;
        }

        foreach ($reader->tables() as $section) {
            $table = $section['table'];
            if ($onlyTables !== null && !in_array($table, $onlyTables, true)) {
                continue;
            }
            if (!self::isAllowed($table)) {
                $report['blocking'][] = sprintf(
                    __('Table %s is not part of the plugin data: file refused.', 'grcmanager'),
                    $table
                );
                continue;
            }
            if (!$DB->tableExists($table)) {
                $report['warnings'][] = sprintf(
                    __('Table %s does not exist in the installed version: skipped.', 'grcmanager'),
                    $table
                );
                continue;
            }
            $fields = $DB->listFields($table, false);
            $unknown = array_diff($section['columns'], array_keys($fields));
            if ($unknown !== []) {
                $report['warnings'][] = sprintf(
                    __('Table %1$s: columns unknown to the installed version, ignored: %2$s.', 'grcmanager'),
                    $table,
                    implode(', ', $unknown)
                );
            }
            $mode = self::modeOf($table);
            $rows = 0;
            $conflicts = 0;
            foreach (self::chunks($section['rows']) as $chunk) {
                $rows += count($chunk);
                $conflicts += count(self::takenIds($table, $chunk, $mode === self::MODE_REPLACE));
            }
            $report['tables'][$table] = [
                'mode'      => $mode,
                'rows'      => $rows,
                'deleted'   => $mode === self::MODE_REPLACE ? self::countScope($table) : 0,
                'conflicts' => $conflicts,
                'inserted'  => 0,
            ];
        }

        return $report;
    }

    private static function countScope(string $table): int
    {
        global $DB;

        $row = $DB->request(['COUNT' => 'cpt', 'FROM' => $table, 'WHERE' => self::scopeWhere($table)])->current();

        return (int) ($row['cpt'] ?? 0);
    }

    /**
     * Identifiants du lot déjà présents en base et qui resteraient après la suppression :
     * - mode « ajout » : toute ligne de même identifiant (elle est gardée, celle du fichier ignorée) ;
     * - mode « remplacement » : seulement hors du périmètre supprimé (ligne d'une autre donnée).
     *
     * @param list<array<string, mixed>> $rows
     * @return array<string, true>
     */
    private static function takenIds(string $table, array $rows, ?bool $replaceBeforeInsert = null): array
    {
        global $DB;

        $ids = [];
        foreach ($rows as $row) {
            if (isset($row['id'])) {
                $ids[] = (int) $row['id'];
            }
        }
        if ($ids === []) {
            return [];
        }
        $where = ['id' => $ids];
        // Pendant l'écriture réelle, le périmètre est déjà supprimé : la requête suffit telle quelle.
        if ($replaceBeforeInsert === true) {
            $where = [$where, ['NOT' => self::scopeWhere($table)]];
        }
        $taken = [];
        foreach ($DB->request(['SELECT' => 'id', 'FROM' => $table, 'WHERE' => $where]) as $row) {
            $taken[(string) $row['id']] = true;
        }

        return $taken;
    }

    /**
     * @param iterable<array<string, mixed>> $rows
     * @return \Generator<int, list<array<string, mixed>>>
     */
    private static function chunks(iterable $rows): \Generator
    {
        $chunk = [];
        foreach ($rows as $row) {
            $chunk[] = $row;
            if (count($chunk) === self::ID_CHUNK) {
                yield $chunk;
                $chunk = [];
            }
        }
        if ($chunk !== []) {
            yield $chunk;
        }
    }
}
