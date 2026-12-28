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
use GlpiPlugin\Grcmanager\Services\Iec62443\Iec62443CatalogDefaults as Catalog;

/**
 * Issue #1871 : règles des zones et conduits IEC 62443, sans dépendance à GLPI.
 *
 * Un niveau de sécurité se note par exigence fondamentale (FR 1 à FR 7), de 0 (rien de demandé, ou rien
 * d'atteint) à 4 : c'est l'écriture habituelle « SL-T(zone) = {2 2 0 1 3 1 3} ». Il est enregistré en
 * sept chiffres (« 2201313 »).
 */
final class Iec62443ZoneRules
{
    public const KIND_ZONE = 'zone';
    public const KIND_CONDUIT = 'conduit';

    /** Nombre d'exigences fondamentales. */
    public const COUNT = 7;

    /** États d'une zone : aucun niveau visé, écart, niveaux visés atteints. */
    public const STATE_UNSET = 'unset';
    public const STATE_GAP = 'gap';
    public const STATE_OK = 'ok';

    public static function kind(mixed $value): string
    {
        return $value === self::KIND_CONDUIT ? self::KIND_CONDUIT : self::KIND_ZONE;
    }

    /**
     * Niveaux enregistrés, par numéro d'exigence fondamentale (1 à 7) ; 0 pour une valeur inconnue.
     *
     * @return array<int, int>
     */
    public static function levels(mixed $stored): array
    {
        $text = is_scalar($stored) ? (string) $stored : '';
        $levels = [];
        for ($number = 1; $number <= self::COUNT; $number++) {
            $levels[$number] = self::level($text[$number - 1] ?? '');
        }

        return $levels;
    }

    /**
     * Niveaux à enregistrer : ceux reçus du formulaire, les autres restent inchangés.
     *
     * @param array<mixed> $posted numéro d'exigence fondamentale => niveau
     */
    public static function store(array $posted, mixed $current = ''): string
    {
        $levels = self::levels($current);
        foreach ($levels as $number => $level) {
            $levels[$number] = array_key_exists($number, $posted) ? self::level($posted[$number]) : $level;
        }

        return implode('', $levels);
    }

    private static function level(mixed $value): int
    {
        return is_scalar($value) && preg_match('/^[0-4]$/D', (string) $value) === 1 ? (int) $value : 0;
    }

    /**
     * Niveau visé et atteint de chaque exigence fondamentale. Sans niveau visé, il n'y a pas d'écart.
     *
     * @return array<int, array{group: string, target: int, achieved: int, gap: bool}>
     */
    public static function compare(mixed $target, mixed $achieved): array
    {
        $reached = self::levels($achieved);
        $lines = [];
        foreach (self::levels($target) as $number => $level) {
            $lines[$number] = [
                'group'    => 'FR ' . $number,
                'target'   => $level,
                'achieved' => $reached[$number],
                'gap'      => $reached[$number] < $level,
            ];
        }

        return $lines;
    }

    public static function state(mixed $target, mixed $achieved): string
    {
        $lines = self::compare($target, $achieved);

        return match (true) {
            in_array(true, array_column($lines, 'gap'), true) => self::STATE_GAP,
            max(array_column($lines, 'target')) === 0         => self::STATE_UNSET,
            default                                           => self::STATE_OK,
        };
    }

    /** Un conduit relie deux zones différentes. */
    public static function areEndsValid(int $first, int $second): bool
    {
        return $first > 0 && $second > 0 && $first !== $second;
    }

    /**
     * Exigences système du registre qui séparent le niveau atteint du niveau visé : applicables, pas
     * encore mises en œuvre, demandées au-dessus du niveau atteint et jusqu'au niveau visé.
     *
     * @param list<array<string, mixed>> $rows fiches du registre
     * @return list<array<string, mixed>>
     */
    public static function missingRequirements(array $rows, string $group, int $achieved, int $target): array
    {
        return array_values(array_filter($rows, static function (array $row) use ($group, $achieved, $target): bool {
            $code = (string) $row['code'];
            $level = Catalog::levelOf($code);

            return Catalog::groupOf($code) === $group && $level > $achieved && $level <= $target
                && AcnRules::isApplicable($row) && !AcnRules::isDone($row);
        }));
    }
}
