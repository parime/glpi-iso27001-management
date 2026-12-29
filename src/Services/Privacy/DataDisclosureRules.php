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

namespace GlpiPlugin\Grcmanager\Services\Privacy;

/**
 * Issue #1899 : règles d'une communication de données personnelles à un tiers ou à une autorité
 * (ISO/IEC 27701, tables A.1 et A.2 de l'annexe A).
 *
 * Elles contrôlent seulement que la fiche est complète et cohérente : aucune ne dit si la communication
 * est licite, la décision et son motif sont toujours saisis par une personne.
 *
 * Logique pure (ni $DB ni __()), testée directement.
 */
final class DataDisclosureRules
{
    public const RECIPIENT_SUPPLIER = 'supplier';
    public const RECIPIENT_AUTHORITY = 'authority';
    public const RECIPIENT_OTHER = 'other';
    public const RECIPIENT_TYPES = [self::RECIPIENT_SUPPLIER, self::RECIPIENT_AUTHORITY, self::RECIPIENT_OTHER];

    /** Vide = fondement pas encore déterminé. */
    public const GROUNDS = ['legal_obligation', 'binding_request', 'contract', 'consent', 'other'];

    public const DECISIONS = ['pending', 'approved', 'partial', 'refused'];

    public const SUBJECTS_DECISIONS = ['pending', 'informed', 'not_informed'];

    /** Client pour le compte duquel les données sont traitées (organisme sous-traitant). */
    public const CUSTOMER_DECISIONS = ['not_applicable', 'pending', 'informed', 'not_informed'];

    public const DEFAULT_DECISION = 'pending';
    public const DEFAULT_CUSTOMER_DECISION = 'not_applicable';

    public const STATE_PENDING = 'pending';
    public const STATE_TO_DISCLOSE = 'to_disclose';
    public const STATE_DISCLOSED = 'disclosed';
    public const STATE_REFUSED = 'refused';

    // Saisies refusées.
    public const PROBLEM_NO_RECIPIENT = 'no_recipient';
    public const PROBLEM_NO_VALIDATOR = 'no_validator';
    public const PROBLEM_NO_DECISION_DATE = 'no_decision_date';
    public const PROBLEM_NO_DECISION_REASON = 'no_decision_reason';
    public const PROBLEM_REFUSED_BUT_DISCLOSED = 'refused_but_disclosed';
    public const PROBLEM_DISCLOSED_BEFORE_REQUEST = 'disclosed_before_request';
    public const PROBLEM_NO_SUBJECTS_DATE = 'no_subjects_date';
    public const PROBLEM_NO_SUBJECTS_REASON = 'no_subjects_reason';
    public const PROBLEM_NO_CUSTOMER_DATE = 'no_customer_date';
    public const PROBLEM_NO_CUSTOMER_REASON = 'no_customer_reason';

    // Points d'attention, affichés sans bloquer l'enregistrement.
    public const CHECK_NO_GROUND = 'no_ground';
    public const CHECK_NO_ACTIVITY = 'no_activity';
    public const CHECK_NO_DATA = 'no_data';
    public const CHECK_WITHOUT_DECISION = 'without_decision';
    public const CHECK_BEFORE_DECISION = 'before_decision';
    public const CHECK_SUBJECTS_PENDING = 'subjects_pending';
    public const CHECK_CUSTOMER_PENDING = 'customer_pending';

    /** Conservation en années ; 0 : aucune durée réglée, rien n'est signalé. */
    public const DEFAULT_RETENTION_YEARS = 0;
    public const MAX_RETENTION_YEARS = 50;

    public static function normalizeRecipientType(mixed $value): string
    {
        return self::oneOf($value, self::RECIPIENT_TYPES, self::RECIPIENT_OTHER);
    }

    public static function normalizeGround(mixed $value): string
    {
        return self::oneOf($value, self::GROUNDS, '');
    }

    public static function normalizeDecision(mixed $value): string
    {
        return self::oneOf($value, self::DECISIONS, self::DEFAULT_DECISION);
    }

    public static function normalizeSubjectsDecision(mixed $value): string
    {
        return self::oneOf($value, self::SUBJECTS_DECISIONS, self::DEFAULT_DECISION);
    }

    public static function normalizeCustomerDecision(mixed $value): string
    {
        return self::oneOf($value, self::CUSTOMER_DECISIONS, self::DEFAULT_CUSTOMER_DECISION);
    }

    public static function normalizeRetention(mixed $value): int
    {
        return is_numeric($value)
            ? max(0, min(self::MAX_RETENTION_YEARS, (int) $value)) : self::DEFAULT_RETENTION_YEARS;
    }

    /**
     * Saisies qui empêchent l'enregistrement.
     *
     * @param array<string, mixed> $fields
     * @return list<string>
     */
    public static function problems(array $fields): array
    {
        $problems = [];
        $decision = self::normalizeDecision($fields['decision'] ?? null);
        $disclosed = self::date($fields, 'date_disclosed');
        $requested = self::date($fields, 'date_requested');
        if (self::blank($fields, 'recipient_name')) {
            $problems[] = self::PROBLEM_NO_RECIPIENT;
        }
        if ($decision !== 'pending') {
            if ((int) ($fields['users_id_validator'] ?? 0) <= 0) {
                $problems[] = self::PROBLEM_NO_VALIDATOR;
            }
            if (self::date($fields, 'decision_date') === null) {
                $problems[] = self::PROBLEM_NO_DECISION_DATE;
            }
            if ($decision !== 'approved' && self::blank($fields, 'decision_reason')) {
                $problems[] = self::PROBLEM_NO_DECISION_REASON;
            }
        }
        if ($decision === 'refused' && $disclosed !== null) {
            $problems[] = self::PROBLEM_REFUSED_BUT_DISCLOSED;
        }
        if ($disclosed !== null && $requested !== null && $disclosed < $requested) {
            $problems[] = self::PROBLEM_DISCLOSED_BEFORE_REQUEST;
        }

        return array_merge(
            $problems,
            self::informationProblems(
                $fields,
                self::normalizeSubjectsDecision($fields['subjects_decision'] ?? null),
                ['date_subjects_informed', self::PROBLEM_NO_SUBJECTS_DATE],
                ['subjects_reason', self::PROBLEM_NO_SUBJECTS_REASON]
            ),
            self::informationProblems(
                $fields,
                self::normalizeCustomerDecision($fields['customer_decision'] ?? null),
                ['date_customer_informed', self::PROBLEM_NO_CUSTOMER_DATE],
                ['customer_reason', self::PROBLEM_NO_CUSTOMER_REASON]
            )
        );
    }

    /**
     * Une information faite a sa date, une information écartée a son motif.
     *
     * @param array<string, mixed> $fields
     * @param array{0: string, 1: string} $date   champ de la date, problème s'il est vide
     * @param array{0: string, 1: string} $reason champ du motif, problème s'il est vide
     * @return list<string>
     */
    private static function informationProblems(array $fields, string $decision, array $date, array $reason): array
    {
        if ($decision === 'informed' && self::date($fields, $date[0]) === null) {
            return [$date[1]];
        }

        return $decision === 'not_informed' && self::blank($fields, $reason[0]) ? [$reason[1]] : [];
    }

    /**
     * Points d'attention (la fiche reste enregistrable).
     *
     * @param array<string, mixed> $fields
     * @return list<string>
     */
    public static function checks(array $fields, bool $hasActivity): array
    {
        $checks = [];
        $state = self::state($fields);
        $decision = self::normalizeDecision($fields['decision'] ?? null);
        $disclosed = self::date($fields, 'date_disclosed');
        $decided = self::date($fields, 'decision_date');
        if (self::normalizeGround($fields['legal_ground'] ?? null) === '') {
            $checks[] = self::CHECK_NO_GROUND;
        }
        if (!$hasActivity) {
            $checks[] = self::CHECK_NO_ACTIVITY;
        }
        $categories = ProcessingActivityRules::decodeList(
            $fields['data_categories'] ?? '',
            ProcessingActivityRules::DATA_CATEGORIES
        );
        if ($categories === [] && self::blank($fields, 'data_details')) {
            $checks[] = self::CHECK_NO_DATA;
        }
        if ($disclosed !== null && $decision === 'pending') {
            $checks[] = self::CHECK_WITHOUT_DECISION;
        } elseif ($disclosed !== null && $decided !== null && $disclosed < $decided) {
            $checks[] = self::CHECK_BEFORE_DECISION;
        }
        // Une demande refusée n'a transmis aucune donnée : pas d'information attendue.
        if ($state === self::STATE_DISCLOSED && self::isSubjectsPending($fields)) {
            $checks[] = self::CHECK_SUBJECTS_PENDING;
        }
        if (
            $state !== self::STATE_REFUSED
            && self::normalizeCustomerDecision($fields['customer_decision'] ?? null) === 'pending'
        ) {
            $checks[] = self::CHECK_CUSTOMER_PENDING;
        }

        return $checks;
    }

    /** @param array<string, mixed> $fields */
    private static function isSubjectsPending(array $fields): bool
    {
        return self::normalizeSubjectsDecision($fields['subjects_decision'] ?? null) === 'pending';
    }

    /** @param array<string, mixed> $fields */
    public static function state(array $fields): string
    {
        $decision = self::normalizeDecision($fields['decision'] ?? null);

        return match (true) {
            $decision === 'refused'                          => self::STATE_REFUSED,
            self::date($fields, 'date_disclosed') !== null   => self::STATE_DISCLOSED,
            $decision === 'pending'                          => self::STATE_PENDING,
            default                                          => self::STATE_TO_DISCLOSE,
        };
    }

    /**
     * Fiche dont la durée de conservation est passée, comptée depuis la communication ou, si rien n'a été
     * communiqué, depuis le refus. Une fiche en cours n'est jamais signalée.
     *
     * @param array<string, mixed> $fields
     */
    public static function isExpired(array $fields, int $years, string $today): bool
    {
        $reference = match (self::state($fields)) {
            self::STATE_DISCLOSED => self::date($fields, 'date_disclosed'),
            self::STATE_REFUSED   => self::date($fields, 'decision_date'),
            default               => null,
        };
        $years = self::normalizeRetention($years);

        return $years > 0 && $reference !== null
            && date('Y-m-d', (int) strtotime($reference . ' +' . $years . ' years')) < $today;
    }

    /**
     * Compteurs de la preuve affichée sur la mesure.
     *
     * @param iterable<array<string, mixed>> $rows
     * @return array{total: int, disclosed: int, pending: int, to_inform: int}
     */
    public static function summary(iterable $rows): array
    {
        $summary = ['total' => 0, 'disclosed' => 0, 'pending' => 0, 'to_inform' => 0];
        foreach ($rows as $row) {
            $state = self::state($row);
            $checks = self::checks($row, true);
            $summary['total']++;
            $summary['disclosed'] += $state === self::STATE_DISCLOSED ? 1 : 0;
            $summary['pending'] += self::normalizeDecision($row['decision'] ?? null) === 'pending' ? 1 : 0;
            $summary['to_inform'] += array_intersect(
                [self::CHECK_SUBJECTS_PENDING, self::CHECK_CUSTOMER_PENDING],
                $checks
            ) !== [] ? 1 : 0;
        }

        return $summary;
    }

    /** @param array<string, mixed> $fields */
    private static function date(array $fields, string $key): ?string
    {
        return DataBreachRules::normalizeDate($fields[$key] ?? null);
    }

    /** @param array<string, mixed> $fields */
    private static function blank(array $fields, string $key): bool
    {
        return DataBreachRules::isBlank($fields[$key] ?? null);
    }

    /** @param list<string> $allowed */
    private static function oneOf(mixed $value, array $allowed, string $default): string
    {
        $value = is_scalar($value) ? (string) $value : '';

        return in_array($value, $allowed, true) ? $value : $default;
    }
}
