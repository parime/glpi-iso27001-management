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

namespace GlpiPlugin\Grcmanager\Services\Fleet;

/**
 * Issue #1818 : règles pures du « parc actif » (statuts GLPI du matériel en service).
 *
 * - Aucun statut réglé : tout le parc compte, comme avant (aucun filtre).
 * - Un statut parent englobe tous ses sous-statuts (enfants, petits-enfants...), comme la recherche
 *   de GLPI avec l'opérateur « sous » et comme AssetSign (#504) : un sous-statut créé plus tard sous
 *   « En service » compte sans revenir dans la configuration.
 * - Le matériel sans statut (states_id = 0) compte par défaut, même quand des statuts sont réglés :
 *   une machine tout juste inventoriée n'a souvent pas encore de statut et ne doit pas disparaître
 *   des vues de sécurité. Une case du réglage permet de l'écarter.
 */
final class ActiveFleetRules
{
    /** Valeur de states_id d'un matériel sans statut. */
    public const NO_STATE = 0;

    /**
     * Identifiants positifs, sans doublon, triés.
     *
     * @param array<mixed> $raw
     * @return list<int>
     */
    public static function normalizeIds(array $raw): array
    {
        $ids = [];
        foreach ($raw as $value) {
            if (is_int($value) || (is_string($value) && ctype_digit(trim($value)))) {
                $id = (int) $value;
                if ($id > 0) {
                    $ids[$id] = $id;
                }
            }
        }
        $ids = array_values($ids);
        sort($ids);

        return $ids;
    }

    /**
     * Statuts choisis augmentés de tous leurs descendants. Résiste à une hiérarchie incohérente en
     * base (boucle, parent inconnu).
     *
     * @param list<int> $selected
     * @param array<int, int> $parentOf statut => statut parent (0 : racine)
     * @return list<int>
     */
    public static function withDescendants(array $selected, array $parentOf): array
    {
        $children = [];
        foreach ($parentOf as $id => $parent) {
            if ((int) $parent > 0 && (int) $parent !== (int) $id) {
                $children[(int) $parent][] = (int) $id;
            }
        }
        $result = [];
        $queue = $selected;
        while ($queue !== []) {
            $id = (int) array_shift($queue);
            if ($id <= 0 || isset($result[$id])) {
                continue;
            }
            $result[$id] = $id;
            foreach ($children[$id] ?? [] as $child) {
                $queue[] = $child;
            }
        }
        $result = array_values($result);
        sort($result);

        return $result;
    }

    /**
     * Valeurs de states_id retenues, ou null quand aucun filtre ne s'applique.
     *
     * @param list<int> $expanded statuts réglés avec leurs descendants
     * @return list<int>|null
     */
    public static function allowedStates(array $expanded, bool $includeUnset): ?array
    {
        if ($expanded === []) {
            return null;
        }

        return $includeUnset ? [self::NO_STATE, ...$expanded] : $expanded;
    }

    /**
     * Le matériel de ce statut fait-il partie du parc actif ?
     *
     * @param list<int>|null $allowed résultat de allowedStates()
     */
    public static function isActive(int $stateId, ?array $allowed): bool
    {
        return $allowed === null || in_array(max(0, $stateId), $allowed, true);
    }
}
