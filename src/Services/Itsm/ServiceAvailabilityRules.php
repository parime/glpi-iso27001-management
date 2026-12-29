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

namespace GlpiPlugin\Grcmanager\Services\Itsm;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Issue #1900 : disponibilité mensuelle d'un service. Logique pure, sans GLPI.
 *
 * Disponibilité = (temps de service convenu - arrêts non planifiés) / temps de service convenu, où le
 * temps de service convenu est l'ensemble des heures de service du mois, moins les arrêts planifiés
 * tombés pendant ces heures. Un arrêt hors des heures de service ne compte pas ; une seconde couverte à
 * la fois par un arrêt planifié et par une panne est planifiée ; deux pannes simultanées comptent une fois.
 *
 * Aucune panne enregistrée ne veut pas dire « aucune panne » : tant qu'une personne n'a pas confirmé le
 * mois (ou relevé son taux dans l'outil de supervision), il est « inconnu », jamais à 100 %.
 *
 * Les taux sont en millièmes de % (entiers), arrondis vers le bas : 99,9996 % n'est pas affiché 100 %.
 *
 * @phpstan-type Interval array{0: int, 1: int}
 * @phpstan-type Outage array{start: int, end: int|null, planned: bool}
 * @phpstan-type Figures array{service: int, planned: int, agreed: int, down: int, rate: int|null}
 */
final class ServiceAvailabilityRules
{
    /** Un taux de 100 %, en millièmes de %. */
    public const FULL = 100000;

    /** Origine d'un mois confirmé : arrêts du journal, ou taux relevé dans un outil. */
    public const SOURCE_OUTAGES = 'outages';
    public const SOURCE_ENTERED = 'entered';

    public const STATE_IN_PROGRESS = 'in_progress';
    public const STATE_UNKNOWN = 'unknown';
    public const STATE_RECONFIRM = 'reconfirm';
    public const STATE_NO_SERVICE = 'no_service';
    public const STATE_NO_TARGET = 'no_target';
    public const STATE_ON_TARGET = 'on_target';
    public const STATE_OFF_TARGET = 'off_target';

    public const REFUSED_START = 'start';
    public const REFUSED_END = 'end';
    public const REFUSED_ORDER = 'order';
    public const REFUSED_FUTURE = 'future';
    public const REFUSED_PLANNED_END = 'planned_end';
    public const REFUSED_TOO_LONG = 'too_long';

    /** Durée maximale d'un arrêt, en secondes (deux ans) : au-delà, c'est une erreur de saisie. */
    public const MAX_OUTAGE = 63072000;

    // ------------------------------------------------------------------ Mois.

    /** Mois « AAAA-MM », null si la valeur n'en est pas un. */
    public static function month(mixed $raw): ?string
    {
        if (!is_string($raw) || preg_match('/^(20\d{2})-(0[1-9]|1[0-2])(?:-\d{2})?$/', $raw, $match) !== 1) {
            return null;
        }

        return $match[1] . '-' . $match[2];
    }

    public static function monthOf(int $time, DateTimeZone $zone): string
    {
        return (new DateTimeImmutable('@' . $time))->setTimezone($zone)->format('Y-m');
    }

    /** @return Interval début du mois et début du suivant, à minuit dans le fuseau */
    public static function bounds(string $month, DateTimeZone $zone): array
    {
        $start = new DateTimeImmutable($month . '-01 00:00:00', $zone);

        return [$start->getTimestamp(), $start->modify('+1 month')->getTimestamp()];
    }

    /**
     * Les $count derniers mois, du plus récent (le mois en cours) au plus ancien.
     *
     * @return list<string>
     */
    public static function lastMonths(int $count, int $now, DateTimeZone $zone): array
    {
        $first = new DateTimeImmutable(self::monthOf($now, $zone) . '-01');
        $months = [];
        for ($i = 0; $i < $count; $i++) {
            $months[] = $first->modify('-' . $i . ' months')->format('Y-m');
        }

        return $months;
    }

    public static function isComplete(string $month, int $now, DateTimeZone $zone): bool
    {
        return self::bounds($month, $zone)[1] <= $now;
    }

    // ------------------------------------------------------------------ Calcul.

    /**
     * Temps de service, arrêts et taux de la période [from, to[. Un arrêt en cours court jusqu'à $to.
     *
     * @param list<Interval> $windows heures de service (ServiceHours::windows())
     * @param list<Outage> $outages
     * @return Figures
     */
    public static function compute(array $windows, array $outages, int $from, int $to): array
    {
        $windows = Intervals::clip($windows, $from, $to);
        $stops = [[], []];
        foreach ($outages as $outage) {
            $stops[(int) $outage['planned']][] = [$outage['start'], $outage['end'] ?? $to];
        }
        $service = Intervals::seconds($windows);
        $plannedParts = Intervals::intersect($windows, $stops[1]);
        $planned = Intervals::seconds($plannedParts);
        $agreed = $service - $planned;
        // Panne pendant les heures de service, moins ce que couvrait un arrêt planifié.
        $unplanned = Intervals::intersect($windows, $stops[0]);
        $down = Intervals::seconds($unplanned) - Intervals::seconds(Intervals::intersect($unplanned, $plannedParts));

        return [
            'service' => $service,
            'planned' => $planned,
            'agreed'  => $agreed,
            'down'    => $down,
            'rate'    => self::rate($agreed, $down),
        ];
    }

    /** Taux en millièmes de %, arrondi vers le bas ; null sans temps de service convenu. */
    public static function rate(int $agreed, int $down): ?int
    {
        return $agreed <= 0 ? null : intdiv(max(0, $agreed - $down) * self::FULL, $agreed);
    }

    /**
     * Taux saisi (« 99,95 ») ou lu dans la base, en millièmes de %, tronqué à trois décimales ; null si ce
     * n'est pas un nombre de 0 à 100. Lu comme un texte : aucun arrondi de nombre à virgule flottante.
     */
    public static function parseRate(mixed $raw): ?int
    {
        if (!is_scalar($raw) || preg_match('/^(\d{1,3})(?:[.,](\d{1,9}))?$/', trim((string) $raw), $match) !== 1) {
            return null;
        }
        $milli = (int) $match[1] * 1000 + (int) str_pad(substr($match[2] ?? '', 0, 3), 3, '0');

        return $milli <= self::FULL ? $milli : null;
    }

    /** Valeur enregistrée dans la base (« 99.950 »). */
    public static function toDecimal(int $milli): string
    {
        return sprintf('%d.%03d', intdiv($milli, 1000), $milli % 1000);
    }

    /**
     * État d'un mois. L'objectif est celui figé à la confirmation : le changer ensuite ne réécrit pas le
     * passé.
     *
     * @param array{rate: int|null, target: int|null, stale: bool}|null $measure mois confirmé, null sinon
     */
    public static function state(?array $measure, bool $complete): string
    {
        return match (true) {
            !$complete                           => self::STATE_IN_PROGRESS,
            $measure === null                    => self::STATE_UNKNOWN,
            $measure['stale']                    => self::STATE_RECONFIRM,
            $measure['rate'] === null            => self::STATE_NO_SERVICE,
            $measure['target'] === null          => self::STATE_NO_TARGET,
            $measure['rate'] >= $measure['target'] => self::STATE_ON_TARGET,
            default                              => self::STATE_OFF_TARGET,
        };
    }

    /**
     * Tendance de chaque mois par rapport au mois confirmé précédent ; vide sans comparaison possible.
     *
     * @param list<int|null> $rates du plus récent au plus ancien, null si le mois n'est pas confirmé
     * @return list<string> « up », « same », « down » ou vide
     */
    public static function trends(array $rates): array
    {
        $trends = [];
        $previous = null;
        foreach (array_reverse($rates) as $rate) {
            $trends[] = $rate === null || $previous === null
                ? '' : ['down', 'same', 'up'][($rate <=> $previous) + 1];
            $previous = $rate ?? $previous;
        }

        return array_reverse($trends);
    }

    // ------------------------------------------------------------------ Arrêts.

    /** Date et heure d'un formulaire (« 2026-03-01T08:00 ») au format de la base, null si invalide. */
    public static function dateTime(mixed $raw): ?string
    {
        if (
            !is_string($raw)
            || preg_match('/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?$/', trim($raw), $m) !== 1
            || !checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 2000
            || (int) $m[4] > 23 || (int) $m[5] > 59 || (int) ($m[6] ?? 0) > 59
        ) {
            return null;
        }

        return sprintf('%s-%s-%s %s:%s:%s', $m[1], $m[2], $m[3], $m[4], $m[5], $m[6] ?? '00');
    }

    /**
     * Motif de refus d'un arrêt, null s'il est valable. Seul un arrêt planifié peut être dans l'avenir, et
     * il a toujours une fin prévue.
     */
    public static function outageRefusal(?int $start, ?int $end, bool $planned, int $now): ?string
    {
        return match (true) {
            $start === null                                    => self::REFUSED_START,
            $planned && $end === null                          => self::REFUSED_PLANNED_END,
            $end !== null && $end <= $start                    => self::REFUSED_ORDER,
            !$planned && ($start > $now || ($end ?? 0) > $now) => self::REFUSED_FUTURE,
            ($end ?? $now) - $start > self::MAX_OUTAGE         => self::REFUSED_TOO_LONG,
            default                                            => null,
        };
    }

    /**
     * Mois dont le calcul change quand un arrêt est ajouté (avant : null), modifié ou supprimé (après :
     * null). Prolonger un arrêt en cours au mois suivant ne touche pas les mois déjà passés.
     *
     * @param Outage|null $before
     * @param Outage|null $after
     * @return list<string>
     */
    public static function affectedMonths(?array $before, ?array $after, int $now, DateTimeZone $zone): array
    {
        $known = array_values(array_filter([$before, $after], static fn (?array $o): bool => $o !== null));
        if ($known === []) {
            return [];
        }
        $first = min(array_column($known, 'start'));
        $last = max(array_map(static fn (array $o): int => $o['end'] ?? max($now, $o['start']), $known));
        $months = [];
        $month = self::monthOf($first, $zone);
        do {
            [$from, $to] = self::bounds($month, $zone);
            if (self::part($before, $from, $to, $now) !== self::part($after, $from, $to, $now)) {
                $months[] = $month;
            }
            $month = self::monthOf($to, $zone);
        } while ($to < $last);

        return $months;
    }

    /**
     * Partie d'un arrêt dans la période.
     *
     * @param Outage|null $outage
     * @return array{0: int, 1: int, 2: bool}|null
     */
    private static function part(?array $outage, int $from, int $to, int $now): ?array
    {
        if ($outage === null) {
            return null;
        }
        $start = max($from, $outage['start']);
        $end = min($to, $outage['end'] ?? max($now, $outage['start']));

        return $end > $start ? [$start, $end, $outage['planned']] : null;
    }
}
