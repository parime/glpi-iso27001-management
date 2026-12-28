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

namespace GlpiPlugin\Grcmanager\Services\Iec62443;

use GlpiPlugin\Grcmanager\Services\Acn\AcnRules;
use GlpiPlugin\Grcmanager\Services\Acn\NationalRegisterRules;
use GlpiPlugin\Grcmanager\Services\Iec62443\Iec62443CatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Recyf\RecyfRules;

/**
 * Issue #1871 : règles du registre IEC 62443, sans dépendance à GLPI. La « catégorie » de
 * NationalRegisterRules est ici le périmètre de l'entité : « sp » (programme de l'exploitant, 2-1),
 * « sl1 » à « sl4 » (exigences système, 3-3, jusqu'au niveau visé), ou les deux (« sp+sl2 »).
 */
final class Iec62443Rules implements NationalRegisterRules
{
    /** Cadre du réglage dans l'onglet Référentiels de la configuration. */
    public const CONFIG_ANCHOR = 'grcmanager-iec62443';

    /** Périmètre à enregistrer ; '' quand aucun volet n'est suivi. */
    public static function scope(bool $program, int $target): string
    {
        $parts = $program ? ['sp'] : [];
        if ($target >= 1 && $target <= Catalog::MAX_LEVEL) {
            $parts[] = 'sl' . $target;
        }

        return implode('+', $parts);
    }

    public static function normalizeCategory(mixed $value): string
    {
        return is_string($value) && preg_match('/^(sp|(sp\+)?sl[1-4])$/D', $value) === 1 ? $value : '';
    }

    public static function hasProgram(string $scope): bool
    {
        return str_starts_with(self::normalizeCategory($scope), 'sp');
    }

    /** Niveau de sécurité visé (SL-T), 0 sans le volet 3-3. */
    public static function targetOf(string $scope): int
    {
        return (int) substr((string) strstr(self::normalizeCategory($scope), 'sl'), 2);
    }

    public static function inScope(string $code, string $scope): bool
    {
        return Catalog::partOf($code) === Catalog::PART_PROGRAM
            ? self::hasProgram($scope)
            : Catalog::levelOf($code) <= self::targetOf($scope);
    }

    public static function inCatalog(array $rows, string $category): array
    {
        $byCode = array_column($rows, null, 'code');
        $codes = array_filter(
            Catalog::codes(),
            static fn (string $code): bool => isset($byCode[$code]) && self::inScope($code, $category)
        );

        return array_values(array_map(static fn (string $code): array => $byCode[$code], $codes));
    }

    /**
     * Fiches à créer pour qu'une entité ait les deux volets : changer de périmètre ne perd rien.
     *
     * @param list<string> $existing codes déjà enregistrés
     * @return list<string>
     */
    public static function missingCodes(array $existing): array
    {
        return array_values(array_diff(Catalog::codes(), $existing));
    }

    public static function registerEntity(array $chain, array $categories): ?int
    {
        $followed = array_filter(
            $chain,
            static fn (int $entityId): bool => self::normalizeCategory($categories[$entityId] ?? '') !== ''
        );

        return $followed === [] ? null : (int) reset($followed);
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
     * Niveau atteint pour une exigence fondamentale : le plus haut niveau, jusqu'au niveau visé, dont
     * toutes les exigences applicables sont mises en œuvre. 0 si le niveau 1 n'est pas complet ; null
     * si aucune exigence n'est applicable. Les exigences exclues avec justification sont ignorées.
     *
     * @param list<array<string, mixed>> $rows fiches 3-3 de cette exigence fondamentale
     */
    public static function reachedLevel(array $rows, int $target): ?int
    {
        $applicable = array_filter($rows, [AcnRules::class, 'isApplicable']);
        if ($applicable === []) {
            return null;
        }
        $reached = $target;
        foreach ($applicable as $row) {
            if (!AcnRules::isDone($row)) {
                $reached = min($reached, Catalog::levelOf((string) $row['code']) - 1);
            }
        }

        return $reached;
    }
}
