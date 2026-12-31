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

namespace GlpiPlugin\Grcmanager\Tests\Security\Volume;

use Config;

/**
 * Lignes insérées par lots ; les plages d'identifiants créées sont gardées dans la configuration, pour
 * que la purge ne retire que ce que le script a créé, même après un arrêt brutal.
 */
final class VolumeSeed
{
    private const CONTEXT = 'grcmanager_volume_seed';
    private const BATCH = 500;

    /** @var list<array{string, int, int}> */
    private array $ranges = [];

    public function __construct(public readonly string $now)
    {
        $saved = Config::getConfigurationValues(self::CONTEXT)['ranges'] ?? '[]';
        $this->ranges = json_decode((string) $saved, true) ?: [];
    }

    public static function own(string $table): string
    {
        return str_starts_with($table, 'glpi_') ? $table : 'glpi_plugin_grcmanager_' . $table;
    }

    /**
     * @param list<array<string, mixed>> $rows toutes avec les mêmes colonnes
     * @return list<int> identifiants, dans l'ordre
     */
    public function insert(string $table, array $rows): array
    {
        global $DB;

        $table = self::own($table);
        if ($rows === []) {
            return [];
        }
        $dates = array_filter(
            ['date_creation' => $this->now, 'date_mod' => $this->now],
            static fn (string $field): bool => $DB->fieldExists($table, $field),
            ARRAY_FILTER_USE_KEY
        );
        $first = 1 + (int) (
            $DB->request(['SELECT' => ['MAX' => 'id AS last'], 'FROM' => $table])->current()['last'] ?? 0
        );
        $this->remember($table, $first, $first + count($rows) - 1);
        $ids = [];
        foreach (array_chunk($rows, self::BATCH) as $batch) {
            $values = [];
            foreach ($batch as $row) {
                $id = $first + count($ids);
                $ids[] = $id;
                $row = ['id' => $id] + $row + $dates;
                $values[] = '(' . implode(',', array_map(
                    static fn ($value): string => $value === null ? 'NULL' : (string) $DB->quoteValue($value),
                    $row
                )) . ')';
            }
            $columns = implode(',', array_map($DB->quoteName(...), array_keys($row)));
            $DB->doQuery('INSERT INTO ' . $DB->quoteName($table) . " ($columns) VALUES " . implode(',', $values));
        }
        printf("%-60s %7d\n", $table, count($rows));

        return $ids;
    }

    private function remember(string $table, int $from, int $to): void
    {
        $this->ranges[] = [$table, $from, $to];
        Config::setConfigurationValues(self::CONTEXT, ['ranges' => json_encode($this->ranges)]);
    }

    public function purge(): void
    {
        global $DB;

        foreach (array_reverse($this->ranges) as [$table, $from, $to]) {
            if ($DB->tableExists($table)) {
                $DB->delete($table, [['id' => ['>=', $from]], ['id' => ['<=', $to]]]);
            }
        }
        $this->ranges = [];
        Config::deleteConfigurationValues(self::CONTEXT, ['ranges']);
    }
}
