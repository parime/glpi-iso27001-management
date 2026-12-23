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

namespace GlpiPlugin\Grcmanager\Services\Dl125;

use GlpiPlugin\Grcmanager\Services\Acn\NationalRegisterRules;
use GlpiPlugin\Grcmanager\Services\Recyf\RecyfRules;

/**
 * Issue #1255 : règles du registre NIS2 Portugal (DL n.º 125/2025), sans dépendance à GLPI.
 *
 * Mêmes valeurs que la SoA et que les registres ReCyF et NIS2 Italia pour l'applicabilité et l'état
 * de mise en œuvre (AcnRules) ; synthèse calculée comme celle du ReCyF (RecyfRules::summary()).
 */
final class Dl125Rules implements NationalRegisterRules
{
    public static function normalizeCategory(mixed $value): string
    {
        $value = is_scalar($value) ? (string) $value : '';

        return in_array($value, Dl125CatalogDefaults::CATEGORIES_ENTITY, true) ? $value : '';
    }

    /**
     * Synthèse d'un ensemble d'exigences : total, applicables, nombre par état, taux, échéances
     * dépassées, exigences sans responsable.
     *
     * @param list<array<string, mixed>> $rows
     * @return array{total: int, applicable: int, not_applicable: int, by_status: array<string, int>,
     *     rate: float|null, done: int, overdue: int, unassigned: int}
     */
    public static function summary(array $rows, string $today): array
    {
        return RecyfRules::summary($rows, $today);
    }

    /**
     * Exigences du catalogue de la catégorie seulement, triées dans l'ordre du catalogue.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function inCatalog(array $rows, string $category): array
    {
        $order = array_flip(Dl125CatalogDefaults::codes());
        $rows = array_values(array_filter(
            $rows,
            static fn (array $row): bool => Dl125CatalogDefaults::inScope((string) ($row['code'] ?? ''), $category)
        ));
        usort(
            $rows,
            static fn (array $a, array $b): int => ($order[(string) $a['code']] ?? 0)
                <=> ($order[(string) $b['code']] ?? 0)
        );

        return $rows;
    }

    /**
     * Exigences à créer pour qu'une entité ait tout le catalogue (changer de catégorie ne perd ni ne
     * recrée rien).
     *
     * @param list<string> $existing codes déjà enregistrés
     * @return list<string>
     */
    public static function missingCodes(array $existing): array
    {
        return array_values(array_diff(Dl125CatalogDefaults::codes(), $existing));
    }

    /**
     * Entité dont le registre s'applique : la plus proche de la chaîne (elle, puis ses parents) qui a
     * une catégorie.
     *
     * @param list<int> $chain entité puis ses parents jusqu'à la racine
     * @param array<int, string> $categories entité => catégorie réglée
     */
    public static function registerEntity(array $chain, array $categories): ?int
    {
        foreach ($chain as $entityId) {
            if (self::normalizeCategory($categories[$entityId] ?? '') !== '') {
                return $entityId;
            }
        }

        return null;
    }
}
