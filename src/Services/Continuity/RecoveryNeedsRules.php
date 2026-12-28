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

namespace GlpiPlugin\Grcmanager\Services\Continuity;

/**
 * Issue #1896 : règles des besoins de reprise d'un processus métier (ISO 22301 8.2.2 et 8.3), sans
 * base. Un palier est une durée écoulée depuis l'interruption ; à chaque palier, un niveau minimal
 * d'activité, un effectif et des postes de travail. Les incohérences sont signalées par un code,
 * jamais corrigées.
 *
 * Un palier : ['hours' => int, 'percent' => ?int, 'description' => string, 'staff' => ?int,
 * 'workstations' => ?int] ; null veut dire « non défini », à ne pas confondre avec 0.
 */
final class RecoveryNeedsRules
{
    public const DEFAULT_STEPS = [4, 24, 72, 168];

    public const MAX_STEPS = 6;

    /** Effectif, postes ou capacité au plus. */
    public const MAX_COUNT = 100000;

    /**
     * Paliers proposés : durées connues de la BIA, triées, six au plus ; ceux par défaut sinon.
     *
     * @return list<int>
     */
    public static function normalizeSteps(mixed $value): array
    {
        $steps = [];
        foreach (is_array($value) ? $value : [] as $hours) {
            $hours = BusinessImpactRules::sanitizeDuration($hours);
            if ($hours > 0) {
                $steps[$hours] = $hours;
            }
        }
        sort($steps);

        return $steps === [] ? self::DEFAULT_STEPS : array_slice($steps, 0, self::MAX_STEPS);
    }

    /** Entier de 0 à $max, null s'il est vide ou hors bornes. */
    public static function sanitizeNumber(mixed $value, int $max): ?int
    {
        $value = is_string($value) ? trim($value) : $value;
        if (!is_int($value) && !(is_string($value) && preg_match('/^\d{1,9}$/', $value) === 1)) {
            return null;
        }
        $number = (int) $value;

        return $number >= 0 && $number <= $max ? $number : null;
    }

    /**
     * Un niveau est attendu à ce palier : pourcentage non nul, ou texte seul.
     *
     * @param array{hours: int, percent: ?int, description: string, staff: ?int, workstations: ?int} $level
     */
    public static function expectsActivity(array $level): bool
    {
        return $level['percent'] === null ? trim($level['description']) !== '' : $level['percent'] > 0;
    }

    /**
     * Premier palier où une activité minimale est attendue (0 : aucun).
     *
     * @param list<array{hours: int, percent: ?int, description: string, staff: ?int, workstations: ?int}> $levels
     */
    public static function firstExpected(array $levels): int
    {
        $hours = array_column(array_filter($levels, [self::class, 'expectsActivity']), 'hours');

        return $hours === [] ? 0 : min($hours);
    }

    /**
     * Contrôles des paliers. Codes :
     * - mbco_missing : aucun niveau minimal d'activité attendu ;
     * - mbco_after_mtpd : le premier niveau n'est attendu qu'après la durée maximale d'interruption ;
     * - mbco_decreasing : le niveau baisse alors que l'interruption dure ;
     * - resources_missing : un niveau est attendu sans effectif, poste ni ressource pour l'atteindre.
     *
     * @param list<array{hours: int, percent: ?int, description: string, staff: ?int, workstations: ?int}> $levels
     * @return list<string>
     */
    public static function levelIssues(int $mtpd, array $levels, bool $hasResources): array
    {
        $first = self::firstExpected($levels);
        if ($first === 0) {
            return ['mbco_missing'];
        }
        $issues = [];
        if ($mtpd > 0 && $first > $mtpd) {
            $issues[] = 'mbco_after_mtpd';
        }
        if (self::isDecreasing($levels)) {
            $issues[] = 'mbco_decreasing';
        }
        $counts = array_merge(array_column($levels, 'staff'), array_column($levels, 'workstations'));
        if (!$hasResources && array_filter($counts) === []) {
            $issues[] = 'resources_missing';
        }

        return $issues;
    }

    /**
     * @param list<array{hours: int, percent: ?int, description: string, staff: ?int, workstations: ?int}> $levels
     */
    private static function isDecreasing(array $levels): bool
    {
        usort($levels, static fn (array $a, array $b): int => $a['hours'] <=> $b['hours']);
        $previous = 0;
        foreach (array_column($levels, 'percent') as $percent) {
            if ($percent !== null && $percent < $previous) {
                return true;
            }
            $previous = $percent ?? $previous;
        }

        return false;
    }

    /**
     * Contrôles du palier d'une ressource. Codes :
     * - resource_after_mtpd : attendue après la durée maximale d'interruption ;
     * - resource_slower : son propre RTO dépasse le palier où le processus en a besoin.
     *
     * @return list<string>
     */
    public static function timingIssues(int $fromHours, int $mtpd, int $resourceRto): array
    {
        $issues = [];
        if ($fromHours > 0 && $mtpd > 0 && $fromHours > $mtpd) {
            $issues[] = 'resource_after_mtpd';
        }
        if ($fromHours > 0 && $resourceRto > $fromHours) {
            $issues[] = 'resource_slower';
        }

        return $issues;
    }

    /**
     * Personnes qui sont la seule personne clé d'au moins deux processus critiques. Un processus
     * suivi aussi par une équipe, ou par une autre personne, a une relève.
     *
     * @param array<int, list<int>> $people processus critique => personnes clés
     * @param array<int, bool> $hasTeam processus => une équipe est désignée
     * @return array<int, list<int>> personne => processus
     */
    public static function soleKeyPeople(array $people, array $hasTeam): array
    {
        $sole = [];
        foreach ($people as $processId => $users) {
            $users = array_values(array_unique($users));
            if (count($users) === 1 && !($hasTeam[$processId] ?? false)) {
                $sole[$users[0]][] = $processId;
            }
        }

        return array_filter($sole, static fn (array $processes): bool => count($processes) > 1);
    }

    /**
     * Plus grand effectif attendu en même temps sur un site. L'effectif d'un palier vaut jusqu'au
     * palier suivant renseigné ; un processus compte à partir du palier où il utilise le site.
     *
     * @param list<array{from: int, staff: array<int, int>}> $uses par processus : premier palier
     *     d'utilisation, et effectif par palier
     * @return array{hours: int, staff: int} palier le plus chargé (premier atteint)
     */
    public static function siteLoad(array $uses): array
    {
        $hours = [];
        foreach ($uses as $use) {
            $hours = array_merge($hours, array_keys($use['staff']), $use['from'] > 0 ? [$use['from']] : []);
        }
        $hours = array_unique($hours);
        sort($hours);
        $peak = ['hours' => 0, 'staff' => 0];
        foreach ($hours as $hour) {
            $total = 0;
            foreach ($uses as $use) {
                $total += $hour >= $use['from'] ? self::staffAt($use['staff'], $hour) : 0;
            }
            if ($total > $peak['staff']) {
                $peak = ['hours' => $hour, 'staff' => $total];
            }
        }

        return $peak;
    }

    /** @param array<int, int> $staff palier => effectif */
    private static function staffAt(array $staff, int $hour): int
    {
        ksort($staff);
        $current = 0;
        foreach ($staff as $from => $count) {
            if ($from <= $hour) {
                $current = $count;
            }
        }

        return $current;
    }
}
