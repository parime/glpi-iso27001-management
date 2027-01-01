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
use GlpiPlugin\Grcmanager\ImportUndo\ImportedType;
use GlpiPlugin\Grcmanager\Install\ImportJournalTables as Tables;
use GlpiPlugin\Grcmanager\Services\Import\ImportChanges;
use Html;
use Session;

/**
 * Trace d'un import confirmé et annulation de ce qu'il a fait (idée reprise de Configuration GLPI Auto). Commun à tous
 * les imports : ce qui est propre à un type est dans ImportUndo\ImportedType.
 *
 * - Élément créé par l'import : supprimé s'il est resté tel quel, même contenu et rien de rattaché ni de retiré depuis
 *   (action de traitement, document, ticket, actif, mesure, évaluation...).
 * - Élément modifié par l'import : chaque champ retrouve son ancienne valeur s'il a encore celle posée par l'import.
 *
 * Le reste est gardé et la raison est donnée. Rien n'est fait sans l'avoir montré.
 *
 * Droits : ceux de GLPI sur chaque élément, READ pour le voir dans la liste, PURGE pour le retirer, UPDATE pour lui
 * rendre ses anciennes valeurs.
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

    /** Page d'annulation, commune à tous les imports. */
    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/importjournal.form.php';
    }

    // ------------------------------------------------------------------ Enregistrement.

    /**
     * Appelé par ImportRecorder::save().
     *
     * @param array<string, list<int>> $created type => éléments créés, dans leur état final
     * @param array<string, array<int, array<string, array{old: mixed, new: mixed}>>> $changed type => élément =>
     *     champs changés
     * @return int identifiant, 0 si l'import n'a rien changé
     */
    public static function record(
        string $kind,
        array $created,
        array $changed,
        string $file,
        ?CommonDBTM $owner = null,
        string $note = '',
        int $completed = 0
    ): int {
        global $DB;

        $createdCount = array_sum(array_map('count', $created));
        $updatedCount = array_sum(array_map('count', $changed)) + $completed;
        if ($createdCount + $updatedCount === 0 && $note === '') {
            return 0;
        }
        self::prune();
        $run = new self();
        $id = (int) $run->add([
            'entities_id'    => $owner !== null && $owner->isEntityAssign()
                ? (int) $owner->getEntityID() : (int) ($_SESSION['glpiactive_entity'] ?? 0),
            'itemtype'       => $kind,
            'owner_itemtype' => $owner !== null ? $owner::class : '',
            'owner_items_id' => $owner !== null ? (int) $owner->getID() : 0,
            'file_name'      => mb_substr($file, 0, 255),
            'note'           => $note,
            'users_id'       => (int) Session::getLoginUserID(),
            'created_count'  => $createdCount,
            'updated_count'  => $updatedCount,
        ]);
        if ($id <= 0) {
            return 0;
        }
        foreach ($created as $type => $ids) {
            foreach (self::signatures($type, $ids) as $itemsId => $signature) {
                $DB->insert(Tables::ITEMS, [
                    Tables::FK   => $id,
                    'itemtype'   => $type,
                    'items_id'   => $itemsId,
                    'item_hash'  => $signature['item'],
                    'links_hash' => $signature['links'],
                ]);
            }
        }
        foreach ($changed as $type => $items) {
            foreach ($items as $itemsId => $changes) {
                $DB->insert(Tables::ITEMS, [
                    Tables::FK   => $id,
                    'itemtype'   => $type,
                    'items_id'   => $itemsId,
                    'old_values' => ImportChanges::encode($changes),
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
        // Les anciennes valeurs d'un élément supprimé depuis ne servent plus à rien.
        foreach ($DB->request(['SELECT' => ['itemtype'], 'DISTINCT' => true, 'FROM' => Tables::ITEMS]) as $row) {
            $table = ImportedType::get((string) $row['itemtype'])?->table();
            if ($table === null) {
                continue;
            }
            $gone = array_column(iterator_to_array($DB->request([
                'SELECT'    => [Tables::ITEMS . '.id'],
                'FROM'      => Tables::ITEMS,
                'LEFT JOIN' => [$table => ['ON' => [Tables::ITEMS => 'items_id', $table => 'id']]],
                'WHERE'     => [Tables::ITEMS . '.itemtype' => $row['itemtype'], $table . '.id' => null],
            ]), false), 'id');
            if ($gone !== []) {
                $DB->delete(Tables::ITEMS, ['id' => $gone]);
            }
        }
    }

    // ------------------------------------------------------------------ Lecture.

    /** Fiche à laquelle l'import appartient ; null pour un registre, ou si elle a été supprimée. */
    public function owner(): ?CommonDBTM
    {
        $itemtype = (string) $this->fields['owner_itemtype'];
        $owner = is_a($itemtype, CommonDBTM::class, true) ? new $itemtype() : null; // nosemgrep

        return $owner !== null && $owner->getFromDB((int) $this->fields['owner_items_id']) ? $owner : null;
    }

    private function type(): ?ImportedType
    {
        return ImportedType::get((string) $this->fields['itemtype']);
    }

    /**
     * Encadré « Derniers imports » d'une page (templates/_import_journal.html.twig) : imports de ce type, des entités
     * de la session ou de la fiche donnée. Vide sans le droit d'ouvrir la page.
     *
     * @return array{runs: list<array<string, mixed>>, can_undo: bool}
     */
    public static function latest(string $kind, ?CommonDBTM $owner = null): array
    {
        global $DB;

        $type = ImportedType::get($kind);
        if ($type === null || !$DB->tableExists(Tables::RUNS) || !$type->canOpen($owner)) {
            return ['runs' => [], 'can_undo' => false];
        }
        $where = $owner !== null
            ? ['owner_itemtype' => $owner::class, 'owner_items_id' => (int) $owner->getID()]
            : ['owner_itemtype' => ''] + getEntitiesRestrictCriteria(Tables::RUNS);
        $runs = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::RUNS,
                'WHERE' => ['itemtype' => $kind] + $where,
                'ORDER' => ['id DESC'],
                'LIMIT' => self::MAX_SHOWN,
            ]) as $row
        ) {
            $runs[] = [
                'id'        => (int) $row['id'],
                'url'       => self::getFormURL() . '?id=' . (int) $row['id'],
                'date'      => (string) $row['date_creation'],
                'file'      => (string) $row['file_name'],
                'user'      => (int) $row['users_id'] > 0 ? (string) getUserName((int) $row['users_id']) : '',
                'note'      => $type->noteLabel((string) $row['note']),
                'created'   => (int) $row['created_count'],
                'updated'   => (int) $row['updated_count'],
                'deleted'   => (int) $row['deleted_count'],
                'restored'  => (int) $row['restored_count'],
                'date_undo' => (string) ($row['date_undo'] ?? ''),
                'left'      => countElementsInTable(Tables::ITEMS, [Tables::FK => (int) $row['id']]),
            ];
        }

        return ['runs' => $runs, 'can_undo' => $type->canUndo($owner)];
    }

    /** Import que la personne peut voir : droit de sa page, et accès à son entité ou à sa fiche ; sinon null. */
    public static function accessible(int $id): ?self
    {
        $run = new self();
        if ($id <= 0 || !$run->getFromDB($id)) {
            return null;
        }
        $owner = $run->owner();
        if ($owner === null && $run->fields['owner_itemtype'] !== '') {
            return null;
        }
        $reachable = $owner !== null
            ? $owner->can((int) $owner->getID(), READ)
            : Session::haveAccessToEntity((int) $run->fields['entities_id']);

        return $reachable && ($run->type()?->canOpen($owner) ?? false) ? $run : null;
    }

    /**
     * Ce que l'annulation supprimerait, remettrait et garderait, pour la personne connectée. « hidden » : éléments
     * qu'elle ne peut pas lire, gardés ; « gone » : déjà supprimés. Un élément modifié peut être à la fois dans
     * « restorable » et dans « kept », pour des champs différents.
     *
     * @return array{
     *     removable: list<array{line: int, type: string, id: int, name: string, url: string}>,
     *     restorable: list<array{line: int, type: string, id: int, name: string, url: string,
     *         changes: array<string, array{old: mixed, new: mixed}>,
     *         all: array<string, array{old: mixed, new: mixed}>}>,
     *     kept: list<array{type: string, id: int, name: string, url: string, reason: string, fields: list<string>}>,
     *     hidden: int, gone: int}
     */
    public function review(): array
    {
        global $DB;

        $review = ['removable' => [], 'restorable' => [], 'kept' => [], 'hidden' => 0, 'gone' => 0];
        $lines = [];
        foreach (
            $DB->request([
                'FROM' => Tables::ITEMS, 'WHERE' => [Tables::FK => (int) $this->getID()], 'ORDER' => ['id'],
            ]) as $line
        ) {
            $lines[(string) $line['itemtype']][(int) $line['items_id']] = $line;
        }
        foreach ($lines as $key => $typeLines) {
            $type = ImportedType::get($key);
            if ($type === null) {
                $review['hidden'] += count($typeLines);
                continue;
            }
            $created = array_filter(
                $typeLines,
                static fn (array $line): bool => (string) $line['old_values'] === ''
            );
            $signatures = self::signatures($key, array_keys($created));
            $values = $type->values(array_keys(array_diff_key($typeLines, $created)));
            foreach ($type->rows(array_keys($typeLines)) as $id => $row) {
                $line = $typeLines[$id];
                unset($typeLines[$id]);
                if (!$type->can($id, READ)) {
                    $review['hidden']++;
                    continue;
                }
                $entry = ['type' => $key, 'id' => $id] + $type->describe($row);
                $changes = ImportChanges::decode($line['old_values']);
                if ($changes === null) {
                    $reason = match (true) {
                        $signatures[$id]['item'] !== $line['item_hash']   => self::REASON_MODIFIED,
                        $signatures[$id]['links'] !== $line['links_hash'] => self::REASON_LINKED,
                        !$type->can($id, PURGE)                           => self::REASON_RIGHT,
                        default                                           => '',
                    };
                    if ($reason === '') {
                        $review['removable'][] = ['line' => (int) $line['id']] + $entry;
                    } else {
                        $review['kept'][] = $entry + ['reason' => $reason, 'fields' => []];
                    }
                    continue;
                }
                $reasons = self::keptFields($type, $row, $changes, $values[$id]);
                $restore = array_diff_key($changes, $reasons);
                if ($restore !== []) {
                    $review['restorable'][] = ['line' => (int) $line['id']] + $entry
                        + ['changes' => $restore, 'all' => $changes];
                }
                foreach (array_unique($reasons) as $reason) {
                    $review['kept'][] = $entry
                        + ['reason' => $reason, 'fields' => array_map('strval', array_keys($reasons, $reason, true))];
                }
            }
            $review['gone'] += count($typeLines);
        }

        return $review;
    }

    /**
     * Champs d'un élément modifié qui gardent leur valeur actuelle, avec la raison.
     *
     * @param array<string, mixed> $row
     * @param array<string, array{old: mixed, new: mixed}> $changes
     * @param array<string, mixed> $current
     * @return array<string, string>
     */
    private static function keptFields(ImportedType $type, array $row, array $changes, array $current): array
    {
        if (!$type->can((int) $row['id'], UPDATE)) {
            return array_fill_keys(array_keys($changes), ImportedType::HELD_RIGHT);
        }
        $split = ImportChanges::split($changes, $current);

        return array_fill_keys($split['touched'], ImportedType::HELD_TOUCHED)
            + ($split['restore'] !== [] ? $type->held($row, $current, $split['restore'], $split['touched']) : []);
    }

    public static function reasonLabel(string $reason, ?ImportedType $type = null): string
    {
        return match ($reason) {
            self::REASON_MODIFIED        => __('Modified since the import', 'grcmanager'),
            self::REASON_LINKED          => $type?->linkedLabel()
                ?? __('Something was added to it or removed from it since the import', 'grcmanager'),
            self::REASON_RIGHT           => __('You are not allowed to delete it', 'grcmanager'),
            ImportedType::HELD_RIGHT     => __('You are not allowed to modify it', 'grcmanager'),
            ImportedType::HELD_TOUCHED   => __('Changed again since the import', 'grcmanager'),
            ImportedType::HELD_DEPENDENT => __(
                'Putting it back would erase or contradict what was entered since the import',
                'grcmanager'
            ),
            ImportedType::HELD_DECISION  => __(
                'The register requires a decision here (signature, validation or treatment plan): change it from the '
                    . 'form',
                'grcmanager'
            ),
            ImportedType::HELD_LINK      => __(
                'Linked to an item that was deleted or that you cannot read',
                'grcmanager'
            ),
            default                      => $reason,
        };
    }

    // ------------------------------------------------------------------ Annulation.

    /**
     * Fait ce que review() annonce, calculé de nouveau ici : l'état a pu changer depuis l'affichage de la question.
     * Ce qui est traité sort du journal ; le reste y demeure, et pourra être annulé plus tard s'il le devient.
     *
     * @return array{deleted: int, restored: int, kept: int} éléments ; un élément remis en partie compte aussi comme
     *     gardé
     */
    public function undo(): array
    {
        global $DB;

        $review = $this->review();
        $done = ['deleted' => 0, 'restored' => 0];
        $kept = [];
        foreach ($review['kept'] as $entry) {
            $kept[$entry['type'] . ':' . $entry['id']] = true;
        }
        foreach ($review['removable'] as $entry) {
            $type = ImportedType::get($entry['type']);
            if ($type !== null && $type->can($entry['id'], PURGE) && $type->delete($entry['id'])) {
                $DB->delete(Tables::ITEMS, ['id' => $entry['line']]);
                $done['deleted']++;
            } else {
                $kept[$entry['type'] . ':' . $entry['id']] = true;
            }
        }
        foreach ($review['restorable'] as $entry) {
            $type = ImportedType::get($entry['type']);
            $old = array_map(static fn (array $change): mixed => $change['old'], $entry['changes']);
            if ($type !== null && $type->can($entry['id'], UPDATE)) {
                $type->restore($entry['id'], $old);
            }
            // Relu en base : seul compte ce qui a vraiment retrouvé son ancienne valeur.
            $current = $type?->values([$entry['id']])[$entry['id']] ?? [];
            $left = array_filter(
                $entry['all'],
                static fn (array $change, string $field): bool => !array_key_exists($field, $old)
                    || !array_key_exists($field, $current) || !ImportChanges::same($current[$field], $change['old']),
                ARRAY_FILTER_USE_BOTH
            );
            if ($left === []) {
                $DB->delete(Tables::ITEMS, ['id' => $entry['line']]);
            } else {
                $DB->update(Tables::ITEMS, ['old_values' => ImportChanges::encode($left)], ['id' => $entry['line']]);
                $kept[$entry['type'] . ':' . $entry['id']] = true;
            }
            $done['restored'] += count($left) < count($entry['all']) ? 1 : 0;
        }
        if (array_sum($done) > 0) {
            $this->update([
                'id'             => (int) $this->getID(),
                'deleted_count'  => (int) $this->fields['deleted_count'] + $done['deleted'],
                'restored_count' => (int) $this->fields['restored_count'] + $done['restored'],
                'date_undo'      => Session::getCurrentTime() ?? date('Y-m-d H:i:s'),
            ]);
        }

        return $done + ['kept' => count($kept) + $review['hidden']];
    }

    // ------------------------------------------------------------------ Empreintes.

    /**
     * Empreintes de chaque élément présent : son contenu, et ce qui le cite (citations(), ImportedType::extraLinks()).
     *
     * @param list<int> $ids
     * @return array<int, array{item: string, links: string}>
     */
    private static function signatures(string $key, array $ids): array
    {
        $type = ImportedType::get($key);
        $rows = $type?->rows($ids) ?? [];
        if ($type === null || $rows === []) {
            return [];
        }
        $links = self::citations($key, array_keys($rows));
        $extra = $type->extraLinks(array_keys($rows));
        $signatures = [];
        foreach ($rows as $id => $row) {
            $signatures[$id] = [
                'item'  => self::hash([array_diff_key($row, ImportedType::IGNORED_FIELDS)]),
                'links' => self::hash(array_merge($links[$id] ?? [], $extra[$id] ?? [])),
            ];
        }

        return $signatures;
    }

    /**
     * Lignes des autres tables qui citent un élément, par sa clé étrangère ou par « itemtype » et « items_id » (tables
     * de GLPI et des plugins).
     *
     * @param list<int> $ids
     * @return array<int, list<array{0: string, 1: string, 2: array<string, mixed>}>>
     */
    public static function citations(string $key, array $ids): array
    {
        global $DB;

        $type = ImportedType::get($key);
        $links = [];
        if ($type === null || $ids === []) {
            return $links;
        }
        foreach (self::citingColumns($key, (string) getForeignKeyFieldForTable($type->table())) as $citing) {
            [$table, $column, $where] = $citing;
            foreach (
                $DB->request(['FROM' => $table, 'WHERE' => $where + [$column => $ids], 'ORDER' => ['id']]) as $row
            ) {
                $links[(int) $row[$column]][] = [
                    $table, $column, array_diff_key($row, ImportedType::IGNORED_FIELDS),
                ];
            }
        }

        return $links;
    }

    /** @param array<mixed> $rows */
    private static function hash(array $rows): string
    {
        return hash('sha256', (string) json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * Colonnes des autres tables qui peuvent citer un élément de ce type.
     *
     * @return list<array{0: string, 1: string, 2: array<string, string>}> table, colonne, filtre
     */
    private static function citingColumns(string $itemtype, string $foreignKey): array
    {
        global $DB;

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
     * Données de la page d'annulation (templates/import_undo.html.twig).
     *
     * @return array<string, mixed>
     */
    public function undoData(): array
    {
        $review = $this->review();
        $labels = static fn (ImportedType $type, array $fields): array => array_values(array_filter(array_map(
            [$type, 'fieldLabel'],
            $fields
        )));
        $restorable = [];
        foreach ($review['restorable'] as $entry) {
            $type = ImportedType::get($entry['type']);
            $fields = [];
            foreach ($type !== null ? $entry['changes'] : [] as $field => $change) {
                if ($type->fieldLabel($field) !== '') {
                    $fields[] = [
                        'label' => $type->fieldLabel($field),
                        'new'   => self::shorten($type->fieldValue($field, $change['new'])),
                        'old'   => self::shorten($type->fieldValue($field, $change['old'])),
                    ];
                }
            }
            $restorable[] = ['fields' => $fields] + $entry;
        }
        $kept = [];
        foreach ($review['kept'] as $entry) {
            $type = ImportedType::get($entry['type']);
            $kept[] = [
                'reason' => self::reasonLabel($entry['reason'], $type),
                'fields' => $type !== null ? implode(', ', $labels($type, $entry['fields'])) : '',
            ] + $entry;
        }

        return [
            'id'         => (int) $this->getID(),
            'file'       => (string) $this->fields['file_name'],
            'date'       => (string) Html::convDateTime((string) $this->fields['date_creation']),
            'note'       => (string) $this->type()?->noteLabel((string) $this->fields['note']),
            'warning'    => $review['removable'] !== [] || $restorable !== []
                ? (string) $this->type()?->undoWarning() : '',
            'removable'  => $review['removable'],
            'restorable' => $restorable,
            'kept'       => $kept,
            'hidden'     => $review['hidden'],
            'action'     => self::getFormURL(),
            'back'       => $this->pageUrl(),
        ];
    }

    private static function shorten(string $text): string
    {
        $text = trim(\Glpi\RichText\RichText::getTextFromHtml($text, false));

        return mb_strlen($text) > 80 ? mb_substr($text, 0, 77) . '...' : $text;
    }

    /** Page de l'import, où mène le retour. */
    public function pageUrl(): string
    {
        return (string) $this->type()?->pageUrl($this->owner());
    }

    /** Page du menu qui reste active pendant l'annulation : celle de l'import. */
    public function menuPage(): string
    {
        return (string) $this->type()?->menuPage();
    }
}
