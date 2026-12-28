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

namespace GlpiPlugin\Grcmanager\Services\Incident;

use GlpiPlugin\Grcmanager\Services\Acn\NationalRegisterRules;
use GlpiPlugin\Grcmanager\Services\Recyf\RecyfRules;

/**
 * Issue #1877 : règles du registre ISO/IEC 27035, tenu par entité comme les registres nationaux de
 * NIS2 (NationalRegisterTrait). Une entité est suivie ou non : pas d'autre catégorie. PHP pur.
 */
final class Iso27035Rules implements NationalRegisterRules
{
    public const FOLLOWED = 'followed';

    /** Cadre du réglage dans l'onglet Référentiels de la configuration. */
    public const CONFIG_ANCHOR = 'grcmanager-iso27035';

    public static function normalizeCategory(mixed $value): string
    {
        return $value === self::FOLLOWED ? self::FOLLOWED : '';
    }

    public static function inCatalog(array $rows, string $category): array
    {
        if (self::normalizeCategory($category) === '') {
            return [];
        }
        $byCode = array_column($rows, null, 'code');

        return array_values(array_intersect_key(
            array_replace(array_fill_keys(Iso27035Catalog::codes(), []), $byCode),
            $byCode,
            Iso27035Catalog::requirements()
        ));
    }

    /**
     * Fiches à créer pour qu'une entité ait tout le catalogue.
     *
     * @param list<string> $existing codes déjà enregistrés
     * @return list<string>
     */
    public static function missingCodes(array $existing): array
    {
        return array_values(array_diff(Iso27035Catalog::codes(), $existing));
    }

    public static function registerEntity(array $chain, array $categories): ?int
    {
        $followed = array_filter(
            $chain,
            static fn (int $id): bool => self::normalizeCategory($categories[$id] ?? '') !== ''
        );

        return $followed === [] ? null : (int) reset($followed);
    }

    /**
     * Synthèse, comme les autres registres : total, applicables, taux, retards, sans responsable.
     *
     * @param list<array<string, mixed>> $rows
     * @return array{total: int, applicable: int, not_applicable: int, by_status: array<string, int>,
     *     rate: float|null, done: int, overdue: int, unassigned: int}
     */
    public static function summary(array $rows, string $today): array
    {
        return RecyfRules::summary($rows, $today);
    }
}
