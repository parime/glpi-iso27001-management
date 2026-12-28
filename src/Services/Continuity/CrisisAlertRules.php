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

use GlpiPlugin\Grcmanager\Services\Exercise\CrisisExercise as ExerciseRules;

/**
 * Issue #1897 : règles pures (sans GLPI) de l'alerte de crise et de son appel en cascade.
 *
 * Une alerte se compose de chaînes : un titulaire (ou un groupe) au niveau 0, puis ses suppléants, un
 * niveau chacun. Un seul niveau est appelé à la fois. Le suivant n'est dû que si personne n'a confirmé
 * dans la chaîne, et que tous les appelés ont répondu « indisponible » ou que le délai est passé. Une
 * ligne n'est appelée qu'une fois : la cascade est donc bornée par le nombre de niveaux.
 */
final class CrisisAlertRules
{
    /** Pas encore appelé (suppléant en réserve). */
    public const PENDING = 'pending';
    /** Appelé, sans réponse. */
    public const NOTIFIED = 'notified';
    public const RECEIVED = 'received';
    public const AVAILABLE = 'available';
    public const UNAVAILABLE = 'unavailable';
    /** Compte désactivé ou sans profil dans l'entité au moment de l'appel : rien n'a été envoyé. */
    public const UNREACHABLE = 'unreachable';

    /** Réponses que la personne alertée peut donner. */
    public const ANSWERS = [self::RECEIVED, self::AVAILABLE, self::UNAVAILABLE];

    /** Réponses qui arrêtent la cascade de la chaîne. */
    public const CONFIRMED = [self::RECEIVED, self::AVAILABLE];

    public const STATUS_RUNNING = 'running';
    public const STATUS_ENDED = 'ended';

    public const END_MANUAL = 'manual';
    public const END_CLOSED = 'closed';
    public const END_EXPIRED = 'expired';

    /** État d'une chaîne : confirmée, en attente, suppléant à appeler, plus personne à appeler. */
    public const CHAIN_COVERED = 'covered';
    public const CHAIN_WAITING = 'waiting';
    public const CHAIN_DUE = 'due';
    public const CHAIN_EXHAUSTED = 'exhausted';

    /** Délai avant d'appeler le suppléant (minutes). */
    public const DEFAULT_DELAY = 15;
    public const MIN_DELAY = 5;
    public const MAX_DELAY = 240;

    /** Bornes d'une alerte : suppléants par chaîne, personnes en tout, durée de vie. */
    public const MAX_DEPUTIES = 5;
    public const MAX_PEOPLE = 200;
    public const MAX_HOURS = 24;

    public static function sanitizeDelay(mixed $value): int
    {
        if (!is_numeric($value)) {
            return self::DEFAULT_DELAY;
        }

        return max(self::MIN_DELAY, min(self::MAX_DELAY, (int) $value));
    }

    /** Une alerte oubliée s'éteint d'elle-même : plus d'envoi ni de réponse après MAX_HOURS heures. */
    public static function isExpired(string $startedAt, string $now): bool
    {
        return (int) strtotime($now) - (int) strtotime($startedAt) >= self::MAX_HOURS * 3600;
    }

    /**
     * Niveaux d'une chaîne : personnes en double retirées (le premier niveau l'emporte), niveaux vides
     * supprimés, suppléants limités à MAX_DEPUTIES.
     *
     * @param array<array-key, list<int>> $levels
     * @return list<list<int>>
     */
    public static function levels(array $levels): array
    {
        $seen = [];
        $result = [];
        foreach ($levels as $people) {
            $kept = [];
            foreach ($people as $usersId) {
                if ($usersId > 0 && !isset($seen[$usersId])) {
                    $seen[$usersId] = true;
                    $kept[] = $usersId;
                }
            }
            if ($kept !== []) {
                $result[] = $kept;
            }
        }

        return array_slice($result, 0, self::MAX_DEPUTIES + 1);
    }

    /**
     * Personnes différentes d'une alerte à lancer (une personne citée deux fois n'est appelée qu'une fois).
     *
     * @param list<list<list<int>>> $chains
     */
    public static function countPeople(array $chains): int
    {
        $people = [];
        foreach ($chains as $levels) {
            foreach ($levels as $level) {
                foreach ($level as $usersId) {
                    $people[$usersId] = true;
                }
            }
        }

        return count($people);
    }

    /**
     * État de chaque chaîne.
     *
     * @param iterable<array<string, mixed>> $rows destinataires : chain, level, state, notified_at, confirmed_at
     * @return array<int, array{status: string, level: int, next_level: ?int, due_at: ?string, confirmed_at: ?string}>
     */
    public static function chains(iterable $rows, int $delay, string $now): array
    {
        $byChain = [];
        foreach ($rows as $row) {
            $byChain[(int) $row['chain']][] = $row;
        }
        ksort($byChain);

        return array_map(
            static fn (array $chain): array => self::chain($chain, $delay, $now),
            $byChain
        );
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array{status: string, level: int, next_level: ?int, due_at: ?string, confirmed_at: ?string}
     */
    private static function chain(array $rows, int $delay, string $now): array
    {
        $called = array_filter($rows, static fn (array $row): bool => $row['state'] !== self::PENDING);
        $level = $called === [] ? -1 : max(array_map(static fn (array $row): int => (int) $row['level'], $called));
        $reserve = array_filter(
            array_map(
                static fn (array $row): int => $row['state'] === self::PENDING ? (int) $row['level'] : -1,
                $rows
            ),
            static fn (int $candidate): bool => $candidate > $level
        );
        $next = $reserve === [] ? null : min($reserve);
        $result = [
            'status' => self::CHAIN_WAITING, 'level' => $level, 'next_level' => $next, 'due_at' => null,
            'confirmed_at' => null,
        ];

        $confirmed = array_filter(
            $called,
            static fn (array $row): bool => in_array($row['state'], self::CONFIRMED, true)
        );
        if ($confirmed !== []) {
            $dates = array_filter(array_map(
                static fn (array $row): string => (string) ($row['confirmed_at'] ?? ''),
                $confirmed
            ));

            return [
                'status' => self::CHAIN_COVERED,
                'confirmed_at' => $dates === [] ? null : min($dates),
            ] + $result;
        }

        // Dernier niveau appelé : on attend tant que quelqu'un peut encore répondre dans le délai.
        $silent = array_filter(
            $called,
            static fn (array $row): bool => (int) $row['level'] === $level && $row['state'] === self::NOTIFIED
        );
        if ($silent !== []) {
            $since = max(array_map(static fn (array $row): string => (string) $row['notified_at'], $silent));
            $due = (int) strtotime($since) + $delay * 60;
            $result['due_at'] = date('Y-m-d H:i:s', $due);
            if ((int) strtotime($now) < $due) {
                return $result;
            }
        }
        $result['status'] = $next === null ? self::CHAIN_EXHAUSTED : self::CHAIN_DUE;

        return $result;
    }

    /**
     * Bilan chiffré d'une alerte. Le délai de mobilisation est celui de la dernière chaîne confirmée : il
     * n'existe que si toutes les chaînes le sont. Le délai moyen de confirmation part de l'appel de chacun.
     *
     * @param list<array<string, mixed>> $rows
     * @return array{people: int, confirmed: int, available: int, unavailable: int, waiting: int, chains: int,
     *     covered: int, mobilisation: ?int, average: ?int}
     */
    public static function summary(array $rows, string $startedAt, int $delay, string $now): array
    {
        // Une personne présente dans deux chaînes ne compte qu'une fois ; un compte supprimé (0) reste compté.
        $people = [];
        foreach ($rows as $index => $row) {
            if (!in_array($row['state'], [self::PENDING, self::UNREACHABLE], true)) {
                $people[(int) $row['users_id'] > 0 ? 'u' . (int) $row['users_id'] : 'r' . $index] = $row;
            }
        }
        $count = static fn (array $states): int => count(array_filter(
            $people,
            static fn (array $row): bool => in_array($row['state'], $states, true)
        ));
        $delays = [];
        foreach ($people as $row) {
            $called = (string) ($row['notified_at'] ?? $startedAt);
            $minutes = in_array($row['state'], self::CONFIRMED, true)
                ? ExerciseRules::minutesSince($called, $row['confirmed_at'] ?? null) : null;
            if ($minutes !== null) {
                $delays[] = $minutes;
            }
        }
        $chains = self::chains($rows, $delay, $now);
        $covered = array_filter(
            $chains,
            static fn (array $chain): bool => $chain['status'] === self::CHAIN_COVERED
        );
        $dates = array_filter(array_column($covered, 'confirmed_at'));

        return [
            'people'       => count($people),
            'confirmed'    => $count(self::CONFIRMED),
            'available'    => $count([self::AVAILABLE]),
            'unavailable'  => $count([self::UNAVAILABLE]),
            'waiting'      => $count([self::NOTIFIED]),
            'chains'       => count($chains),
            'covered'      => count($covered),
            'mobilisation' => $chains !== [] && count($covered) === count($chains) && $dates !== []
                ? ExerciseRules::minutesSince($startedAt, max($dates)) : null,
            'average'      => $delays === [] ? null : (int) round(array_sum($delays) / count($delays)),
        ];
    }
}
