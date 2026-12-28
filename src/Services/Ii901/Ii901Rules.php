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

namespace GlpiPlugin\Grcmanager\Services\Ii901;

use GlpiPlugin\Grcmanager\Services\Acn\AcnRules;
use GlpiPlugin\Grcmanager\Services\Recyf\RecyfRules;

/**
 * Issue #1882 : règles du registre II 901, sans dépendance à GLPI. Le profil d'un système dit quelles
 * parties du texte s'appliquent (article 4). Une administration de l'État dont le système est sensible
 * sans être Diffusion Restreinte n'applique que la PSSIE : aucun profil n'est proposé pour elle.
 */
final class Ii901Rules
{
    /** Entité hors État, système sensible : titre II et annexe 1. */
    public const PROFILE_SENSITIVE = 'sensitive';
    /** Entité hors État, système Diffusion Restreinte : titres II et III, annexe 1. */
    public const PROFILE_RESTRICTED = 'restricted';
    /** Administration de l'État, système Diffusion Restreinte : titre III (la PSSIE s'y ajoute). */
    public const PROFILE_STATE_RESTRICTED = 'state_dr';

    /** @var array<string, list<string>> profil => parties du texte */
    public const PROFILES = [
        self::PROFILE_RESTRICTED       => [
            Ii901Catalog::PART_SENSITIVE, Ii901Catalog::PART_RESTRICTED, Ii901Catalog::PART_ANNEX,
        ],
        self::PROFILE_SENSITIVE        => [Ii901Catalog::PART_SENSITIVE, Ii901Catalog::PART_ANNEX],
        self::PROFILE_STATE_RESTRICTED => [Ii901Catalog::PART_RESTRICTED],
    ];

    /** Profil connu, '' sinon. */
    public static function normalizeProfile(mixed $value): string
    {
        return is_string($value) && isset(self::PROFILES[$value]) ? $value : '';
    }

    /**
     * Codes applicables à un profil, dans l'ordre du texte.
     *
     * @return list<string>
     */
    public static function codes(string $profile): array
    {
        $parts = self::PROFILES[$profile] ?? [];

        return array_values(array_filter(
            array_keys(Ii901Catalog::rules()),
            static fn (string $code): bool => in_array(Ii901Catalog::part($code), $parts, true)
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
            self::codes($profile)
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
