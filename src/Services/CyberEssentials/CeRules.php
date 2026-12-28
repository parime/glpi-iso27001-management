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

namespace GlpiPlugin\Grcmanager\Services\CyberEssentials;

use GlpiPlugin\Grcmanager\Services\Acn\NationalRegisterRules;
use GlpiPlugin\Grcmanager\Services\CyberEssentials\CeCatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Recyf\RecyfRules;

/**
 * Issue #1884 : règles du registre Cyber Essentials, sans dépendance à GLPI. La « catégorie » de
 * NationalRegisterRules est ici le périmètre évalué (CeCatalogDefaults::SCOPES) : les exigences sont les
 * mêmes dans les deux cas. Applicabilité, état et taux : même calcul que les autres registres.
 */
final class CeRules implements NationalRegisterRules
{
    /** Cadre du réglage dans l'onglet Référentiels de la configuration. */
    public const CONFIG_ANCHOR = 'grcmanager-ce';

    public static function normalizeCategory(mixed $value): string
    {
        return is_string($value) && in_array($value, Catalog::SCOPES, true) ? $value : '';
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array{total: int, applicable: int, not_applicable: int, by_status: array<string, int>,
     *     rate: float|null, done: int, overdue: int, unassigned: int}
     */
    public static function summary(array $rows, string $today): array
    {
        return RecyfRules::summary($rows, $today);
    }

    /**
     * Fiches du catalogue, dans son ordre ; aucune sans périmètre réglé.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function inCatalog(array $rows, string $category): array
    {
        if (self::normalizeCategory($category) === '') {
            return [];
        }
        $order = array_flip(Catalog::codes());
        $known = array_filter($rows, static fn (array $row): bool => isset($order[(string) $row['code']]));
        usort($known, static fn (array $a, array $b): int
            => $order[(string) $a['code']] <=> $order[(string) $b['code']]);

        return $known;
    }

    /**
     * @param list<string> $existing codes déjà enregistrés
     * @return list<string>
     */
    public static function missingCodes(array $existing): array
    {
        return array_values(array_diff(Catalog::codes(), $existing));
    }

    /**
     * @param list<int> $chain entité puis ses parents jusqu'à la racine
     * @param array<int, string> $categories entité => périmètre réglé
     */
    public static function registerEntity(array $chain, array $categories): ?int
    {
        $followed = array_filter(
            $chain,
            static fn (int $entityId): bool => self::normalizeCategory($categories[$entityId] ?? '') !== ''
        );

        return $followed === [] ? null : reset($followed);
    }
}
