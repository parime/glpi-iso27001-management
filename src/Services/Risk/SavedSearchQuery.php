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

namespace GlpiPlugin\Grcmanager\Services\Risk;

/**
 * Issue #1184 : lecture de la requête d'une recherche enregistrée de GLPI (champ `query`, chaîne
 * d'URL) pour un KRI alimenté par une recherche. PHP pur, sans GLPI.
 *
 * Seuls les critères et la corbeille sont repris : le reste de la requête enregistrée (classe de
 * moteur de recherche, type d'affichage, export, tri, pagination...) est ignoré, pour que la
 * recherche ne puisse pas changer de moteur ni de sortie. Les types d'objets cités par des
 * critères « méta » (critères sur un autre type d'objet) sont relevés : le KRI exige aussi le droit
 * de les lire.
 */
final class SavedSearchQuery
{
    /** Profondeur des groupes de critères au-delà de laquelle la requête est refusée. */
    public const MAX_DEPTH = 10;

    /**
     * Paramètres de recherche à passer au moteur de GLPI, null si la requête est illisible.
     *
     * @return array{criteria: array<int|string, mixed>, metacriteria: array<int|string, mixed>, is_deleted: int}|null
     */
    public static function params(string $query): ?array
    {
        $parsed = [];
        parse_str($query, $parsed);
        $criteria = $parsed['criteria'] ?? [];
        $meta = $parsed['metacriteria'] ?? [];
        if (!is_array($criteria) || !is_array($meta) || self::depth($criteria) > self::MAX_DEPTH) {
            return null;
        }

        return [
            'criteria'     => $criteria,
            'metacriteria' => $meta,
            'is_deleted'   => (string) ($parsed['is_deleted'] ?? '0') === '1' ? 1 : 0,
        ];
    }

    /**
     * Types d'objets cités par les critères « méta » (et l'ancien `metacriteria`), sans doublon.
     *
     * @param array<int|string, mixed> $params résultat de params()
     * @return list<string>
     */
    public static function metaItemtypes(array $params): array
    {
        $types = [];
        self::collectMeta((array) ($params['criteria'] ?? []), $types);
        self::collectMeta((array) ($params['metacriteria'] ?? []), $types);

        return array_values(array_unique($types));
    }

    /**
     * @param array<int|string, mixed> $criteria
     * @param list<string>             $types
     */
    private static function collectMeta(array $criteria, array &$types): void
    {
        foreach ($criteria as $criterion) {
            if (!is_array($criterion)) {
                continue;
            }
            if (isset($criterion['criteria']) && is_array($criterion['criteria'])) {
                self::collectMeta($criterion['criteria'], $types);
            }
            // Tout critère qui nomme un type d'objet compte, « méta » déclaré ou non (plus strict).
            // Un type illisible (tableau...) devient '' : refusé par le contrôle des types.
            if (isset($criterion['itemtype'])) {
                $types[] = is_string($criterion['itemtype']) ? $criterion['itemtype'] : '';
            }
        }
    }

    /**
     * @param array<int|string, mixed> $criteria
     */
    private static function depth(array $criteria, int $level = 1): int
    {
        $max = $level;
        foreach ($criteria as $criterion) {
            if (is_array($criterion) && isset($criterion['criteria']) && is_array($criterion['criteria'])) {
                $max = max($max, self::depth($criterion['criteria'], $level + 1));
                if ($max > self::MAX_DEPTH) {
                    return $max;
                }
            }
        }

        return $max;
    }
}
