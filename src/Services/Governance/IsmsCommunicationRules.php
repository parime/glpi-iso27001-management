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

namespace GlpiPlugin\Grcmanager\Services\Governance;

use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceRecurrenceRules as Recurrence;

/**
 * Issue #1866 : règles pures (sans GLPI) du plan de communication (exigence 7.4).
 *
 * Le rythme est celui des preuves récurrentes (EvidenceRecurrenceRules, issue #886), mais calé sur la
 * première échéance du plan et non sur la dernière réalisation : un comité tenu en retard ne décale pas
 * les suivants. Une échéance donne une occurrence, une seule : relancer le calcul ne propose que les
 * échéances qui n'ont pas encore la leur.
 *
 * Une occurrence ne vaut preuve que réalisée avec une date réelle, jamais future.
 */
final class IsmsCommunicationRules
{
    public const STATUS_OPEN = 'open';
    public const STATUS_DONE = 'done';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [self::STATUS_OPEN, self::STATUS_DONE, self::STATUS_CANCELLED];

    public const DIRECTION_INTERNAL = 'internal';
    public const DIRECTION_EXTERNAL = 'external';
    public const DIRECTION_BOTH = 'both';

    public const DIRECTIONS = [self::DIRECTION_INTERNAL, self::DIRECTION_EXTERNAL, self::DIRECTION_BOTH];

    public const CHANNEL_OTHER = 'other';

    public const CHANNELS = [
        'meeting', 'email', 'report', 'intranet', 'training', 'letter', 'portal', self::CHANNEL_OTHER,
    ];

    /** État affiché d'une occurrence. */
    public const STATE_TODO = 'todo';
    public const STATE_LATE = 'late';
    public const STATE_DONE_ON_TIME = 'done_on_time';
    public const STATE_DONE_LATE = 'done_late';
    public const STATE_CANCELLED = 'cancelled';

    public const ERROR_NAME = 'name';
    public const ERROR_SENDER = 'sender';
    public const ERROR_FIRST_DATE = 'first_date';
    public const ERROR_DATE = 'date';
    public const ERROR_FUTURE = 'future';
    public const ERROR_ATTACHMENT = 'attachment';
    public const ERROR_JUSTIFICATION = 'justification';

    /** Occurrences créées au plus par communication et par passage (longue interruption des tâches). */
    public const MAX_PER_RUN = 60;

    /** Garde-fou du parcours des échéances. */
    private const MAX_STEPS = 20000;

    /** Période de la preuve, en mois. */
    public const EVIDENCE_MONTHS = 12;

    public static function status(mixed $value): string
    {
        return in_array($value, self::STATUSES, true) ? (string) $value : self::STATUS_OPEN;
    }

    public static function direction(mixed $value): string
    {
        return in_array($value, self::DIRECTIONS, true) ? (string) $value : self::DIRECTION_INTERNAL;
    }

    public static function channel(mixed $value): string
    {
        return in_array($value, self::CHANNELS, true) ? (string) $value : self::CHANNEL_OTHER;
    }

    public static function unit(mixed $value): string
    {
        return is_string($value) && Recurrence::isUnit($value) ? $value : Recurrence::UNIT_NONE;
    }

    /** Date (Y-m-d) d'une date ou d'une date et heure valide, sinon null. */
    public static function date(mixed $value): ?string
    {
        $date = is_string($value) ? substr(trim($value), 0, 10) : null;

        return Recurrence::isDate($date) ? $date : null;
    }

    /**
     * Échéances du plan, dans l'ordre, depuis la première ; une seule sans rythme.
     *
     * @param list<array{begin: string, end: string, perpetual: bool}> $holidays
     * @return \Generator<int, string>
     */
    public static function schedule(?string $first, string $unit, int $count, array $holidays = []): \Generator
    {
        $first = self::date($first);
        if ($first === null) {
            return;
        }
        $unit = self::unit($unit);
        $count = Recurrence::normalizeCount($count);
        if ($unit === Recurrence::UNIT_NONE) {
            yield $first;

            return;
        }
        if ($unit === Recurrence::UNIT_MONTH_END || $unit === Recurrence::UNIT_QUARTER_END) {
            // Dernier jour ouvré de la période de la première date, ou de la suivante s'il est passé.
            $date = (string) Recurrence::nextDue(null, $unit, 1, $first, $holidays);
            if ($date < $first) {
                $date = (string) Recurrence::nextDue($date, $unit, 1, $first, $holidays);
            }
            for ($step = 0; $step < self::MAX_STEPS && self::isUsable($date); $step++) {
                yield $date;
                $date = (string) Recurrence::nextDue($date, $unit, $count, $date, $holidays);
            }

            return;
        }
        for ($step = 0; $step < self::MAX_STEPS; $step++) {
            // Toujours calculé depuis la première date : le 31 du mois revient après février.
            $date = match ($unit) {
                Recurrence::UNIT_DAY  => Recurrence::addDays($first, $step * $count),
                Recurrence::UNIT_WEEK => Recurrence::addDays($first, 7 * $step * $count),
                Recurrence::UNIT_YEAR => Recurrence::addMonths($first, 12 * $step * $count),
                default               => Recurrence::addMonths($first, $step * $count),
            };
            if (!self::isUsable($date)) {
                return;
            }
            yield $date;
        }
    }

    private static function isUsable(string $date): bool
    {
        return strlen($date) === 10 && $date < '9000-01-01';
    }

    /**
     * Échéances dont l'occurrence est à créer aujourd'hui : celles qui sont passées depuis $from, et la
     * prochaine dès que le délai de rappel est ouvert (jamais plusieurs d'avance, même chaque semaine).
     *
     * @param array{date_first?: mixed, period_unit?: mixed, period_count?: mixed, generate_from?: mixed} $plan
     * @param array<string, string> $existing échéance => statut de son occurrence
     * @param list<array{begin: string, end: string, perpetual: bool}> $holidays
     * @return list<string>
     */
    public static function datesToCreate(
        array $plan,
        array $existing,
        string $today,
        int $leadDays,
        array $holidays = []
    ): array {
        $unit = self::unit($plan['period_unit'] ?? '');
        // Une communication unique est toujours attendue ; un rythme ne crée rien pour le passé
        // d'avant l'activation du plan.
        $from = $unit === Recurrence::UNIT_NONE ? null : self::date($plan['generate_from'] ?? null) ?? $today;
        $until = Recurrence::addDays($today, max(0, $leadDays));
        $dates = [];
        $schedule = self::schedule(
            self::date($plan['date_first'] ?? null),
            $unit,
            (int) ($plan['period_count'] ?? 1),
            $holidays
        );
        foreach ($schedule as $date) {
            if ($date > $until || count($dates) >= self::MAX_PER_RUN) {
                break;
            }
            if ($from !== null && $date < $from) {
                continue;
            }
            $known = $existing[$date] ?? null;
            if ($known === null) {
                $dates[] = $date;
            }
            if ($date > $today && !in_array($known, [self::STATUS_DONE, self::STATUS_CANCELLED], true)) {
                break;
            }
        }

        return $dates;
    }

    /**
     * Prochaine échéance prévue (aujourd'hui compris) qui n'est pas déjà close, null sans échéance.
     *
     * @param array<string, mixed> $plan
     * @param array<string, string> $existing
     * @param list<array{begin: string, end: string, perpetual: bool}> $holidays
     */
    public static function nextDate(array $plan, array $existing, string $today, array $holidays = []): ?string
    {
        $schedule = self::schedule(
            self::date($plan['date_first'] ?? null),
            self::unit($plan['period_unit'] ?? ''),
            (int) ($plan['period_count'] ?? 1),
            $holidays
        );
        foreach ($schedule as $date) {
            $known = $existing[$date] ?? self::STATUS_OPEN;
            if ($date >= $today && $known === self::STATUS_OPEN) {
                return $date;
            }
        }

        return null;
    }

    /**
     * Ce qui manque à une communication pour être active ; vide si elle est complète. Sans rythme ni
     * date, elle est faite « au besoin » : l'émetteur suffit.
     *
     * @param array<string, mixed> $plan
     * @return list<string>
     */
    public static function missing(array $plan): array
    {
        $missing = [];
        if ((int) ($plan['users_id'] ?? 0) <= 0) {
            $missing[] = self::ERROR_SENDER;
        }
        if (
            self::unit($plan['period_unit'] ?? '') !== Recurrence::UNIT_NONE
            && self::date($plan['date_first'] ?? null) === null
        ) {
            $missing[] = self::ERROR_FIRST_DATE;
        }

        return $missing;
    }

    /** Code d'erreur de la réalisation, '' si elle peut être enregistrée. */
    public static function doneError(mixed $dateDone, string $today, bool $attached, bool $required): string
    {
        $date = self::date($dateDone);
        if ($date === null) {
            return self::ERROR_DATE;
        }
        if ($date > $today) {
            return self::ERROR_FUTURE;
        }

        return $required && !$attached ? self::ERROR_ATTACHMENT : '';
    }

    /** @param array<string, mixed> $row occurrence */
    public static function state(array $row, string $today): string
    {
        $due = (string) self::date($row['date_due'] ?? null);
        switch (self::status($row['status'] ?? '')) {
            case self::STATUS_CANCELLED:
                return self::STATE_CANCELLED;
            case self::STATUS_DONE:
                $done = self::date($row['date_done'] ?? null);

                return $done !== null && $done <= $due ? self::STATE_DONE_ON_TIME : self::STATE_DONE_LATE;
            default:
                // L'échéance est incluse : attendue le 10, elle est encore à l'heure le 10.
                return $due < $today ? self::STATE_LATE : self::STATE_TODO;
        }
    }

    /** @return array{color: string, icon: string} */
    public static function stateStyle(string $state): array
    {
        return match ($state) {
            self::STATE_LATE         => ['color' => 'danger', 'icon' => 'ti-alert-triangle'],
            self::STATE_DONE_ON_TIME => ['color' => 'success', 'icon' => 'ti-circle-check'],
            self::STATE_DONE_LATE    => ['color' => 'warning', 'icon' => 'ti-clock-check'],
            self::STATE_CANCELLED    => ['color' => 'secondary', 'icon' => 'ti-ban'],
            default                  => ['color' => 'info', 'icon' => 'ti-hourglass'],
        };
    }

    public static function evidenceStart(string $today): string
    {
        return Recurrence::addMonths($today, -self::EVIDENCE_MONTHS);
    }

    /**
     * Synthèse des occurrences attendues ou réalisées depuis $start : part réalisée à temps (rapportée à
     * celles qui étaient attendues), retards, réalisations sans pièce jointe. Les occurrences annulées et
     * une réalisation sans date réelle valable ne comptent pas comme preuve.
     *
     * @param list<array<string, mixed>> $rows occurrences (documents : nombre de pièces jointes)
     * @return array{expected: int, done: int, on_time: int, late_done: int, overdue: int, upcoming: int,
     *     without_document: int, on_time_rate: ?int}
     */
    public static function summarize(array $rows, string $start, string $today): array
    {
        $summary = [
            'expected' => 0, 'done' => 0, 'on_time' => 0, 'late_done' => 0, 'overdue' => 0, 'upcoming' => 0,
            'without_document' => 0,
        ];
        foreach ($rows as $row) {
            $state = self::state($row, $today);
            $due = (string) self::date($row['date_due'] ?? null);
            $done = self::date($row['date_done'] ?? null);
            if ($state === self::STATE_CANCELLED) {
                continue;
            }
            if ($state === self::STATE_TODO) {
                $summary['upcoming']++;
                continue;
            }
            if ($state === self::STATE_LATE) {
                // Un retard compte tant qu'il n'est pas traité, même ancien.
                $summary['overdue']++;
                $summary['expected']++;
                continue;
            }
            if ($done === null || $done > $today) {
                $summary['expected']++;
                continue;
            }
            if ($due < $start && $done < $start) {
                continue;
            }
            $summary['expected']++;
            $summary['done']++;
            $summary[$state === self::STATE_DONE_ON_TIME ? 'on_time' : 'late_done']++;
            if ((int) ($row['documents'] ?? 0) === 0) {
                $summary['without_document']++;
            }
        }

        return $summary + [
            'on_time_rate' => $summary['expected'] === 0
                ? null : intdiv(100 * $summary['on_time'], $summary['expected']),
        ];
    }
}
