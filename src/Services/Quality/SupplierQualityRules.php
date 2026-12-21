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

namespace GlpiPlugin\Grcmanager\Services\Quality;

/**
 * Issue #1507 (lot 7) : règles de l'évaluation qualité des fournisseurs (ISO 9001, 8.4), sans accès
 * à la base. Chaque évaluation note des critères qualité fixes de 1 (insuffisant) à 4 (très bon), 0
 * pour un critère non évalué ; le score est la moyenne des critères notés, en pourcentage. La
 * décision (fournisseur approuvé, approuvé sous conditions, non approuvé) reste celle de l'évaluateur :
 * le score n'en propose qu'une.
 */
final class SupplierQualityRules
{
    /** Critères notés : clé => colonne de la table. */
    public const CRITERIA = [
        'conformity'     => 'score_conformity',
        'delivery'       => 'score_delivery',
        'responsiveness' => 'score_responsiveness',
        'complaints'     => 'score_complaints',
        'quality_system' => 'score_quality_system',
    ];

    public const MIN_SCORE = 1;
    public const MAX_SCORE = 4;

    public const KIND_SELECTION = 'selection';
    public const KIND_PERIODIC = 'periodic';
    public const KIND_EVENT = 'event';

    public const KINDS = [self::KIND_SELECTION, self::KIND_PERIODIC, self::KIND_EVENT];

    public const DECISION_APPROVED = 'approved';
    public const DECISION_CONDITIONAL = 'conditional';
    public const DECISION_REJECTED = 'rejected';

    public const DECISIONS = [self::DECISION_APPROVED, self::DECISION_CONDITIONAL, self::DECISION_REJECTED];

    /** Fournisseur jamais évalué sur les critères qualité. */
    public const STATUS_NONE = 'none';
    public const STATUS_OK = 'ok';
    public const STATUS_DUE_SOON = 'due_soon';
    public const STATUS_OVERDUE = 'overdue';
    /** Dernière évaluation : fournisseur non approuvé. */
    public const STATUS_REJECTED = 'rejected';

    public const STATUSES = [
        self::STATUS_REJECTED, self::STATUS_OVERDUE, self::STATUS_DUE_SOON, self::STATUS_OK, self::STATUS_NONE,
    ];

    /** Réévaluation proposée un an après l'évaluation. */
    public const DEFAULT_REVIEW_MONTHS = 12;

    /** Une réévaluation est « bientôt due » dans les 30 jours. */
    public const ALERT_DAYS = 30;

    /** Seuils du score (pourcentage) pour la décision proposée. */
    public const APPROVED_FROM = 75;
    public const CONDITIONAL_FROM = 50;

    /** Note d'un critère entre 1 et 4, 0 pour « non évalué » (valeur vide ou invalide). */
    public static function criterion(mixed $value): int
    {
        if (!is_numeric($value)) {
            return 0;
        }
        $value = (int) $value;

        return $value >= self::MIN_SCORE && $value <= self::MAX_SCORE ? $value : 0;
    }

    /**
     * Notes des critères, par clé de critère, depuis une saisie indexée par clé.
     *
     * @param array<mixed> $input
     * @return array<string, int>
     */
    public static function criteria(array $input): array
    {
        $scores = [];
        foreach (array_keys(self::CRITERIA) as $key) {
            $scores[$key] = self::criterion($input[$key] ?? null);
        }

        return $scores;
    }

    /**
     * Score en pourcentage : moyenne des critères notés, ramenée de 1-4 à 0-100. Null si aucun
     * critère n'est noté.
     *
     * @param array<string, int> $scores
     */
    public static function score(array $scores): ?int
    {
        $rated = array_values(array_filter($scores, static fn (int $score): bool => $score > 0));
        if ($rated === []) {
            return null;
        }
        $average = array_sum($rated) / count($rated);

        return (int) round(($average - self::MIN_SCORE) * 100 / (self::MAX_SCORE - self::MIN_SCORE));
    }

    /** Décision proposée par le score ; l'évaluateur décide. */
    public static function suggestedDecision(?int $score): string
    {
        if ($score === null) {
            return '';
        }
        if ($score >= self::APPROVED_FROM) {
            return self::DECISION_APPROVED;
        }

        return $score >= self::CONDITIONAL_FROM ? self::DECISION_CONDITIONAL : self::DECISION_REJECTED;
    }

    public static function kind(mixed $value): string
    {
        return in_array($value, self::KINDS, true) ? (string) $value : self::KIND_PERIODIC;
    }

    /** Décision reçue si elle existe, chaîne vide sinon. */
    public static function decision(mixed $value): string
    {
        return in_array($value, self::DECISIONS, true) ? (string) $value : '';
    }

    /** Date au format AAAA-MM-JJ si elle existe, null sinon. */
    public static function date(mixed $value): ?string
    {
        return CalibrationRules::date($value);
    }

    /** Réévaluation par défaut : date de l'évaluation plus douze mois. */
    public static function defaultReview(string $date): ?string
    {
        return CalibrationRules::nextDue($date, self::DEFAULT_REVIEW_MONTHS);
    }

    /**
     * Erreurs de la saisie, par code : date absente ou future, aucun critère noté, décision absente,
     * conditions ou motif manquants pour une décision autre qu'« approuvé », réévaluation avant
     * l'évaluation.
     *
     * @param array<string, int> $scores
     * @return list<string>
     */
    public static function errors(
        ?string $date,
        string $today,
        array $scores,
        string $decision,
        string $justification,
        ?string $nextReview
    ): array {
        $errors = [];
        if ($date === null || strcmp($date, $today) > 0) {
            $errors[] = 'date';
        }
        if (self::score($scores) === null) {
            $errors[] = 'criteria';
        }
        if ($decision === '') {
            $errors[] = 'decision';
        } elseif ($decision !== self::DECISION_APPROVED && trim($justification) === '') {
            $errors[] = 'justification';
        }
        if ($nextReview !== null && $date !== null && strcmp($nextReview, $date) <= 0) {
            $errors[] = 'review';
        }

        return $errors;
    }

    /**
     * Statut du fournisseur le jour $today d'après sa dernière évaluation : non approuvé, réévaluation
     * en retard, bientôt due (30 jours), à jour ; jamais évalué sans évaluation.
     */
    public static function status(?string $decision, ?string $nextReview, string $today): string
    {
        if ($decision === null) {
            return self::STATUS_NONE;
        }
        if ($decision === self::DECISION_REJECTED) {
            return self::STATUS_REJECTED;
        }
        $nextReview = self::date($nextReview);
        if ($nextReview === null) {
            return self::STATUS_OK;
        }

        return match (CalibrationRules::status($nextReview, $today, self::ALERT_DAYS)) {
            CalibrationRules::STATUS_OVERDUE  => self::STATUS_OVERDUE,
            CalibrationRules::STATUS_DUE_SOON => self::STATUS_DUE_SOON,
            default                           => self::STATUS_OK,
        };
    }

    /**
     * Couleur et icône Tabler d'une décision (badges bg-<couleur>-subtle text-<couleur>-emphasis).
     *
     * @return array{color: string, icon: string}
     */
    public static function decisionStyle(string $decision): array
    {
        return match ($decision) {
            self::DECISION_APPROVED    => ['color' => 'green', 'icon' => 'ti-circle-check'],
            self::DECISION_CONDITIONAL => ['color' => 'yellow', 'icon' => 'ti-alert-triangle'],
            self::DECISION_REJECTED    => ['color' => 'red', 'icon' => 'ti-circle-x'],
            default                    => ['color' => 'secondary', 'icon' => 'ti-help-circle'],
        };
    }

    /**
     * Couleur et icône Tabler du statut.
     *
     * @return array{color: string, icon: string}
     */
    public static function statusStyle(string $status): array
    {
        return match ($status) {
            self::STATUS_REJECTED => ['color' => 'red', 'icon' => 'ti-circle-x'],
            self::STATUS_OVERDUE  => ['color' => 'red', 'icon' => 'ti-alarm'],
            self::STATUS_DUE_SOON => ['color' => 'orange', 'icon' => 'ti-clock'],
            self::STATUS_OK       => ['color' => 'green', 'icon' => 'ti-circle-check'],
            default               => ['color' => 'secondary', 'icon' => 'ti-help-circle'],
        };
    }
}
