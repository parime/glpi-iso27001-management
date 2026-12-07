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

namespace GlpiPlugin\Grcmanager\Services\Cartography\Source;

use GlpiPlugin\Grcmanager\Install\BusinessDataTables;
use GlpiPlugin\Grcmanager\Services\Cartography\EdgeSource;
use GlpiPlugin\Grcmanager\Services\Cartography\Layers;
use GlpiPlugin\Grcmanager\Services\Impact\ImpactGraph;

/**
 * Issue #1329 : couche des données métier, déclarée par les personnes dans GRC.
 *
 * - une donnée porte les processus métier qui l'utilisent (création, modification, lecture) ;
 * - un élément GLPI (application, base, serveur, fournisseur) porte les données qu'il stocke ou
 *   traite.
 *
 * Ainsi, la panne d'un serveur remonte aux données qu'il stocke, puis aux processus qui en ont
 * besoin ; et un processus descend vers ses données, puis vers ce qui les héberge.
 */
final class BusinessDataSource implements EdgeSource
{
    private const DATA_FIELD = 'plugin_grcmanager_businessdatas_id';
    private const PROCESS_FIELD = 'plugin_grcmanager_businessprocesses_id';

    public static function supporters(string $itemtype, int $itemsId): array
    {
        if ($itemtype === Layers::BUSINESS_PROCESS) {
            return self::keys(BusinessDataTables::PROCESSES, [self::PROCESS_FIELD => $itemsId], self::DATA_FIELD);
        }
        if ($itemtype === Layers::BUSINESS_DATA) {
            $keys = [];
            foreach (self::request(BusinessDataTables::ITEMS, [self::DATA_FIELD => $itemsId]) as $row) {
                $keys[] = ImpactGraph::key((string) $row['itemtype'], (int) $row['items_id']);
            }

            return $keys;
        }

        return [];
    }

    public static function dependents(string $itemtype, int $itemsId): array
    {
        if ($itemtype === Layers::BUSINESS_DATA) {
            return self::keys(BusinessDataTables::PROCESSES, [self::DATA_FIELD => $itemsId], self::PROCESS_FIELD);
        }
        if ($itemtype === Layers::BUSINESS_PROCESS) {
            return [];
        }

        $where = ['itemtype' => $itemtype, 'items_id' => $itemsId];

        return self::keys(BusinessDataTables::ITEMS, $where, self::DATA_FIELD);
    }

    /**
     * @param array<string, mixed> $where
     * @return list<string>
     */
    private static function keys(string $table, array $where, string $field): array
    {
        $itemtype = $field === self::DATA_FIELD ? Layers::BUSINESS_DATA : Layers::BUSINESS_PROCESS;
        $keys = [];
        foreach (self::request($table, $where) as $row) {
            $keys[] = ImpactGraph::key($itemtype, (int) $row[$field]);
        }

        return $keys;
    }

    /**
     * @param array<string, mixed> $where
     * @return iterable<array<string, mixed>>
     */
    private static function request(string $table, array $where): iterable
    {
        global $DB;

        if (!$DB->tableExists($table)) {
            return [];
        }

        return $DB->request(['FROM' => $table, 'WHERE' => $where]);
    }
}
