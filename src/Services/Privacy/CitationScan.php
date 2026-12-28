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

namespace GlpiPlugin\Grcmanager\Services\Privacy;

use Closure;
use Throwable;

/**
 * Issue #1907, lot 2 : recherche de ce qui cite un document ou un compte, sans dépendre de GLPI.
 *
 * Toutes les tables des plugins sont lues, y compris celles des autres plugins et des plugins désactivés : un
 * nouveau registre est pris en compte sans rien changer ici. Échec sûr : une liste de tables vide, des colonnes
 * illisibles ou une requête en échec lèvent CitationsUnavailableException, jamais une réponse « non cité ».
 */
final class CitationScan
{
    /** Cité par un registre, une approbation, un incident ou une violation de GRC. */
    public const EVIDENCE = 'evidence';

    /** Joint à un objet d'un autre plugin, ou cité par une de ses tables. */
    public const OTHER_PLUGIN = 'other_plugin';

    /** Joint à un ticket, un problème ou un changement qui n'est pas clos. */
    public const OPEN_ITIL = 'open_itil';

    /** Clé de context() pour les prises de connaissance et formations d'un compte, tenues par GRC. */
    public const OWN_PLUGIN = 'grcmanager';

    private const PREFIX = 'glpi_plugin_';

    private const OWN_PREFIX = 'glpi_plugin_grcmanager_';

    /** Table qui existe dès que cet écran existe : si elle manque, la liste des tables est incomplète. */
    private const WITNESS_TABLE = 'glpi_plugin_grcmanager_retentiondisposals';

    private const LINKS = 'glpi_documents_items';

    private const ITIL_TABLES = [
        'Ticket' => 'glpi_tickets', 'Problem' => 'glpi_problems', 'Change' => 'glpi_changes',
    ];

    /** Suivis, tâches, solutions et validations : table, colonne de l'objet, et son type (vide : itemtype). */
    private const ITIL_CHILDREN = [
        'ITILFollowup'     => ['glpi_itilfollowups', 'items_id', ''],
        'ITILSolution'     => ['glpi_itilsolutions', 'items_id', ''],
        'TicketTask'       => ['glpi_tickettasks', 'tickets_id', 'Ticket'],
        'ProblemTask'      => ['glpi_problemtasks', 'problems_id', 'Problem'],
        'ChangeTask'       => ['glpi_changetasks', 'changes_id', 'Change'],
        'TicketValidation' => ['glpi_ticketvalidations', 'tickets_id', 'Ticket'],
        'ChangeValidation' => ['glpi_changevalidations', 'changes_id', 'Change'],
    ];

    /**
     * @param Closure(): iterable<string> $listTables tables des plugins
     * @param Closure(string): list<string> $listColumns colonnes d'une table
     * @param Closure(string, list<string>, array<string, mixed>): iterable<array<string, mixed>> $select
     *        lignes distinctes : table, colonnes, critères
     * @param array<string, list<int>> $closed statuts clos de Ticket, Problem et Change
     */
    public function __construct(
        private readonly Closure $listTables,
        private readonly Closure $listColumns,
        private readonly Closure $select,
        private readonly array $closed
    ) {
    }

    /**
     * Éléments à garder, avec la raison (constantes ci-dessus).
     *
     * @param list<int> $ids
     * @return array<int, string>
     * @throws CitationsUnavailableException
     */
    public function reasons(string $itemtype, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $tables = $this->tables();
        $evidence = array_fill_keys($this->citedByGrc($tables, $itemtype, $ids), self::EVIDENCE);
        if ($itemtype !== 'Document') {
            // Un autre plugin qui cite un compte est signalé par context(), sans deviner s'il en fait une preuve.
            return $evidence;
        }
        $others = $this->others($tables, $itemtype, $ids);
        $others = array_fill_keys(array_merge(...array_values($others)), self::OTHER_PLUGIN);
        $open = [];
        $itil = [];
        foreach ($this->links($ids) as $type => $documents) {
            if (preg_match('/^(GlpiPlugin\\\\|Plugin[A-Z])/', $type) === 1) {
                $found = array_merge(...array_values($documents));
                if (stripos($type, 'grcmanager') !== false) {
                    $evidence += array_fill_keys($found, self::EVIDENCE);
                } else {
                    $others += array_fill_keys($found, self::OTHER_PLUGIN);
                }
            }
            $this->addParents($itil, $type, $documents);
        }
        foreach ($itil as $type => $documents) {
            $objects = array_keys($documents);
            foreach ($this->citedByGrc($tables, $type, $objects) as $object) {
                $evidence += array_fill_keys($documents[$object] ?? [], self::EVIDENCE);
            }
            foreach ($this->rows(self::ITIL_TABLES[$type], ['id', 'status'], ['id' => $objects]) as $row) {
                if (!in_array(self::int($row, 'status'), $this->closed[$type] ?? [], true)) {
                    $open += array_fill_keys($documents[self::int($row, 'id')] ?? [], self::OPEN_ITIL);
                }
            }
        }

        return $evidence + $others + $open;
    }

    /**
     * Ce qui mentionne encore chaque élément, à montrer dans l'aperçu : type d'objet et nombre pour un
     * document ; pour un compte, plugin et nombre de tables, et OWN_PLUGIN et nombre de prises de connaissance
     * ou de formations. Aucun objet n'est nommé.
     *
     * @param list<int> $ids
     * @return array<int, array<string, int>>
     * @throws CitationsUnavailableException
     */
    public function context(string $itemtype, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $context = [];
        if ($itemtype === 'Document') {
            foreach ($this->links($ids) as $type => $objects) {
                foreach ($objects as $documents) {
                    foreach (array_unique($documents) as $document) {
                        $context[$document][$type] = ($context[$document][$type] ?? 0) + 1;
                    }
                }
            }
        } else {
            $tables = $this->tables();
            foreach ($this->acknowledgements($tables, $ids) as $id => $count) {
                $context[$id][self::OWN_PLUGIN] = $count;
            }
            foreach ($this->others($tables, $itemtype, $ids) as $table => $found) {
                $plugin = explode('_', substr($table, strlen(self::PREFIX)))[0];
                foreach ($found as $id) {
                    $context[$id][$plugin] = ($context[$id][$plugin] ?? 0) + 1;
                }
            }
        }
        foreach ($context as &$counts) {
            ksort($counts);
        }
        unset($counts);

        return $context;
    }

    /**
     * @param list<string> $tables
     * @param list<int> $ids
     * @return list<int>
     */
    private function citedByGrc(array $tables, string $itemtype, array $ids): array
    {
        $cited = [];
        foreach ($tables as $table) {
            if (str_starts_with($table, self::OWN_PREFIX)) {
                $name = substr($table, strlen(self::OWN_PREFIX));
                $columns = RetentionDisposalRules::citationColumns($itemtype, $name, $this->columns($table));
                $cited += array_fill_keys($this->hits($table, $columns, $itemtype, $ids), true);
            }
        }

        return array_keys($cited);
    }

    /**
     * @param list<string> $tables
     * @param list<int> $ids
     * @return array<string, list<int>> table d'un autre plugin => éléments qu'elle cite
     */
    private function others(array $tables, string $itemtype, array $ids): array
    {
        $found = [];
        foreach ($tables as $table) {
            if (!str_starts_with($table, self::OWN_PREFIX)) {
                $columns = RetentionDisposalRules::referenceColumns($itemtype, $this->columns($table));
                $hits = $this->hits($table, $columns, $itemtype, $ids);
                if ($hits !== []) {
                    $found[$table] = $hits;
                }
            }
        }

        return $found;
    }

    /**
     * @param list<string> $tables
     * @param list<int> $ids
     * @return array<int, int> compte => nombre de prises de connaissance, formations et présences
     */
    private function acknowledgements(array $tables, array $ids): array
    {
        $counts = [];
        foreach (RetentionDisposalRules::ACKNOWLEDGEMENT_TABLES as $name) {
            $table = self::OWN_PREFIX . $name;
            if (in_array($table, $tables, true)) {
                foreach ($this->rows($table, ['id', 'users_id'], ['users_id' => $ids]) as $row) {
                    $id = self::int($row, 'users_id');
                    $counts[$id] = ($counts[$id] ?? 0) + 1;
                }
            }
        }

        return $counts;
    }

    /**
     * @param list<string> $columns
     * @param list<int> $ids
     * @return list<int>
     */
    private function hits(string $table, array $columns, string $itemtype, array $ids): array
    {
        $hits = [];
        foreach ($columns as $column) {
            $where = [$column => $ids];
            if (str_contains($column, 'items_id')) {
                $where[str_replace('items_id', 'itemtype', $column)] = $itemtype;
            }
            foreach ($this->rows($table, [$column], $where) as $row) {
                $hits[self::int($row, $column)] = true;
            }
        }

        return array_keys($hits);
    }

    /**
     * @param list<int> $ids
     * @return array<string, array<int, list<int>>> type d'objet => objet => documents joints
     */
    private function links(array $ids): array
    {
        $links = [];
        $rows = $this->rows(self::LINKS, ['documents_id', 'itemtype', 'items_id'], ['documents_id' => $ids]);
        foreach ($rows as $row) {
            $type = $row['itemtype'] ?? '';
            $links[is_string($type) ? $type : ''][self::int($row, 'items_id')][] = self::int($row, 'documents_id');
        }

        return $links;
    }

    /**
     * Ajoute à $itil les tickets, problèmes et changements que désigne un type de lien, directement ou par un
     * suivi, une tâche, une solution ou une validation.
     *
     * @param array<string, array<int, list<int>>> $itil type => objet => documents
     * @param array<int, list<int>> $documents objet lié => documents
     */
    private function addParents(array &$itil, string $type, array $documents): void
    {
        if (isset(self::ITIL_TABLES[$type])) {
            foreach ($documents as $object => $list) {
                $itil[$type][$object] = array_merge($itil[$type][$object] ?? [], $list);
            }
        }
        if (!isset(self::ITIL_CHILDREN[$type])) {
            return;
        }
        [$table, $column, $parentType] = self::ITIL_CHILDREN[$type];
        $columns = $parentType === '' ? ['id', $column, 'itemtype'] : ['id', $column];
        foreach ($this->rows($table, $columns, ['id' => array_keys($documents)]) as $row) {
            $parent = $parentType === '' ? ($row['itemtype'] ?? '') : $parentType;
            if (is_string($parent) && isset(self::ITIL_TABLES[$parent])) {
                $object = self::int($row, $column);
                $itil[$parent][$object] = array_merge(
                    $itil[$parent][$object] ?? [],
                    $documents[self::int($row, 'id')] ?? []
                );
            }
        }
    }

    /** @return list<string> */
    private function tables(): array
    {
        $tables = [];
        try {
            foreach (($this->listTables)() as $table) {
                $tables[] = $table;
            }
        } catch (Throwable $e) {
            throw new CitationsUnavailableException('tables', 0, $e);
        }
        if (!in_array(self::WITNESS_TABLE, $tables, true)) {
            throw new CitationsUnavailableException('tables');
        }

        return $tables;
    }

    /** @return non-empty-list<string> */
    private function columns(string $table): array
    {
        try {
            $columns = ($this->listColumns)($table);
        } catch (Throwable $e) {
            throw new CitationsUnavailableException($table, 0, $e);
        }
        if ($columns === []) {
            throw new CitationsUnavailableException($table);
        }

        return $columns;
    }

    /**
     * @param list<string> $columns
     * @param array<string, mixed> $where
     * @return list<array<string, mixed>>
     */
    private function rows(string $table, array $columns, array $where): array
    {
        $rows = [];
        try {
            foreach (($this->select)($table, $columns, $where) as $row) {
                $rows[] = $row;
            }
        } catch (Throwable $e) {
            throw new CitationsUnavailableException($table, 0, $e);
        }

        return $rows;
    }

    /** @param array<string, mixed> $row */
    private static function int(array $row, string $column): int
    {
        $value = $row[$column] ?? null;

        return is_numeric($value) ? (int) $value : 0;
    }
}
