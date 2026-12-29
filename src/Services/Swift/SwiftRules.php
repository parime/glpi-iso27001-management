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

namespace GlpiPlugin\Grcmanager\Services\Swift;

use GlpiPlugin\Grcmanager\Services\Acn\ThemedRegisterRules;
use GlpiPlugin\Grcmanager\Services\Swift\SwiftCatalogDefaults as Catalog;

/**
 * Issue #1886 : règles du registre Swift CSCF, sans dépendance à GLPI. La « catégorie » de
 * NationalRegisterRules est ici le type d'architecture : il est enregistré et affiché, mais ne retire
 * aucune mesure, faute de source publique sur les mesures applicables à chaque type.
 */
final class SwiftRules extends ThemedRegisterRules
{
    /** Cadre du réglage dans l'onglet Référentiels de la configuration. */
    public const CONFIG_ANCHOR = 'grcmanager-swift';

    protected static function catalog(): string
    {
        return Catalog::class;
    }

    protected static function categories(): array
    {
        return Catalog::ARCHITECTURES;
    }

    /** Caractère choisi par l'organisation, '' pour suivre le catalogue. */
    public static function normalizeLevel(mixed $value): string
    {
        return is_string($value) && in_array($value, Catalog::LEVELS, true) ? $value : '';
    }

    /**
     * Caractère d'une fiche : celui choisi par l'organisation, sinon celui du catalogue.
     *
     * @param array<string, mixed> $row
     */
    public static function levelOf(array $row): string
    {
        $own = self::normalizeLevel($row['level'] ?? '');

        return $own !== '' ? $own : Catalog::levelFor((string) $row['code']);
    }

    /**
     * Empreinte du classement d'un registre : elle change avec le type d'architecture, le caractère d'une
     * mesure ou le catalogue du plugin, et une vérification faite avant ne compte alors plus.
     *
     * @param list<array<string, mixed>> $rows
     */
    public static function levelsFingerprint(string $architecture, array $rows): string
    {
        $levels = [];
        foreach ($rows as $row) {
            $levels[(string) $row['code']] = self::levelOf($row);
        }
        ksort($levels, SORT_STRING);

        return hash('sha256', (string) json_encode([$architecture, $levels]));
    }

    /**
     * Synthèse des mesures obligatoires, puis des mesures recommandées.
     *
     * @param list<array<string, mixed>> $rows
     * @return array<string, array<string, mixed>>
     */
    public static function summaryByLevel(array $rows, string $today): array
    {
        $summaries = [];
        foreach (Catalog::LEVELS as $level) {
            $summaries[$level] = self::summary(
                array_values(array_filter($rows, static fn (array $row): bool => self::levelOf($row) === $level)),
                $today
            );
        }

        return $summaries;
    }
}
