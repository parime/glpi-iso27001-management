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

namespace GlpiPlugin\Grcmanager\Services\Accreditation;

use DateTimeImmutable;

/**
 * Issue #547 : règles du dossier d'homologation de sécurité d'un système d'information (RGS,
 * PSSIE). PHP pur (aucune dépendance à GLPI), testé unitairement.
 *
 * - Cycle du dossier : en préparation, soumis à la décision (dossier PDF figé), puis décision de
 *   l'autorité d'homologation : homologué, autorisation provisoire d'emploi ou refus.
 * - Une décision favorable vaut pour une durée en mois : l'échéance en découle. L'état
 *   « expire bientôt » ou « expiré » est calculé à la lecture, jamais enregistré (aucun statut n'est
 *   modifié automatiquement).
 * - Rappel avant l'échéance : un ticket de renouvellement, une seule fois par échéance.
 */
final class AccreditationRules
{
    public const FRAMEWORK_RGS = 'rgs';
    public const FRAMEWORK_PSSIE = 'pssie';
    public const FRAMEWORK_OTHER = 'other';
    public const FRAMEWORKS = [self::FRAMEWORK_RGS, self::FRAMEWORK_PSSIE, self::FRAMEWORK_OTHER];

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_ACCREDITED = 'accredited';
    public const STATUS_PROVISIONAL = 'provisional';
    public const STATUS_REFUSED = 'refused';
    public const STATUSES = [
        self::STATUS_DRAFT, self::STATUS_SUBMITTED, self::STATUS_ACCREDITED, self::STATUS_PROVISIONAL,
        self::STATUS_REFUSED,
    ];
    /** Décisions possibles de l'autorité. */
    public const DECISIONS = [self::STATUS_ACCREDITED, self::STATUS_PROVISIONAL, self::STATUS_REFUSED];

    /** États calculés (liste, onglet, tableau de bord). */
    public const STATE_DRAFT = 'draft';
    public const STATE_SUBMITTED = 'submitted';
    public const STATE_VALID = 'valid';
    public const STATE_EXPIRING = 'expiring';
    public const STATE_EXPIRED = 'expired';
    public const STATE_REFUSED = 'refused';
    public const STATES = [
        self::STATE_VALID, self::STATE_EXPIRING, self::STATE_EXPIRED, self::STATE_SUBMITTED, self::STATE_DRAFT,
        self::STATE_REFUSED,
    ];

    /** Signature de la décision : par l'autorité dans sa session GLPI, ou décision signée hors de GLPI. */
    public const SIGNATURE_SESSION = 'session';
    public const SIGNATURE_RECORDED = 'recorded';

    public const DEFAULT_VALIDITY_MONTHS = 36;
    public const MAX_VALIDITY_MONTHS = 60;
    /** Une autorisation provisoire d'emploi est courte. */
    public const MAX_PROVISIONAL_MONTHS = 12;
    public const DEFAULT_REMINDER_DAYS = 90;
    public const MAX_REMINDER_DAYS = 365;

    /** Écarts qui empêchent de soumettre le dossier. */
    public const GAP_NO_APPLIANCE = 'no_appliance';
    public const GAP_NO_AUTHORITY = 'no_authority';
    public const GAP_NO_RISK_ANALYSIS = 'no_risk_analysis';
    public const GAP_NO_SCOPE = 'no_scope';

    public static function sanitizeFramework(mixed $value): string
    {
        return is_string($value) && in_array($value, self::FRAMEWORKS, true) ? $value : self::FRAMEWORK_RGS;
    }

    public static function sanitizeStatus(mixed $value): string
    {
        return is_string($value) && in_array($value, self::STATUSES, true) ? $value : self::STATUS_DRAFT;
    }

    /** Durée de validité en mois, bornée ; la décision provisoire a sa propre limite. */
    public static function sanitizeMonths(mixed $value, string $decision = self::STATUS_ACCREDITED): int
    {
        $months = is_numeric($value) ? (int) $value : 0;
        $max = $decision === self::STATUS_PROVISIONAL ? self::MAX_PROVISIONAL_MONTHS : self::MAX_VALIDITY_MONTHS;

        return max(0, min($max, $months));
    }

    public static function sanitizeDefaultMonths(mixed $value): int
    {
        $months = self::sanitizeMonths($value);

        return $months > 0 ? $months : self::DEFAULT_VALIDITY_MONTHS;
    }

    public static function sanitizeReminderDays(mixed $value): int
    {
        if (!is_numeric($value)) {
            return self::DEFAULT_REMINDER_DAYS;
        }

        return max(0, min(self::MAX_REMINDER_DAYS, (int) $value));
    }

    /** Date AAAA-MM-JJ valide, sinon null. */
    public static function sanitizeDate(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
            return null;
        }
        $date = substr($value, 0, 10);
        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return checkdate($month, $day, $year) ? $date : null;
    }

    /**
     * Échéance d'une décision favorable : date de décision plus la durée (fin de mois respectée :
     * 31 janvier + 1 mois = 28 ou 29 février).
     */
    public static function expiryDate(string $decisionDate, int $months): ?string
    {
        $date = self::sanitizeDate($decisionDate);
        if ($date === null || $months <= 0) {
            return null;
        }
        $start = new DateTimeImmutable($date);
        $firstOfTarget = $start->modify('first day of this month')->modify('+' . $months . ' months');
        $day = min((int) $start->format('d'), (int) $firstOfTarget->format('t'));

        return $firstOfTarget->format('Y-m-') . sprintf('%02d', $day);
    }

    /** Date à partir de laquelle le renouvellement est rappelé. */
    public static function reminderDate(string $expiryDate, int $reminderDays): ?string
    {
        $date = self::sanitizeDate($expiryDate);
        if ($date === null) {
            return null;
        }

        return (new DateTimeImmutable($date))->modify('-' . max(0, $reminderDays) . ' days')->format('Y-m-d');
    }

    /** Une décision favorable (homologation ou autorisation provisoire) a une échéance. */
    public static function isFavourable(string $status): bool
    {
        return $status === self::STATUS_ACCREDITED || $status === self::STATUS_PROVISIONAL;
    }

    /** État calculé du dossier à la date du jour. */
    public static function state(string $status, ?string $expiryDate, string $today, int $reminderDays): string
    {
        $status = self::sanitizeStatus($status);
        if ($status === self::STATUS_REFUSED) {
            return self::STATE_REFUSED;
        }
        if ($status === self::STATUS_SUBMITTED) {
            return self::STATE_SUBMITTED;
        }
        if (!self::isFavourable($status)) {
            return self::STATE_DRAFT;
        }
        $expiry = self::sanitizeDate($expiryDate);
        if ($expiry === null) {
            return self::STATE_VALID;
        }
        if ($today > $expiry) {
            return self::STATE_EXPIRED;
        }
        $reminder = self::reminderDate($expiry, $reminderDays);

        return $reminder !== null && $today >= $reminder ? self::STATE_EXPIRING : self::STATE_VALID;
    }

    /** Faut-il ouvrir le ticket de renouvellement (échéance proche ou passée, pas de ticket ouvert) ? */
    public static function reminderDue(
        string $status,
        ?string $expiryDate,
        bool $openTicket,
        string $today,
        int $reminderDays
    ): bool {
        if ($openTicket) {
            return false;
        }
        $state = self::state($status, $expiryDate, $today, $reminderDays);

        return $state === self::STATE_EXPIRING || $state === self::STATE_EXPIRED;
    }

    /**
     * Écarts qui empêchent de soumettre le dossier : application, autorité, analyse de risque
     * (étude EBIOS RM ou au moins un risque), périmètre décrit.
     *
     * @param array<string, mixed> $fields
     *
     * @return list<string>
     */
    public static function gaps(array $fields, int $riskCount): array
    {
        $gaps = [];
        if ((int) ($fields['appliances_id'] ?? 0) <= 0) {
            $gaps[] = self::GAP_NO_APPLIANCE;
        }
        if ((int) ($fields['users_id_authority'] ?? 0) <= 0) {
            $gaps[] = self::GAP_NO_AUTHORITY;
        }
        if ((int) ($fields['plugin_grcmanager_ebiosstudies_id'] ?? 0) <= 0 && $riskCount <= 0) {
            $gaps[] = self::GAP_NO_RISK_ANALYSIS;
        }
        if (trim((string) ($fields['scope'] ?? '')) === '') {
            $gaps[] = self::GAP_NO_SCOPE;
        }

        return $gaps;
    }

    /** Seul un dossier en préparation (ou un nouveau cycle après refus) est soumis. */
    public static function canSubmit(string $status): bool
    {
        $status = self::sanitizeStatus($status);

        return $status === self::STATUS_DRAFT || $status === self::STATUS_REFUSED;
    }

    /**
     * Contrôle d'une décision : dossier soumis, décision connue, durée pour une décision favorable.
     *
     * @return list<string> codes d'erreur (vide : décision acceptée)
     */
    public static function validateDecision(string $status, string $decision, ?string $decisionDate, int $months): array
    {
        $errors = [];
        if (self::sanitizeStatus($status) !== self::STATUS_SUBMITTED) {
            $errors[] = 'not_submitted';
        }
        if (!in_array($decision, self::DECISIONS, true)) {
            $errors[] = 'decision_unknown';
        }
        if (self::sanitizeDate($decisionDate) === null) {
            $errors[] = 'date_required';
        }
        if (self::isFavourable($decision) && $months <= 0) {
            $errors[] = 'months_required';
        }

        return $errors;
    }

    /**
     * Risques résiduels acceptés : traitement « accepter » ou statut « accepté ».
     *
     * @param array<string, mixed> $risk
     */
    public static function isAcceptedRisk(array $risk): bool
    {
        return ($risk['treatment'] ?? '') === 'accept' || ($risk['status'] ?? '') === 'accepted';
    }

    /**
     * Nombre de dossiers par état, pour la page de la liste et l'onglet de l'application.
     *
     * @param iterable<array<string, mixed>> $rows
     *
     * @return array<string, int>
     */
    public static function countByState(iterable $rows, string $today, int $reminderDays): array
    {
        $counts = array_fill_keys(self::STATES, 0);
        foreach ($rows as $row) {
            $state = self::state(
                (string) ($row['status'] ?? ''),
                isset($row['expiry_date']) ? (string) $row['expiry_date'] : null,
                $today,
                $reminderDays
            );
            $counts[$state]++;
        }

        return $counts;
    }
}
