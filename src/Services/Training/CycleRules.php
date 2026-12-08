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

namespace GlpiPlugin\Grcmanager\Services\Training;

/**
 * Issue #883 : règles des programmes de formation par cycles et de leurs relances, sans base de
 * données.
 *
 * Un programme est unique (cycle de 0 mois : un seul cycle) ou répété (ex. 12 mois : un cycle par
 * an). Chaque cycle crée une nouvelle obligation pour les participants du programme, à faire avant
 * l'échéance du cycle ; les participants qui ne l'ont pas faite sont relancés tous les « délai »
 * jours après le début du cycle, « nombre » fois au plus.
 */
final class CycleRules
{
    public const MAX_CYCLE_MONTHS = 60;
    public const DEFAULT_DUE_DAYS = 30;
    public const MAX_DUE_DAYS = 365;
    public const DEFAULT_REMINDER_DELAY = 7;
    public const DEFAULT_REMINDER_COUNT = 3;
    public const MAX_REMINDER_DELAY = 90;
    public const MAX_REMINDER_COUNT = 10;
    /** Valeur d'un programme qui reprend le réglage par défaut. */
    public const USE_DEFAULT = -1;

    public static function cycleMonths(mixed $value): int
    {
        return is_numeric($value) ? max(0, min(self::MAX_CYCLE_MONTHS, (int) $value)) : 0;
    }

    public static function dueDays(mixed $value): int
    {
        if (!is_numeric($value) || (int) $value < 1) {
            return self::DEFAULT_DUE_DAYS;
        }

        return min(self::MAX_DUE_DAYS, (int) $value);
    }

    /** Délai entre deux relances (jours) : 1 à MAX_REMINDER_DELAY, $fallback sinon. */
    public static function reminderDelay(mixed $value, int $fallback = self::DEFAULT_REMINDER_DELAY): int
    {
        if (!is_numeric($value) || (int) $value < 1) {
            return $fallback;
        }

        return min(self::MAX_REMINDER_DELAY, (int) $value);
    }

    /** Nombre de relances : 0 (aucune) à MAX_REMINDER_COUNT, $fallback sinon. */
    public static function reminderCount(mixed $value, int $fallback = self::DEFAULT_REMINDER_COUNT): int
    {
        if (!is_numeric($value) || (int) $value < 0) {
            return $fallback;
        }

        return min(self::MAX_REMINDER_COUNT, (int) $value);
    }

    /**
     * Valeur d'un programme : vide ou USE_DEFAULT reprend le réglage par défaut (USE_DEFAULT),
     * sinon la valeur bornée par $normalize.
     *
     * @param callable(mixed): int $normalize
     */
    public static function overrideValue(mixed $value, callable $normalize): int
    {
        if ($value === null || $value === '' || (is_numeric($value) && (int) $value === self::USE_DEFAULT)) {
            return self::USE_DEFAULT;
        }

        return $normalize($value);
    }

    /** Valeur appliquée : celle du programme, ou le réglage par défaut. */
    public static function effective(int $programmeValue, int $default): int
    {
        return $programmeValue === self::USE_DEFAULT ? $default : $programmeValue;
    }

    /**
     * Début du prochain cycle : aujourd'hui pour le premier, sinon le début du dernier plus la
     * durée du cycle ; null pour un programme unique déjà lancé.
     */
    public static function nextStart(?string $lastStart, int $cycleMonths, string $today): ?string
    {
        if ($lastStart === null || $lastStart === '') {
            return $today;
        }
        if ($cycleMonths <= 0) {
            return null;
        }

        return self::addMonths($lastStart, $cycleMonths);
    }

    /**
     * Le cycle suivant d'un programme répété est-il à ouvrir (tâche automatique) ? Le premier
     * cycle est toujours ouvert à la main.
     */
    public static function isNextCycleDue(?string $lastStart, int $cycleMonths, string $today): bool
    {
        if ($lastStart === null || $lastStart === '' || $cycleMonths <= 0) {
            return false;
        }

        return (string) self::nextStart($lastStart, $cycleMonths, $today) <= $today;
    }

    public static function dueDate(string $start, int $dueDays): string
    {
        return self::addDays($start, $dueDays);
    }

    /**
     * Une relance est-elle due ? La k-ième relance part k × délai jours après le début du cycle,
     * tant que moins de « nombre » relances sont parties.
     */
    public static function isReminderDue(string $start, int $delayDays, int $count, int $sent, string $today): bool
    {
        if ($delayDays < 1 || $sent >= $count) {
            return false;
        }

        return self::addDays($start, ($sent + 1) * $delayDays) <= $today;
    }

    public static function addDays(string $date, int $days): string
    {
        return (new \DateTimeImmutable($date))->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    /**
     * Ajoute des mois sans déborder sur le mois suivant : 31 janvier + 1 mois = 28 ou 29 février.
     */
    public static function addMonths(string $date, int $months): string
    {
        $start = new \DateTimeImmutable($date);
        $first = $start->modify('first day of this month')->modify(sprintf('%+d months', $months));
        $day = min((int) $start->format('d'), (int) $first->format('t'));

        return $first->setDate((int) $first->format('Y'), (int) $first->format('m'), $day)->format('Y-m-d');
    }
}
