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

namespace GlpiPlugin\Grcmanager\Services\Acn;

use GlpiPlugin\Grcmanager\Services\Recyf\RecyfRules;

/**
 * Règles d'un registre dont toutes les exigences sont suivies quelle que soit la catégorie de l'entité
 * (périmètre pour Cyber Essentials #1884, type d'architecture pour Swift #1886) : la classe donne son
 * catalogue et ses catégories. Sans dépendance à GLPI.
 */
abstract class ThemedRegisterRules implements NationalRegisterRules
{
    /** @return class-string<ThemedCatalog> */
    abstract protected static function catalog(): string;

    /** @return list<string> catégories qu'une entité peut avoir */
    abstract protected static function categories(): array;

    public static function normalizeCategory(mixed $value): string
    {
        return is_string($value) && in_array($value, static::categories(), true) ? $value : '';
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
     * Fiches du catalogue, dans son ordre ; aucune sans catégorie réglée.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function inCatalog(array $rows, string $category): array
    {
        if (static::normalizeCategory($category) === '') {
            return [];
        }
        $order = array_flip(static::catalog()::codes());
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
        return array_values(array_diff(static::catalog()::codes(), $existing));
    }

    /**
     * @param list<int> $chain entité puis ses parents jusqu'à la racine
     * @param array<int, string> $categories entité => catégorie réglée
     */
    public static function registerEntity(array $chain, array $categories): ?int
    {
        $followed = array_filter(
            $chain,
            static fn (int $entityId): bool => static::normalizeCategory($categories[$entityId] ?? '') !== ''
        );

        return $followed === [] ? null : reset($followed);
    }
}
