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

use Change;
use CommonDBTM;
use GlpiPlugin\Grcmanager\Services\Privacy\CitationScan;
use Plugin;
use Problem;
use RuntimeException;
use Ticket;

/**
 * Issue #1907, lot 2 : lecture dans GLPI de ce qui cite un élément, pour CitationScan. Toute lecture en échec
 * lève une exception : dans le doute, rien n'est effacé.
 */
final class RetentionCitations
{
    public static function scan(): CitationScan
    {
        return new CitationScan(
            self::tables(...),
            self::columns(...),
            self::select(...),
            [
                'Ticket'  => array_values(array_map('intval', Ticket::getClosedStatusArray())),
                'Problem' => array_values(array_map('intval', Problem::getClosedStatusArray())),
                'Change'  => array_values(array_map('intval', Change::getClosedStatusArray())),
            ]
        );
    }

    /**
     * Phrase courte de l'aperçu : « Contrat (2), Ordinateur (1) » pour un document, noms des plugins pour un
     * compte. Aucun objet n'est nommé : la personne n'a peut-être pas le droit de le lire.
     *
     * @param array<string, int> $counts CitationScan::context() d'un élément
     */
    public static function label(string $itemtype, array $counts): string
    {
        $labels = [];
        unset($counts[CitationScan::OWN_PLUGIN]);
        foreach ($counts as $key => $count) {
            $labels[] = $itemtype === 'Document'
                ? sprintf('%s (%d)', self::typeName($key, $count), $count) : self::pluginName($key);
        }

        return implode(', ', $labels);
    }

    /** @return list<string> */
    private static function tables(): array
    {
        global $DB;

        $rows = $DB->listTables('glpi\_plugin\_%');
        if ($rows->isFailed()) {
            throw new RuntimeException('tables');
        }
        $tables = [];
        foreach ($rows as $row) {
            $tables[] = (string) ($row['TABLE_NAME'] ?? reset($row));
        }

        return $tables;
    }

    /** @return list<string> */
    private static function columns(string $table): array
    {
        global $DB;

        return array_map('strval', array_keys($DB->listFields($table) ?: []));
    }

    /**
     * @param list<string> $columns
     * @param array<string, mixed> $where
     * @return list<array<string, mixed>>
     */
    private static function select(string $table, array $columns, array $where): array
    {
        global $DB;

        $rows = $DB->request(['SELECT' => $columns, 'DISTINCT' => true, 'FROM' => $table, 'WHERE' => $where]);
        if ($rows->isFailed()) {
            throw new RuntimeException($table);
        }

        return array_values(iterator_to_array($rows, false));
    }

    /** Type d'objet lisible ; son nom technique si son plugin n'est pas chargé. */
    private static function typeName(string $itemtype, int $count): string
    {
        return is_subclass_of($itemtype, CommonDBTM::class) ? (string) $itemtype::getTypeName($count) : $itemtype;
    }

    private static function pluginName(string $directory): string
    {
        $plugin = new Plugin();

        return $plugin->getFromDBByCrit(['directory' => $directory]) ? (string) $plugin->fields['name'] : $directory;
    }
}
