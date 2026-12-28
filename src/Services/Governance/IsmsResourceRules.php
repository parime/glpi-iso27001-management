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

/**
 * Issue #1865 : règles pures des ressources du SMSI (exigence 7.1), sans GLPI.
 *
 * Une « ligne » est le coût et la charge d'une action de traitement ou d'une mesure pour un exercice :
 * - consommé : coût réel saisi, ou coûts déjà enregistrés sur le projet GLPI lié ;
 * - engagé : part du coût prévu, au financement accordé, qui n'est pas encore dépensée ;
 * - demandé : part du coût prévu dont le financement n'est pas accordé (action non financée) ;
 * - restant : budget accordé - consommé - engagé.
 * Une ligne close (action terminée, exercice passé) n'engage et ne demande plus rien.
 */
final class IsmsResourceRules
{
    public const TYPE_ACTION = 'action';
    public const TYPE_CONTROL = 'control';

    /** Colonne decimal(14,2) des montants. */
    public const AMOUNT_MAX = 999999999999.0;
    public const DAYS_MAX = 99999.0;
    public const FTE_MAX = 9999.0;

    public const DEFAULT_WORKING_DAYS = 220;
    public const MIN_WORKING_DAYS = 1;
    public const MAX_WORKING_DAYS = 366;

    public const MIN_YEAR = 2000;
    public const MAX_YEAR = 2100;

    /** Mois de début d'exercice, 1 (janvier) par défaut. */
    public static function normalizeStartMonth(mixed $month): int
    {
        $month = is_numeric($month) ? (int) $month : 1;

        return $month >= 1 && $month <= 12 ? $month : 1;
    }

    /** Jours travaillés par an d'une personne à temps plein. */
    public static function normalizeWorkingDays(mixed $days): int
    {
        if (!is_numeric($days)) {
            return self::DEFAULT_WORKING_DAYS;
        }

        return max(self::MIN_WORKING_DAYS, min(self::MAX_WORKING_DAYS, (int) $days));
    }

    /** Exercice valable, sinon null. */
    public static function normalizeYear(mixed $year): ?int
    {
        $year = is_numeric($year) ? (int) $year : 0;

        return $year >= self::MIN_YEAR && $year <= self::MAX_YEAR ? $year : null;
    }

    /** Exercice (année de son début) qui contient la date AAAA-MM-JJ ; null sans date valable. */
    public static function yearOf(?string $date, int $startMonth): ?int
    {
        if (preg_match('/^(\d{4})-(\d{2})-\d{2}/', (string) $date, $m) !== 1) {
            return null;
        }
        $year = (int) $m[1];

        return self::normalizeYear((int) $m[2] >= $startMonth ? $year : $year - 1);
    }

    /** « 2030 », ou « 2030-2031 » quand l'exercice ne commence pas en janvier. */
    public static function yearLabel(int $year, int $startMonth): string
    {
        return $startMonth === 1 ? (string) $year : $year . '-' . ($year + 1);
    }

    /**
     * Répartit un coût de projet GLPI, lié à plusieurs actions, sans le compter deux fois : à parts
     * égales, les centimes restants allant aux premières.
     *
     * @return list<float> une part par action
     */
    public static function split(float $amount, int $count): array
    {
        if ($count <= 0) {
            return [];
        }
        $cents = (int) round($amount * 100);
        $share = intdiv($cents, $count);
        $rest = $cents - $share * $count;
        $parts = [];
        for ($i = 0; $i < $count; $i++) {
            $extra = $i < abs($rest) ? ($rest <=> 0) : 0;
            $parts[] = ($share + $extra) / 100;
        }

        return $parts;
    }

    /**
     * Montants d'une ligne. « elsewhere » : part déjà dépensée sur un autre exercice (projet GLPI à
     * cheval sur deux ans), qui n'est plus à engager.
     *
     * @param array{planned: ?float, actual: ?float, funded: bool, closed: bool, elsewhere?: float} $line
     * @return array{spent: float, committed: float, requested: float, uncosted: bool, actual_missing: bool}
     */
    public static function amounts(array $line): array
    {
        $spent = $line['actual'] ?? 0.0;
        $left = $line['closed'] ? 0.0 : max(0.0, round(
            ($line['planned'] ?? 0.0) - $spent - ($line['elsewhere'] ?? 0.0),
            2
        ));

        return [
            'spent'          => $spent,
            'committed'      => $line['funded'] ? $left : 0.0,
            'requested'      => $line['funded'] ? 0.0 : $left,
            'uncosted'       => !$line['closed'] && $line['planned'] === null && $line['actual'] === null,
            'actual_missing' => $line['closed'] && $line['planned'] !== null && $line['actual'] === null,
        ];
    }

    /**
     * Total d'un ensemble de lignes.
     *
     * @param iterable<array<string, mixed>> $lines
     * @return array{count: int, planned: float, spent: float, committed: float, requested: float,
     *     effort: float, uncosted: int, unfunded: int, actual_missing: int}
     */
    public static function total(iterable $lines): array
    {
        $total = [
            'count' => 0, 'planned' => 0.0, 'spent' => 0.0, 'committed' => 0.0, 'requested' => 0.0,
            'effort' => 0.0, 'uncosted' => 0, 'unfunded' => 0, 'actual_missing' => 0,
        ];
        foreach ($lines as $line) {
            $amounts = self::amounts([
                'planned' => $line['planned'] ?? null,
                'actual'  => $line['actual'] ?? null,
                'funded'  => (bool) ($line['funded'] ?? false),
                'closed'  => (bool) ($line['closed'] ?? false),
                'elsewhere' => (float) ($line['elsewhere'] ?? 0),
            ]);
            $total['count']++;
            $total['planned'] = round($total['planned'] + (float) ($line['planned'] ?? 0), 2);
            foreach (['spent', 'committed', 'requested'] as $key) {
                $total[$key] = round($total[$key] + $amounts[$key], 2);
            }
            $total['effort'] = round($total['effort'] + (float) ($line['effort'] ?? 0), 2);
            $total['uncosted'] += $amounts['uncosted'] ? 1 : 0;
            $total['actual_missing'] += $amounts['actual_missing'] ? 1 : 0;
            $total['unfunded'] += $amounts['requested'] > 0 ? 1 : 0;
        }

        return $total;
    }

    /**
     * Budget comparé au consommé et à l'engagé ; tout est null sans budget saisi.
     *
     * @return array{remaining: ?float, percent: ?int, overrun: bool, requests_fit: ?bool}
     */
    public static function position(?float $budget, float $spent, float $committed, float $requested): array
    {
        if ($budget === null) {
            return ['remaining' => null, 'percent' => null, 'overrun' => false, 'requests_fit' => null];
        }
        $remaining = round($budget - $spent - $committed, 2);

        return [
            'remaining'    => $remaining,
            'percent'      => $budget > 0 ? (int) round(100 * ($spent + $committed) / $budget) : null,
            'overrun'      => $remaining < 0,
            'requests_fit' => $requested > 0 ? $requested <= $remaining : null,
        ];
    }

    /**
     * Charge prévue comparée aux jours disponibles des effectifs ; null sans effectif saisi.
     *
     * @return array{days: ?float, percent: ?int, overload: bool}
     */
    public static function capacity(?float $internalFte, ?float $contractorFte, float $effort, int $workingDays): array
    {
        if ($internalFte === null && $contractorFte === null) {
            return ['days' => null, 'percent' => null, 'overload' => false];
        }
        $days = round((($internalFte ?? 0.0) + ($contractorFte ?? 0.0)) * $workingDays, 1);

        return [
            'days'     => $days,
            'percent'  => $days > 0 ? (int) round(100 * $effort / $days) : null,
            'overload' => $effort > $days,
        ];
    }

    /**
     * Coût d'un point de score de risque gagné : le plus élevé du prévu et du réel, divisé par la
     * baisse du score. Null si rien n'est chiffré ou si le score ne baisse pas.
     */
    public static function costPerPoint(float $planned, float $spent, ?float $before, ?float $after): ?float
    {
        $cost = max($planned, $spent);
        if ($cost <= 0 || $before === null || $after === null || $before - $after <= 0) {
            return null;
        }

        return round($cost / ($before - $after), 2);
    }
}
