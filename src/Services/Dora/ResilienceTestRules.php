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

namespace GlpiPlugin\Grcmanager\Services\Dora;

use DateTimeImmutable;

/**
 * Issue #1893 : règles du programme de tests de résilience opérationnelle numérique, sans accès à la
 * base. Règlement (UE) 2022/2554 (DORA), https://eur-lex.europa.eu/eli/reg/2022/2554/oj :
 * - article 24, paragraphe 4 : tests menés par des parties indépendantes, internes ou externes ;
 * - article 24, paragraphe 5 : faiblesses classées, priorisées, corrigées, et correction vérifiée ;
 * - article 24, paragraphe 6 : chaque année au moins, des tests appropriés sur tous les systèmes et
 *   applications qui soutiennent une fonction critique ou importante ;
 * - article 25, paragraphe 1 : types de tests, repris dans TYPES ;
 * - article 11, paragraphe 6 : tests de basculement vers les installations de secours (TYPE_SWITCHOVER).
 */
final class ResilienceTestRules
{
    public const TYPE_PENETRATION = 'penetration';
    public const TYPE_SWITCHOVER = 'switchover';
    public const TYPE_OTHER = 'other';

    /** Types de tests, dans l'ordre de l'article 25, paragraphe 1. */
    public const TYPES = [
        'vulnerability', 'open_source', 'network', 'gap_analysis', 'physical', 'questionnaire', 'source_code',
        'scenario', 'compatibility', 'performance', 'end_to_end', self::TYPE_PENETRATION, self::TYPE_SWITCHOVER,
        self::TYPE_OTHER,
    ];

    public const INTERNAL = 'internal';
    public const EXTERNAL = 'external';

    public const RESULT_NONE = '';
    public const RESULT_PASSED = 'passed';
    public const RESULT_FINDINGS = 'findings';
    public const RESULT_FAILED = 'failed';
    public const RESULTS = [self::RESULT_PASSED, self::RESULT_FINDINGS, self::RESULT_FAILED];

    public const STATE_PLANNED = 'planned';
    public const STATE_SOON = 'soon';
    public const STATE_OVERDUE = 'overdue';
    public const STATE_DONE = 'done';

    public const SOON_DAYS = 30;

    public const ERROR_PLANNED_MISSING = 'planned_missing';
    public const ERROR_PERFORMED_FUTURE = 'performed_future';
    public const ERROR_RESULT_WITHOUT_DATE = 'result_without_date';
    public const ERROR_DATE_WITHOUT_RESULT = 'date_without_result';

    public static function type(mixed $value): string
    {
        return is_string($value) && in_array($value, self::TYPES, true) ? $value : self::TYPE_OTHER;
    }

    public static function tester(mixed $value, string $default = self::INTERNAL): string
    {
        return in_array($value, [self::INTERNAL, self::EXTERNAL], true) ? $value : $default;
    }

    public static function result(mixed $value): string
    {
        return is_string($value) && in_array($value, self::RESULTS, true) ? $value : self::RESULT_NONE;
    }

    /** Année d'une date valide, 0 sinon. */
    public static function year(?string $date): int
    {
        return $date === null ? 0 : (int) substr($date, 0, 4);
    }

    /** Année demandée dans l'adresse, bornée ; sinon l'année en cours. */
    public static function requestedYear(mixed $value, string $today): int
    {
        $year = is_numeric($value) ? (int) $value : 0;

        return $year >= 2000 && $year <= 2100 ? $year : self::year($today);
    }

    /**
     * Erreur de saisie, ou chaîne vide.
     *
     * @param array<string, mixed> $fields
     */
    public static function error(array $fields, string $today): string
    {
        $planned = RegisterRules::date($fields['planned_date'] ?? null);
        $performed = RegisterRules::date($fields['performed_date'] ?? null);
        $result = self::result($fields['result'] ?? '');

        return match (true) {
            $planned === null                                         => self::ERROR_PLANNED_MISSING,
            $performed !== null && $performed > $today                => self::ERROR_PERFORMED_FUTURE,
            $performed === null && $result !== self::RESULT_NONE      => self::ERROR_RESULT_WITHOUT_DATE,
            $performed !== null && $result === self::RESULT_NONE      => self::ERROR_DATE_WITHOUT_RESULT,
            default                                                   => '',
        };
    }

    public static function state(?string $planned, ?string $performed, string $today): string
    {
        return match (true) {
            $performed !== null                                          => self::STATE_DONE,
            $planned === null                                            => self::STATE_PLANNED,
            $planned < $today                                            => self::STATE_OVERDUE,
            $planned <= self::shift($today, '+' . self::SOON_DAYS . ' days') => self::STATE_SOON,
            default                                                      => self::STATE_PLANNED,
        };
    }

    /** Taux de réalisation arrondi à l'entier inférieur (100 % seulement si tout est fait), null sans test. */
    public static function completion(int $done, int $total): ?int
    {
        return $total <= 0 ? null : intdiv(100 * min($done, $total), $total);
    }

    /** Même jour un an plus tard ; le 29 février devient le 28. */
    public static function nextYear(string $date): string
    {
        return self::addMonths($date, 12);
    }

    /** Date $months mois plus tard, ramenée au dernier jour du mois s'il est plus court. */
    public static function addMonths(string $date, int $months): string
    {
        $first = (new DateTimeImmutable(substr($date, 0, 8) . '01'))->modify(sprintf('+%d months', $months));

        return $first->format('Y-m-') . sprintf('%02d', min((int) substr($date, 8, 2), (int) $first->format('t')));
    }

    /**
     * Couverture de chaque fonction pour l'année : tests encore prévus au programme de l'année, tests
     * réalisés dans l'année (quelle que soit l'année du programme), dernier test de l'année.
     *
     * @param list<int> $functions
     * @param list<array{id: int, year: int, performed_date: ?string, functions: list<int>}> $tests
     * @return array<int, array{pending: int, done: int, last_id: int, last_date: string}>
     */
    public static function coverage(array $functions, array $tests, int $year): array
    {
        $coverage = array_fill_keys($functions, ['pending' => 0, 'done' => 0, 'last_id' => 0, 'last_date' => '']);
        foreach ($tests as $test) {
            $performed = $test['performed_date'];
            foreach (array_unique($test['functions']) as $function) {
                if (!isset($coverage[$function])) {
                    continue;
                }
                if ($performed === null && $test['year'] === $year) {
                    $coverage[$function]['pending']++;
                } elseif ($performed !== null && self::year($performed) === $year) {
                    $coverage[$function]['done']++;
                    if ($performed >= $coverage[$function]['last_date']) {
                        $coverage[$function]['last_date'] = $performed;
                        $coverage[$function]['last_id'] = $test['id'];
                    }
                }
            }
        }

        return $coverage;
    }

    /** @return array{color: string, icon: string} */
    public static function stateStyle(string $state): array
    {
        return match ($state) {
            self::STATE_DONE    => ['color' => 'green', 'icon' => 'ti-calendar-check'],
            self::STATE_OVERDUE => ['color' => 'red', 'icon' => 'ti-calendar-exclamation'],
            self::STATE_SOON    => ['color' => 'yellow', 'icon' => 'ti-calendar-due'],
            default             => ['color' => 'blue', 'icon' => 'ti-calendar-event'],
        };
    }

    /** @return array{color: string, icon: string} */
    public static function resultStyle(string $result): array
    {
        return match ($result) {
            self::RESULT_PASSED   => ['color' => 'green', 'icon' => 'ti-circle-check'],
            self::RESULT_FINDINGS => ['color' => 'orange', 'icon' => 'ti-alert-circle'],
            self::RESULT_FAILED   => ['color' => 'red', 'icon' => 'ti-circle-x'],
            default               => ['color' => 'secondary', 'icon' => 'ti-minus'],
        };
    }

    /** Date décalée ($modifier de DateTimeImmutable) ; $date est une date AAAA-MM-JJ valide. */
    public static function shift(string $date, string $modifier): string
    {
        return (new DateTimeImmutable($date))->modify($modifier)->format('Y-m-d');
    }
}
