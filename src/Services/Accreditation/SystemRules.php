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

namespace GlpiPlugin\Grcmanager\Services\Accreditation;

use GlpiPlugin\Grcmanager\Services\Acn\AcnRules;
use GlpiPlugin\Grcmanager\Services\Recyf\RecyfRules;

/**
 * Issue #1882 : règles d'un registre suivi par système homologué, sans dépendance à GLPI. Le profil d'un
 * système dit quelles parties du texte s'appliquent.
 */
abstract class SystemRules
{
    /** @var class-string<SystemCatalog> */
    public const CATALOG = SystemCatalog::class;

    /** @var array<string, list<string>> profil => parties du texte */
    public const PROFILES = [];

    /** Profil connu, '' sinon. */
    public static function normalizeProfile(mixed $value): string
    {
        return is_string($value) && isset(static::PROFILES[$value]) ? $value : '';
    }

    /**
     * Codes applicables à un profil, dans l'ordre du texte.
     *
     * @return list<string>
     */
    public static function codes(string $profile): array
    {
        $parts = static::PROFILES[$profile] ?? [];

        return array_values(array_filter(
            array_keys(static::CATALOG::rules()),
            static fn (string $code): bool => in_array(static::CATALOG::part($code), $parts, true)
        ));
    }

    /**
     * Fiches des règles applicables au profil, dans l'ordre du texte, état et applicabilité normalisés.
     *
     * @param iterable<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function inProfile(iterable $rows, string $profile): array
    {
        $byCode = [];
        foreach ($rows as $row) {
            $row['applicability'] = AcnRules::normalizeApplicability($row['applicability'] ?? 'yes');
            $row['implementation_status'] = AcnRules::normalizeStatus($row['implementation_status'] ?? '');
            $byCode[(string) $row['code']] = $row;
        }

        return array_values(array_filter(array_map(
            static fn (string $code): ?array => $byCode[$code] ?? null,
            static::codes($profile)
        )));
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
}
