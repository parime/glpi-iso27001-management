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

use GlpiPlugin\Grcmanager\Services\ApprovedApplication\ApprovedApplicationRules;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalIndicatorRules;

/**
 * Issue #1901 : règles des accords, rapports et revues de service (périodes, échéances, entités
 * comptées, respect d'un engagement). Logique pure, sans GLPI.
 *
 * Une donnée manquante ne vaut jamais « respecté » : un engagement n'est respecté (ou manqué) que si le
 * résultat reste le même quel que soit le sort des tickets dont on ne connaît pas l'issue.
 */
final class ServiceAgreementRules
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_ENDED = 'ended';
    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_ACTIVE, self::STATUS_ENDED];

    public const CUSTOMER_ENTITY = 'entity';
    public const CUSTOMER_SUPPLIER = 'supplier';
    public const CUSTOMER_CONTACT = 'contact';
    public const CUSTOMERS = [self::CUSTOMER_ENTITY, self::CUSTOMER_SUPPLIER, self::CUSTOMER_CONTACT];

    public const REPORT_DRAFT = 'draft';
    public const REPORT_ISSUED = 'issued';

    public const REVIEW_PLANNED = 'planned';
    public const REVIEW_CLOSED = 'closed';

    /** Respect d'un engagement. */
    public const RESULT_MET = 'met';
    public const RESULT_MISSED = 'missed';
    public const RESULT_UNKNOWN = 'unknown';
    public const RESULT_NO_TARGET = 'no_target';

    public const MAX_MONTHS = 36;

    public const ERROR_PERIOD_MISSING = 'period_missing';
    public const ERROR_PERIOD_ORDER = 'period_order';
    public const ERROR_PERIOD_RUNNING = 'period_running';

    public static function date(mixed $value): ?string
    {
        return EnvironmentalIndicatorRules::date($value);
    }

    /** Fréquence en mois : 0 (non planifié) à MAX_MONTHS. */
    public static function months(mixed $value): int
    {
        return max(0, min(self::MAX_MONTHS, is_numeric($value) ? (int) $value : 0));
    }

    /** Objectif en pour cent, deux décimales, null s'il n'est pas donné ou hors de ]0, 100]. */
    public static function target(mixed $value): ?float
    {
        $raw = str_replace([',', ' ', '%'], ['.', '', ''], is_scalar($value) ? (string) $value : '');
        if (!is_numeric($raw)) {
            return null;
        }
        $rate = round((float) $raw, 2);

        return $rate > 0 && $rate <= 100 ? $rate : null;
    }

    /** Erreur de période, vide si elle est valable ; à l'émission, la période doit être terminée. */
    public static function periodError(?string $start, ?string $end, ?string $issuedOn = null): string
    {
        return match (true) {
            $start === null || $end === null          => self::ERROR_PERIOD_MISSING,
            $end < $start                             => self::ERROR_PERIOD_ORDER,
            $issuedOn !== null && $end >= $issuedOn   => self::ERROR_PERIOD_RUNNING,
            default                                   => '',
        };
    }

    /**
     * Prochaine échéance : dernière date (fin du dernier rapport émis, dernière revue close), sinon
     * début de l'accord, plus la fréquence. Null : rien n'est planifié ou l'accord n'est pas actif.
     */
    public static function nextDate(string $status, ?string $last, ?string $start, int $months): ?string
    {
        $from = $last ?? $start;

        return $status !== self::STATUS_ACTIVE || $from === null || $months <= 0
            ? null
            : ApprovedApplicationRules::addMonths($from, $months);
    }

    /**
     * Période proposée pour un nouveau rapport : à la suite du dernier rapport émis, sinon depuis le
     * début de l'accord ; à défaut, les derniers mois entiers écoulés.
     *
     * @return array{start: string, end: string}
     */
    public static function suggestedPeriod(?string $lastEnd, ?string $agreementStart, int $months, string $today): array
    {
        $months = max(1, $months);
        $start = $lastEnd !== null ? self::shiftDays($lastEnd, 1) : $agreementStart;
        $start ??= (new \DateTimeImmutable(substr($today, 0, 7) . '-01'))
            ->modify('-' . $months . ' months')->format('Y-m-d');

        return [
            'start' => $start,
            'end'   => self::shiftDays(ApprovedApplicationRules::addMonths($start, $months), -1),
        ];
    }

    private static function shiftDays(string $date, int $days): string
    {
        return (new \DateTimeImmutable($date))->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    /**
     * Entités comptées pour un client : la sienne et, sur demande, ses sous-entités, sans celles d'un
     * autre client (sous-entité qui a son propre accord, et tout ce qui est dessous).
     *
     * @param list<int> $sons sous-entités de $entity, elle comprise
     * @param array<int, list<int>> $otherCustomers entité d'un autre client => ses sous-entités, elle comprise
     * @return array{entities: list<int>, excluded: int}
     */
    public static function perimeter(int $entity, bool $withChildren, array $sons, array $otherCustomers): array
    {
        if (!$withChildren) {
            return ['entities' => [$entity], 'excluded' => 0];
        }
        $others = [];
        foreach ($otherCustomers as $other => $otherSons) {
            // Un client placé au-dessus de celui-ci ne lui retire rien.
            if ($other !== $entity && in_array($other, $sons, true)) {
                $others = array_merge($others, [$other], $otherSons);
            }
        }
        $all = array_values(array_unique(array_merge([$entity], $sons)));
        $kept = array_values(array_diff($all, array_diff($others, [$entity])));

        return ['entities' => $kept, 'excluded' => count($all) - count($kept)];
    }

    /** Part des tickets dans le délai, arrondie vers le bas (jamais vers l'objectif) ; null sans mesure. */
    public static function rate(int $met, int $missed): ?float
    {
        $measured = $met + $missed;

        return $measured <= 0 ? null : floor(1000 * $met / $measured) / 10;
    }

    /**
     * Respect de l'engagement. $unknown : tickets dont on ne sait pas s'ils ont respecté le délai ; le
     * résultat n'est donné que s'il ne dépend pas d'eux.
     */
    public static function result(int $met, int $missed, int $unknown, ?float $target): string
    {
        if ($target === null) {
            return self::RESULT_NO_TARGET;
        }
        if ($met + $missed <= 0) {
            return self::RESULT_UNKNOWN;
        }
        $needed = $target * ($met + $missed + $unknown) / 100;

        return match (true) {
            $met >= $needed - 0.000001           => self::RESULT_MET,
            $met + $unknown < $needed - 0.000001 => self::RESULT_MISSED,
            default                              => self::RESULT_UNKNOWN,
        };
    }

    /** @return array{color: string, icon: string} badge d'un respect d'engagement */
    public static function resultStyle(string $result): array
    {
        return match ($result) {
            self::RESULT_MET    => ['color' => 'success', 'icon' => 'ti-circle-check'],
            self::RESULT_MISSED => ['color' => 'danger', 'icon' => 'ti-circle-x'],
            default             => ['color' => 'secondary', 'icon' => 'ti-help'],
        };
    }

    /** @return array{color: string, icon: string} badge d'un statut (accord, rapport ou revue) */
    public static function statusStyle(string $status): array
    {
        return match ($status) {
            self::STATUS_ACTIVE                       => ['color' => 'success', 'icon' => 'ti-circle-check'],
            self::REPORT_ISSUED, self::REVIEW_CLOSED => ['color' => 'success', 'icon' => 'ti-lock'],
            self::REVIEW_PLANNED                      => ['color' => 'info', 'icon' => 'ti-calendar-event'],
            self::STATUS_ENDED                        => ['color' => 'secondary', 'icon' => 'ti-archive'],
            default                                   => ['color' => 'warning', 'icon' => 'ti-pencil'],
        };
    }
}
