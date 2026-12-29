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
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceRecurrenceRules as Recurrence;

/**
 * Issue #1900 : plan de capacité d'un service. Logique pure, sans GLPI.
 *
 * - Utilisation = dernière valeur utilisée / capacité disponible ; sans mesure récente, elle est inconnue.
 * - Prévision : droite des moindres carrés sur les mesures des douze derniers mois, prolongée jusqu'à la
 *   capacité disponible. Il faut au moins MIN_POINTS mesures étalées sur MIN_DAYS jours ; sinon aucune
 *   date n'est avancée.
 */
final class ServiceCapacityRules
{
    public const KINDS = ['people', 'compute', 'storage', 'network', 'licenses', 'budget', 'other'];

    public const STATE_UNKNOWN = 'unknown';
    public const STATE_OUTDATED = 'outdated';
    public const STATE_OK = 'ok';
    public const STATE_THRESHOLD = 'threshold';
    public const STATE_FULL = 'full';

    public const FORECAST_NOT_ENOUGH = 'not_enough';
    public const FORECAST_STABLE = 'stable';
    public const FORECAST_FAR = 'far';
    public const FORECAST_DATE = 'date';
    public const FORECAST_REACHED = 'reached';

    public const MIN_POINTS = 3;
    public const MIN_DAYS = 30;
    /** Une saturation prévue au-delà de cinq ans n'est pas datée. */
    public const MAX_DAYS = 1826;

    public static function kind(mixed $raw): string
    {
        return is_string($raw) && in_array($raw, self::KINDS, true) ? $raw : 'other';
    }

    /** Quantité saisie (« 12,5 »), null si ce n'est pas un nombre positif ou nul. */
    public static function amount(mixed $raw): ?float
    {
        if (!is_scalar($raw)) {
            return null;
        }
        $text = str_replace([' ', "\u{a0}", "\u{202f}", ','], ['', '', '', '.'], trim((string) $raw));
        if (preg_match('/^\d{1,9}(?:\.\d{1,6})?$/', $text) !== 1) {
            return null;
        }

        return round((float) $text, 3);
    }

    /** Jour « AAAA-MM-JJ » valable, null sinon. */
    public static function day(mixed $raw): ?string
    {
        if (!is_string($raw) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) !== 1 || (int) $m[1] < 2000) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $raw : null;
    }

    /** Utilisation en %, arrondie vers le bas à une décimale ; null sans capacité. */
    public static function usage(float $used, float $capacity): ?float
    {
        return $capacity <= 0 ? null : floor(round(1000 * $used / $capacity, 6)) / 10;
    }

    /**
     * @param float|null $used dernière valeur utilisée, null sans mesure
     */
    public static function state(
        ?float $used,
        float $capacity,
        int $threshold,
        ?string $date,
        string $today,
        int $maxAgeMonths
    ): string {
        return match (true) {
            $used === null || $date === null || $capacity <= 0  => self::STATE_UNKNOWN,
            $date < Recurrence::addMonths($today, -$maxAgeMonths)     => self::STATE_OUTDATED,
            $used >= $capacity                                  => self::STATE_FULL,
            100 * $used >= $threshold * $capacity               => self::STATE_THRESHOLD,
            default                                             => self::STATE_OK,
        };
    }

    public static function isAlert(string $state): bool
    {
        return in_array($state, [self::STATE_THRESHOLD, self::STATE_FULL], true);
    }

    /**
     * Date estimée où la capacité est atteinte.
     *
     * @param list<array{date: string, used: float}> $points une mesure par jour au plus
     * @return array{status: string, date: string|null}
     */
    public static function forecast(array $points, float $capacity, string $today): array
    {
        $since = Recurrence::addMonths($today, -12);
        $points = array_values(array_filter(
            $points,
            static fn (array $p): bool => $p['date'] >= $since && $p['date'] <= $today
        ));
        usort($points, static fn (array $a, array $b): int => $a['date'] <=> $b['date']);
        $none = static fn (string $status): array => ['status' => $status, 'date' => null];
        $count = count($points);
        if ($capacity <= 0 || $count === 0) {
            return $none(self::FORECAST_NOT_ENOUGH);
        }
        if ($points[$count - 1]['used'] >= $capacity) {
            return $none(self::FORECAST_REACHED);
        }
        $origin = new DateTimeImmutable($points[0]['date']);
        $days = array_map(
            static fn (array $p): int => (int) $origin->diff(new DateTimeImmutable($p['date']))->days,
            $points
        );
        if ($count < self::MIN_POINTS || $days[$count - 1] < self::MIN_DAYS) {
            return $none(self::FORECAST_NOT_ENOUGH);
        }
        $meanDay = array_sum($days) / $count;
        $meanUsed = array_sum(array_column($points, 'used')) / $count;
        $covariance = 0.0;
        $variance = 0.0;
        foreach ($points as $i => $point) {
            $covariance += ($days[$i] - $meanDay) * ($point['used'] - $meanUsed);
            $variance += ($days[$i] - $meanDay) ** 2;
        }
        $slope = $variance > 0 ? $covariance / $variance : 0.0;
        // Variation négligeable (moins d'un millième de la capacité par an) : stable.
        if ($slope * 365 < $capacity / 1000) {
            return $none(self::FORECAST_STABLE);
        }
        $elapsed = (int) $origin->diff(new DateTimeImmutable($today))->days;
        $day = (int) ceil(round($meanDay + ($capacity - $meanUsed) / $slope, 6));
        if ($day - $elapsed > self::MAX_DAYS) {
            return $none(self::FORECAST_FAR);
        }

        // La droite peut croiser la capacité avant aujourd'hui alors que la dernière mesure est dessous.
        return [
            'status' => self::FORECAST_DATE,
            'date'   => $origin->modify('+' . max($day, $elapsed) . ' days')->format('Y-m-d'),
        ];
    }

    /** Une ressource demande-t-elle une action ? Seuil atteint, ou saturation prévue avant l'horizon. */
    public static function needsAction(string $state, ?string $forecast, string $today, int $horizonMonths): bool
    {
        return self::isAlert($state)
            || ($forecast !== null && $forecast <= Recurrence::addMonths($today, $horizonMonths));
    }

    /** Prochaine revue du plan, null s'il n'a jamais été revu. */
    public static function nextReview(?string $last, int $months): ?string
    {
        return $last === null || $last === '' ? null : Recurrence::addMonths(substr($last, 0, 10), $months);
    }
}
