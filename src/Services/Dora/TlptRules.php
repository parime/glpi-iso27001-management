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

/**
 * Issue #1893 : règles du cycle des tests de pénétration fondés sur la menace (TLPT), sans accès à la
 * base. Sources officielles :
 * - règlement (UE) 2022/2554 (DORA), https://eur-lex.europa.eu/eli/reg/2022/2554/oj : article 26,
 *   paragraphe 1 (tous les trois ans au moins pour les entités désignées, fréquence que l'autorité
 *   compétente peut réduire ou augmenter), paragraphe 7 (attestation), paragraphe 8 (testeurs externes
 *   tous les trois tests), article 27, paragraphe 2, point c) (renseignement sur la menace externe) ;
 * - règlement délégué (UE) 2025/1190 (normes techniques sur les TLPT),
 *   https://eur-lex.europa.eu/eli/reg_del/2025/1190/oj : phases (articles 9 à 13) et délais (MILESTONES).
 *
 * Le règlement ne dit pas de quelle date partent les trois ans : le plugin compte depuis la fin de la
 * phase active de l'équipe rouge, la plus prudente (le test a eu lieu, l'attestation vient après).
 */
final class TlptRules
{
    public const PHASE_PREPARATION = 'preparation';
    public const PHASE_INTELLIGENCE = 'threat_intelligence';
    public const PHASE_RED_TEAM = 'red_team';
    public const PHASE_CLOSURE = 'closure';
    public const PHASE_REMEDIATION = 'remediation';
    public const PHASE_ATTESTED = 'attested';

    public const PHASES = [
        self::PHASE_PREPARATION, self::PHASE_INTELLIGENCE, self::PHASE_RED_TEAM, self::PHASE_CLOSURE,
        self::PHASE_REMEDIATION, self::PHASE_ATTESTED,
    ];

    /** Phases après la fin de la phase active : le test a eu lieu. */
    public const TESTED_PHASES = [self::PHASE_CLOSURE, self::PHASE_REMEDIATION, self::PHASE_ATTESTED];

    /**
     * Jalons à délai réglementaire : champ de la date de réalisation => [date de départ, délai en mois, délai en
     * semaines, article du règlement délégué (UE) 2025/1190].
     */
    public const MILESTONES = [
        'charter_date'     => ['notification_date', 3, 0, '9(2)'],
        'scope_date'       => ['notification_date', 6, 0, '9(6)'],
        'red_report_date'  => ['red_end_date', 0, 4, '12(2)'],
        'blue_report_date' => ['red_end_date', 0, 10, '12(4)'],
        'replay_date'      => ['red_end_date', 0, 10, '12(5)'],
        'summary_date'     => ['closure_notice_date', 0, 8, '12(7)'],
        'plan_date'        => ['closure_notice_date', 0, 8, '13(1)'],
    ];

    /** Dates saisies, jalons compris. */
    public const DATE_FIELDS = [
        'notification_date', 'charter_date', 'scope_date', 'red_start_date', 'red_end_date', 'red_report_date',
        'blue_report_date', 'replay_date', 'closure_notice_date', 'summary_date', 'plan_date', 'attestation_date',
    ];

    /** Durée minimale de la phase active de l'équipe rouge (article 11, paragraphe 5). */
    public const MIN_RED_WEEKS = 12;

    /** Tests consécutifs avec des testeurs internes, au plus (article 26, paragraphe 8, de DORA). */
    public const MAX_INTERNAL_IN_A_ROW = 2;

    public const DEFAULT_MONTHS = 36;
    public const MAX_MONTHS = 120;
    public const DEFAULT_ALERT_DAYS = 180;
    public const MAX_ALERT_DAYS = 730;

    /** Relance tant que l'échéance n'est pas traitée. */
    public const REPEAT_DAYS = 30;

    public const STATUS_NONE = 'none';
    public const STATUS_OK = 'ok';
    public const STATUS_SOON = 'soon';
    public const STATUS_OVERDUE = 'overdue';

    public const ERROR_RED_ORDER = 'red_order';
    public const ERROR_RED_END_MISSING = 'red_end_missing';
    public const ERROR_RED_END_FUTURE = 'red_end_future';
    public const ERROR_ATTESTATION_MISSING = 'attestation_missing';
    public const ERROR_ATTESTATION_DATE = 'attestation_date';

    public const WARNING_RED_SHORT = 'red_short';
    public const WARNING_INTELLIGENCE_MISSING = 'intelligence_missing';
    public const WARNING_FUNCTIONS_MISSING = 'functions_missing';
    public const WARNING_EXTERNAL_NEEDED = 'external_needed';

    public static function phase(mixed $value): string
    {
        return is_string($value) && in_array($value, self::PHASES, true) ? $value : self::PHASE_PREPARATION;
    }

    public static function isTested(string $phase): bool
    {
        return in_array($phase, self::TESTED_PHASES, true);
    }

    /** Fréquence en mois ; vide ou illisible : $default. */
    public static function months(mixed $value, int $default = self::DEFAULT_MONTHS): int
    {
        return is_numeric($value) && (int) $value > 0 ? min(self::MAX_MONTHS, (int) $value) : $default;
    }

    public static function alertDays(mixed $value): int
    {
        return is_numeric($value) && (int) $value > 0
            ? min(self::MAX_ALERT_DAYS, (int) $value) : self::DEFAULT_ALERT_DAYS;
    }

    /**
     * Erreur de saisie, ou chaîne vide.
     *
     * @param array<string, mixed> $fields
     */
    public static function error(array $fields, string $today): string
    {
        $phase = self::phase($fields['phase'] ?? '');
        $start = RegisterRules::date($fields['red_start_date'] ?? null);
        $end = RegisterRules::date($fields['red_end_date'] ?? null);
        $attestation = RegisterRules::date($fields['attestation_date'] ?? null);

        return match (true) {
            $start !== null && $end !== null && $end < $start           => self::ERROR_RED_ORDER,
            self::isTested($phase) && $end === null                     => self::ERROR_RED_END_MISSING,
            self::isTested($phase) && $end > $today                     => self::ERROR_RED_END_FUTURE,
            $phase === self::PHASE_ATTESTED && $attestation === null    => self::ERROR_ATTESTATION_MISSING,
            $attestation !== null && ($attestation > $today || $end === null || $attestation < $end)
                                                                        => self::ERROR_ATTESTATION_DATE,
            default                                                     => '',
        };
    }

    /**
     * Échéance du TLPT suivant : fin de la phase active + fréquence ; null tant que le test n'a pas eu lieu.
     *
     * @param array<string, mixed> $fields
     */
    public static function nextDue(array $fields): ?string
    {
        $end = RegisterRules::date($fields['red_end_date'] ?? null);
        if ($end === null || !self::isTested(self::phase($fields['phase'] ?? ''))) {
            return null;
        }

        return ResilienceTestRules::addMonths($end, self::months($fields['frequency_months'] ?? null));
    }

    public static function status(?string $due, string $today, int $alertDays): string
    {
        return match (true) {
            $due === null                                                          => self::STATUS_NONE,
            $due < $today                                                          => self::STATUS_OVERDUE,
            $due <= ResilienceTestRules::shift($today, sprintf('+%d days', $alertDays)) => self::STATUS_SOON,
            default                                                                => self::STATUS_OK,
        };
    }

    /**
     * Cycle d'une entité financière : dernier TLPT réalisé et TLPT en cours, parmi ses fiches.
     *
     * @param list<array<string, mixed>> $rows
     * @return array{last: ?array<string, mixed>, ongoing: ?array<string, mixed>}
     */
    public static function cycle(array $rows): array
    {
        $last = null;
        $ongoing = null;
        foreach ($rows as $row) {
            if (!self::isTested(self::phase($row['phase'] ?? ''))) {
                $ongoing = $ongoing === null || (int) $row['id'] > (int) $ongoing['id'] ? $row : $ongoing;
            } elseif ($last === null || (string) $row['red_end_date'] > (string) $last['red_end_date']) {
                $last = $row;
            }
        }

        return ['last' => $last, 'ongoing' => $ongoing];
    }

    /** Alerte à envoyer : statut nouveau, ou relance après REPEAT_DAYS jours. */
    public static function shouldAlert(string $status, string $lastStatus, ?string $lastDate, string $today): bool
    {
        if (!in_array($status, [self::STATUS_SOON, self::STATUS_OVERDUE], true)) {
            return false;
        }

        return $status !== $lastStatus || $lastDate === null || $lastDate === ''
            || ResilienceTestRules::shift($lastDate, '+' . self::REPEAT_DAYS . ' days') <= $today;
    }

    /**
     * Jalons à délai réglementaire : échéance calculée, date de réalisation, en retard ou non.
     *
     * @param array<string, mixed> $fields
     * @return array<string, array{due: ?string, done: ?string, late: bool, article: string}>
     */
    public static function milestones(array $fields, string $today): array
    {
        $milestones = [];
        foreach (self::MILESTONES as $field => [$from, $months, $weeks, $article]) {
            $start = RegisterRules::date($fields[$from] ?? null);
            $due = $start === null ? null : ResilienceTestRules::shift(
                ResilienceTestRules::addMonths($start, $months),
                sprintf('+%d weeks', $weeks)
            );
            $done = RegisterRules::date($fields[$field] ?? null);
            $milestones[$field] = [
                'due'     => $due,
                'done'    => $done,
                'late'    => $due !== null && ($done ?? $today) > $due,
                'article' => $article,
            ];
        }

        return $milestones;
    }

    /**
     * Points à vérifier d'une fiche, jamais bloquants.
     *
     * @param array<string, mixed> $fields
     * @param int $functions fonctions liées
     * @param int $internalBefore TLPT consécutifs menés juste avant par des testeurs internes
     * @return list<string>
     */
    public static function warnings(array $fields, int $functions, int $internalBefore): array
    {
        $warnings = [];
        $start = RegisterRules::date($fields['red_start_date'] ?? null);
        $end = RegisterRules::date($fields['red_end_date'] ?? null);
        if (
            $start !== null && $end !== null
            && $end < ResilienceTestRules::shift($start, '+' . self::MIN_RED_WEEKS . ' weeks')
        ) {
            $warnings[] = self::WARNING_RED_SHORT;
        }
        if ($functions === 0) {
            $warnings[] = self::WARNING_FUNCTIONS_MISSING;
        }
        if (
            (int) ($fields['suppliers_id_intelligence'] ?? 0) === 0
            && self::phase($fields['phase'] ?? '') !== self::PHASE_PREPARATION
        ) {
            $warnings[] = self::WARNING_INTELLIGENCE_MISSING;
        }
        if (
            ($fields['tester'] ?? '') === ResilienceTestRules::INTERNAL
            && $internalBefore >= self::MAX_INTERNAL_IN_A_ROW
        ) {
            $warnings[] = self::WARNING_EXTERNAL_NEEDED;
        }

        return $warnings;
    }

    /**
     * Nombre de TLPT consécutifs menés par des testeurs internes juste avant celui-ci.
     *
     * @param list<string> $testers testeurs des TLPT précédents, du plus récent au plus ancien
     */
    public static function internalInARow(array $testers): int
    {
        $count = 0;
        foreach ($testers as $tester) {
            if ($tester !== ResilienceTestRules::INTERNAL) {
                break;
            }
            $count++;
        }

        return $count;
    }

    /** @return array{color: string, icon: string} */
    public static function statusStyle(string $status): array
    {
        return match ($status) {
            self::STATUS_OVERDUE => ['color' => 'red', 'icon' => 'ti-calendar-exclamation'],
            self::STATUS_SOON    => ['color' => 'orange', 'icon' => 'ti-calendar-due'],
            self::STATUS_OK      => ['color' => 'green', 'icon' => 'ti-calendar-check'],
            default              => ['color' => 'secondary', 'icon' => 'ti-calendar-question'],
        };
    }
}
