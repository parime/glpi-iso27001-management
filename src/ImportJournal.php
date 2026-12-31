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

namespace GlpiPlugin\Grcmanager;

use CommonDBTM;
use GlpiPlugin\Grcmanager\Install\ImportJournalTables as Tables;
use Html;
use Session;

/**
 * Trace d'un import confirmé et annulation de ce qu'il a créé (idée reprise de Configuration GLPI Auto).
 *
 * Annuler ne supprime qu'un élément créé par l'import et resté tel quel : même contenu, et rien de rattaché ni de
 * retiré depuis (action de traitement, document, ticket, actif, mesure...). Le reste est gardé et la raison est
 * donnée. Un élément que l'import a modifié garde ses nouvelles valeurs : son ancien état n'est pas connu ici.
 *
 * Droits : ceux de GLPI sur chaque élément, READ pour le voir dans la liste, PURGE pour le retirer.
 */
class ImportJournal extends CommonDBTM
{
    public const REASON_MODIFIED = 'modified';
    public const REASON_LINKED = 'linked';
    public const REASON_RIGHT = 'right';

    /** Imports montrés dans la page. */
    public const MAX_SHOWN = 10;

    /** Durée de conservation du journal (jours). */
    private const KEPT_DAYS = 365;

    /** Champs qui changent sans que personne ne modifie l'élément (date, actions automatiques du registre). */
    private const IGNORED_FIELDS = ['date_mod' => true, 'date_target_alert' => true, 'annual_loss_expectancy' => true];

    /**
     * Tables qui citent un élément sans être un ajout de quelqu'un : historique, rappels et envois, consultations,
     * verrou de lecture, et ce journal.
     */
    private const IGNORED_TABLES = [
        'glpi_logs', 'glpi_alerts', 'glpi_queuednotifications', 'glpi_queuedwebhooks', 'glpi_objectlocks',
        'glpi_plugin_grcmanager_auditlogs', 'glpi_plugin_grcmanager_documentaccesses', Tables::ITEMS,
    ];

    public static function getTable($classname = null)
    {
        return Tables::RUNS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Import', 'Imports', $nb, 'grcmanager');
    }

    // ------------------------------------------------------------------ Enregistrement.

    /**
     * @param class-string<CommonDBTM> $itemtype
     * @param list<int> $created éléments créés, dans leur état final
     * @return int identifiant, 0 si l'import n'a rien créé ni modifié
     */
    public static function record(string $itemtype, array $created, int $updated, string $file): int
    {
        global $DB;

        if ($created === [] && $updated === 0) {
            return 0;
        }
        self::prune();
        $run = new self();
        $id = (int) $run->add([
            'entities_id'   => (int) ($_SESSION['glpiactive_entity'] ?? 0),
            'itemtype'      => $itemtype,
            'file_name'     => mb_substr($file, 0, 255),
            'users_id'      => (int) Session::getLoginUserID(),
            'created_count' => count($created),
            'updated_count' => $updated,
        ]);
        if ($id > 0) {
            foreach (self::signatures($itemtype, $created) as $itemsId => $signature) {
                $DB->insert(Tables::ITEMS, [
                    Tables::FK   => $id,
                    'itemtype'   => $itemtype,
                    'items_id'   => $itemsId,
                    'item_hash'  => $signature['item'],
                    'links_hash' => $signature['links'],
                ]);
            }
        }

        return $id;
    }

    private static function prune(): void
    {
        global $DB;

        $limit = date('Y-m-d H:i:s', (int) strtotime(
            '-' . self::KEPT_DAYS . ' days',
            (int) strtotime(Session::getCurrentTime() ?? date('Y-m-d H:i:s'))
        ));
        $old = array_column(iterator_to_array($DB->request([
            'SELECT' => ['id'], 'FROM' => Tables::RUNS, 'WHERE' => ['date_creation' => ['<', $limit]],
        ]), false), 'id');
        if ($old !== []) {
            $DB->delete(Tables::ITEMS, [Tables::FK => $old]);
            $DB->delete(Tables::RUNS, ['id' => $old]);
        }
    }

    // ------------------------------------------------------------------ Lecture.

    /**
     * Derniers imports de ce type, des entités de la session.
     *
     * @param class-string<CommonDBTM> $itemtype
     * @return list<array{id: int, date: string, file: string, user: string, created: int, updated: int,
     *     deleted: int, date_undo: string, left: int}>
     */
    public static function latest(string $itemtype): array
    {
        global $DB;

        if (!$DB->tableExists(Tables::RUNS)) {
            return [];
        }
        $runs = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::RUNS,
                'WHERE' => ['itemtype' => $itemtype] + getEntitiesRestrictCriteria(Tables::RUNS),
                'ORDER' => ['id DESC'],
                'LIMIT' => self::MAX_SHOWN,
            ]) as $row
        ) {
            $runs[] = [
                'id'        => (int) $row['id'],
                'date'      => (string) $row['date_creation'],
                'file'      => (string) $row['file_name'],
                'user'      => (int) $row['users_id'] > 0 ? (string) getUserName((int) $row['users_id']) : '',
                'created'   => (int) $row['created_count'],
                'updated'   => (int) $row['updated_count'],
                'deleted'   => (int) $row['deleted_count'],
                'date_undo' => (string) ($row['date_undo'] ?? ''),
                'left'      => countElementsInTable(Tables::ITEMS, [Tables::FK => (int) $row['id']]),
            ];
        }

        return $runs;
    }

    /**
     * Import de ce type que la personne peut voir, sinon null.
     *
     * @param class-string<CommonDBTM> $itemtype
     */
    public static function accessible(int $id, string $itemtype): ?self
    {
        $run = new self();

        return $id > 0 && $run->getFromDB($id) && $run->fields['itemtype'] === $itemtype
            && Session::haveAccessToEntity((int) $run->fields['entities_id']) ? $run : null;
    }

    /**
     * Ce que l'annulation supprimerait et garderait, pour la personne connectée. « hidden » : éléments qu'elle
     * ne peut pas lire, gardés ; « gone » : déjà supprimés.
     *
     * @return array{removable: array<int, array{name: string, url: string}>,
     *     kept: array<int, array{name: string, url: string, reason: string}>, hidden: int, gone: int}
     */
    public function review(): array
    {
        global $DB;

        $review = ['removable' => [], 'kept' => [], 'hidden' => 0, 'gone' => 0];
        $itemtype = (string) $this->fields['itemtype'];
        if (!is_a($itemtype, CommonDBTM::class, true)) {
            return $review;
        }
        $lines = [];
        foreach ($DB->request(['FROM' => Tables::ITEMS, 'WHERE' => [Tables::FK => (int) $this->getID()]]) as $row) {
            $lines[(int) $row['items_id']] = $row;
        }
        $signatures = self::signatures($itemtype, array_keys($lines));
        foreach ($lines as $itemsId => $line) {
            $item = new $itemtype();
            if (!isset($signatures[$itemsId]) || !$item->getFromDB($itemsId)) {
                $review['gone']++;
                continue;
            }
            if (!$item->can($itemsId, READ)) {
                $review['hidden']++;
                continue;
            }
            $entry = ['name' => (string) $item->fields[$itemtype::getNameField()], 'url' => $item->getLinkURL()];
            $reason = match (true) {
                $signatures[$itemsId]['item'] !== $line['item_hash']   => self::REASON_MODIFIED,
                $signatures[$itemsId]['links'] !== $line['links_hash'] => self::REASON_LINKED,
                !$item->can($itemsId, PURGE)                           => self::REASON_RIGHT,
                default                                                => '',
            };
            if ($reason === '') {
                $review['removable'][$itemsId] = $entry;
            } else {
                $review['kept'][$itemsId] = $entry + ['reason' => $reason];
            }
        }

        return $review;
    }

    public static function reasonLabel(string $reason): string
    {
        return match ($reason) {
            self::REASON_MODIFIED => __('Modified since the import', 'grcmanager'),
            self::REASON_LINKED   => __('Something was added to it or removed from it since the import', 'grcmanager'),
            self::REASON_RIGHT    => __('You are not allowed to delete it', 'grcmanager'),
            default               => $reason,
        };
    }

    // ------------------------------------------------------------------ Annulation.

    /**
     * Retire définitivement ce que review() déclare intact, calculé de nouveau ici : l'état a pu changer depuis
     * l'affichage de la question.
     *
     * @return array{deleted: int, kept: int}
     */
    public function undo(): array
    {
        global $DB;

        $review = $this->review();
        $itemtype = (string) $this->fields['itemtype'];
        $deleted = 0;
        foreach (array_keys($review['removable']) as $itemsId) {
            $item = new $itemtype();
            if ($item->can($itemsId, PURGE) && $item->delete(['id' => $itemsId], true)) {
                $DB->delete(Tables::ITEMS, [Tables::FK => (int) $this->getID(), 'items_id' => $itemsId]);
                $deleted++;
            }
        }
        $kept = count($review['kept']) + $review['hidden'] + count($review['removable']) - $deleted;
        if ($deleted > 0) {
            $this->update([
                'id'            => (int) $this->getID(),
                'deleted_count' => (int) $this->fields['deleted_count'] + $deleted,
                'date_undo'     => Session::getCurrentTime() ?? date('Y-m-d H:i:s'),
            ]);
        }

        return ['deleted' => $deleted, 'kept' => $kept];
    }

    // ------------------------------------------------------------------ Empreintes.

    /**
     * Empreintes de chaque élément présent : son contenu, et les lignes des autres tables qui le citent, par sa
     * clé étrangère ou par « itemtype » et « items_id » (tables de GLPI et des plugins).
     *
     * @param class-string<CommonDBTM> $itemtype
     * @param list<int> $ids
     * @return array<int, array{item: string, links: string}>
     */
    private static function signatures(string $itemtype, array $ids): array
    {
        global $DB;

        if ($ids === []) {
            return [];
        }
        $items = [];
        foreach ($DB->request(['FROM' => $itemtype::getTable(), 'WHERE' => ['id' => $ids]]) as $row) {
            $items[(int) $row['id']] = self::hash([array_diff_key($row, self::IGNORED_FIELDS)]);
        }
        $links = array_fill_keys(array_keys($items), []);
        foreach (self::citingColumns($itemtype) as [$table, $column, $where]) {
            foreach (
                $DB->request(['FROM' => $table, 'WHERE' => $where + [$column => $ids], 'ORDER' => ['id']]) as $row
            ) {
                $itemsId = (int) $row[$column];
                if (isset($links[$itemsId])) {
                    $links[$itemsId][] = [$table, $column, array_diff_key($row, self::IGNORED_FIELDS)];
                }
            }
        }
        $signatures = [];
        foreach ($items as $itemsId => $hash) {
            $signatures[$itemsId] = ['item' => $hash, 'links' => self::hash($links[$itemsId])];
        }

        return $signatures;
    }

    /** @param array<mixed> $rows */
    private static function hash(array $rows): string
    {
        return hash('sha256', (string) json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * Colonnes des autres tables qui peuvent citer un élément de ce type.
     *
     * @param class-string<CommonDBTM> $itemtype
     * @return list<array{0: string, 1: string, 2: array<string, string>}> table, colonne, filtre
     */
    private static function citingColumns(string $itemtype): array
    {
        global $DB;

        $foreignKey = (string) getForeignKeyFieldForItemType($itemtype);
        $columns = [];
        foreach (
            $DB->request([
                'SELECT' => ['TABLE_NAME AS table_name', 'COLUMN_NAME AS column_name'],
                'FROM'   => 'information_schema.COLUMNS',
                'WHERE'  => [
                    'TABLE_SCHEMA' => $DB->dbdefault,
                    'TABLE_NAME'   => ['LIKE', 'glpi\_%'],
                    'OR'           => [
                        ['COLUMN_NAME' => ['id', 'itemtype', 'items_id', $foreignKey]],
                        ['COLUMN_NAME' => ['LIKE', addcslashes($foreignKey, '_') . '\_%']],
                    ],
                ],
                'ORDER'  => ['TABLE_NAME', 'COLUMN_NAME'],
            ]) as $row
        ) {
            $columns[(string) $row['table_name']][] = (string) $row['column_name'];
        }
        $citing = [];
        foreach ($columns as $table => $names) {
            if (in_array($table, self::IGNORED_TABLES, true) || !in_array('id', $names, true)) {
                continue;
            }
            foreach ($names as $name) {
                if (str_starts_with($name, $foreignKey)) {
                    $citing[] = [$table, $name, []];
                }
            }
            if (in_array('itemtype', $names, true) && in_array('items_id', $names, true)) {
                $citing[] = [$table, 'items_id', ['itemtype' => $itemtype]];
            }
        }

        return $citing;
    }

    // ------------------------------------------------------------------ Page.

    /**
     * Données de l'encadré d'annulation (templates/_import_undo.html.twig).
     *
     * @return array<string, mixed>
     */
    public function undoData(): array
    {
        $review = $this->review();

        return [
            'id'        => (int) $this->getID(),
            'file'      => (string) $this->fields['file_name'],
            'date'      => (string) Html::convDateTime((string) $this->fields['date_creation']),
            'updated'   => (int) $this->fields['updated_count'],
            'removable' => array_values($review['removable']),
            'kept'      => array_values(array_map(
                static fn (array $entry): array => ['reason' => self::reasonLabel($entry['reason'])] + $entry,
                $review['kept']
            )),
            'hidden'    => $review['hidden'],
        ];
    }
}
