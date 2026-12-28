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

namespace GlpiPlugin\Grcmanager\Services\Retention;

use GlpiPlugin\Grcmanager\Services\Privacy\RetentionDisposalRules as Rules;

/**
 * Issue #1907, lot 2 : éléments GLPI cités par les registres du plugin (preuve, approbation figée, incident,
 * violation), à ne jamais effacer. Toutes les tables du plugin sont lues : un futur registre est pris en
 * compte sans rien changer ici. En cas de doute, l'élément est gardé.
 */
final class RetentionCitations
{
    private const PREFIX = 'glpi_plugin_grcmanager_';

    /** Objets d'assistance dont la citation protège aussi les documents joints. */
    private const ITIL_TYPES = ['Ticket', 'Problem', 'Change'];

    /**
     * @param list<int> $ids
     * @return array<int, true> éléments cités
     */
    public static function of(string $itemtype, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return self::citedByPlugin($itemtype, $ids)
            + ($itemtype === 'Document' ? self::citedThroughLinks($ids) : []);
    }

    /**
     * @param list<int> $ids
     * @return array<int, true>
     */
    private static function citedByPlugin(string $itemtype, array $ids): array
    {
        global $DB;

        $cited = [];
        foreach ($DB->listTables('glpi\_plugin\_grcmanager\_%') as $row) {
            $table = (string) ($row['TABLE_NAME'] ?? reset($row));
            $columns = array_map('strval', array_keys($DB->listFields($table) ?: []));
            foreach (Rules::citationColumns($itemtype, substr($table, strlen(self::PREFIX)), $columns) as $column) {
                $where = [$column => $ids] + ($column === 'items_id' ? ['itemtype' => $itemtype] : []);
                foreach (
                    $DB->request([
                        'SELECT' => [$column], 'DISTINCT' => true, 'FROM' => $table, 'WHERE' => $where,
                    ]) as $hit
                ) {
                    $cited[(int) $hit[$column]] = true;
                }
            }
        }

        return $cited;
    }

    /**
     * Documents joints à un objet du plugin, ou à un ticket, problème ou changement que le plugin cite.
     *
     * @param list<int> $ids
     * @return array<int, true>
     */
    private static function citedThroughLinks(array $ids): array
    {
        global $DB;

        $cited = [];
        $links = [];
        foreach (
            $DB->request([
                'SELECT' => ['documents_id', 'itemtype', 'items_id'],
                'FROM'   => 'glpi_documents_items',
                'WHERE'  => ['documents_id' => $ids],
            ]) as $row
        ) {
            $itemtype = (string) $row['itemtype'];
            if (stripos($itemtype, 'grcmanager') !== false) {
                $cited[(int) $row['documents_id']] = true;
            } elseif (in_array($itemtype, self::ITIL_TYPES, true)) {
                $links[$itemtype][(int) $row['items_id']][] = (int) $row['documents_id'];
            }
        }
        foreach ($links as $itemtype => $documents) {
            foreach (array_keys(self::citedByPlugin($itemtype, array_keys($documents))) as $itemsId) {
                $cited += array_fill_keys($documents[$itemsId] ?? [], true);
            }
        }

        return $cited;
    }
}
