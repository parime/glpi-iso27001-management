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

namespace GlpiPlugin\Grcmanager\Services\C5;

use GlpiPlugin\Grcmanager\Services\Acn\NationalRegisterRules;
use GlpiPlugin\Grcmanager\Services\C5\C5CatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Recyf\RecyfRules;

/**
 * Issue #1872 : règles du registre BSI C5, sans dépendance à GLPI. La « catégorie » de
 * NationalRegisterRules est ici le rôle de l'entité (C5CatalogDefaults::ROLES). Applicabilité, état et
 * taux : mêmes valeurs et même calcul que les autres registres (AcnRules, RecyfRules::summary()).
 */
final class C5Rules implements NationalRegisterRules
{
    /** Cadre du réglage dans l'onglet Référentiels de la configuration. */
    public const CONFIG_ANCHOR = 'grcmanager-c5';

    public static function normalizeCategory(mixed $value): string
    {
        return is_string($value) && in_array($value, Catalog::ROLES, true) ? $value : '';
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
     * Fiches suivies par le rôle, dans l'ordre du catalogue.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function inCatalog(array $rows, string $category): array
    {
        $byCode = array_column($rows, null, 'code');
        $kept = [];
        foreach (Catalog::codesFor($category) as $code) {
            if (isset($byCode[$code])) {
                $kept[] = $byCode[$code];
            }
        }

        return $kept;
    }

    /**
     * Fiches à créer pour qu'une entité ait tout le catalogue (changer de rôle ne perd ni ne recrée
     * rien).
     *
     * @param list<string> $existing codes déjà enregistrés
     * @return list<string>
     */
    public static function missingCodes(array $existing): array
    {
        return array_values(array_diff(Catalog::codes(), $existing));
    }

    /**
     * @param list<int> $chain entité puis ses parents jusqu'à la racine
     * @param array<int, string> $categories entité => rôle réglé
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
