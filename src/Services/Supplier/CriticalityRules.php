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

namespace GlpiPlugin\Grcmanager\Services\Supplier;

/**
 * Issue #1867 : criticité inhérente d'un fournisseur (ISO/IEC 27001, A.5.19 à A.5.22), sans accès à
 * la base. Elle se calcule avant toute évaluation, à partir de ce que l'on confie au fournisseur, et
 * fixe la profondeur du questionnaire, les pièces exigées et la fréquence de réévaluation.
 *
 * Chaque critère vaut de 0 (sans enjeu) à 3 (enjeu maximal) et a un poids de 0 à 10. Le score est la
 * moyenne pondérée des critères connus, en pourcentage ; des seuils réglables le traduisent en
 * niveau. Un critère inconnu (null) est exclu du calcul et signalé, jamais compté comme sans enjeu.
 */
final class CriticalityRules
{
    public const CRITERIA = [
        'personal_data', 'system_access', 'business_criticality', 'substitutability', 'location', 'sub_processing',
    ];

    /** Critères repris d'un registre existant quand rien n'est saisi (BIA, sous-traitants ultérieurs). */
    public const AUTOMATIC = ['business_criticality', 'location', 'sub_processing'];

    public const MAX_LEVEL = 3;
    public const MAX_WEIGHT = 10;

    public const TIER_LOW = 'low';
    public const TIER_MEDIUM = 'medium';
    public const TIER_HIGH = 'high';
    public const TIER_CRITICAL = 'critical';

    /** Du plus critique au moins critique. */
    public const TIERS = [self::TIER_CRITICAL, self::TIER_HIGH, self::TIER_MEDIUM, self::TIER_LOW];

    /** Fréquence de réévaluation, en mois. */
    public const MIN_MONTHS = 1;
    public const MAX_MONTHS = 60;

    /** Une réévaluation est « bientôt due » dans les 30 jours. */
    public const ALERT_DAYS = 30;

    public const REVIEW_NEVER = 'never';
    public const REVIEW_OVERDUE = 'overdue';
    public const REVIEW_DUE_SOON = 'due_soon';
    public const REVIEW_OK = 'ok';

    /**
     * Grille livrée : poids, seuils (score à partir duquel le niveau est atteint) et exigences.
     *
     * @return array{
     *     weights: array<string, int>,
     *     thresholds: array<string, int>,
     *     tiers: array<string, array{months: int, template: int, documents: list<string>}>
     * }
     */
    public static function defaults(): array
    {
        return [
            'weights'    => [
                'personal_data'        => 3,
                'system_access'        => 3,
                'business_criticality' => 3,
                'substitutability'     => 2,
                'location'             => 1,
                'sub_processing'       => 1,
            ],
            'thresholds' => [self::TIER_CRITICAL => 65, self::TIER_HIGH => 45, self::TIER_MEDIUM => 20],
            'tiers'      => [
                self::TIER_CRITICAL => [
                    'months'    => 6,
                    'template'  => 0,
                    'documents' => [
                        CertificationRules::DOCUMENT_CERTIFICATE,
                        CertificationRules::DOCUMENT_SECURITY_PLAN,
                        CertificationRules::DOCUMENT_INSURANCE,
                    ],
                ],
                self::TIER_HIGH     => [
                    'months'    => 12,
                    'template'  => 0,
                    'documents' => [
                        CertificationRules::DOCUMENT_CERTIFICATE,
                        CertificationRules::DOCUMENT_SECURITY_PLAN,
                    ],
                ],
                self::TIER_MEDIUM   => ['months' => 24, 'template' => 0, 'documents' => []],
                self::TIER_LOW      => ['months' => 36, 'template' => 0, 'documents' => []],
            ],
        ];
    }

    /**
     * Grille reçue (formulaire ou configuration), complétée par la grille livrée. Des seuils
     * incohérents (non strictement décroissants) sont remplacés par ceux de la grille livrée : voir
     * thresholdsValid() pour les refuser à la saisie.
     *
     * @param array<mixed> $input
     * @return array{
     *     weights: array<string, int>,
     *     thresholds: array<string, int>,
     *     tiers: array<string, array{months: int, template: int, documents: list<string>}>
     * }
     */
    public static function normalizeRubric(array $input): array
    {
        $rubric = self::defaults();
        $weights = is_array($input['weights'] ?? null) ? $input['weights'] : [];
        foreach ($rubric['weights'] as $criterion => $default) {
            $rubric['weights'][$criterion] = self::bounded($weights[$criterion] ?? null, 0, self::MAX_WEIGHT, $default);
        }
        if (array_sum($rubric['weights']) === 0) {
            $rubric['weights'] = self::defaults()['weights'];
        }
        $thresholds = self::thresholds($input);
        if (self::thresholdsValid($thresholds)) {
            $rubric['thresholds'] = $thresholds;
        }
        $tiers = is_array($input['tiers'] ?? null) ? $input['tiers'] : [];
        foreach ($rubric['tiers'] as $tier => $default) {
            if (!is_array($tiers[$tier] ?? null)) {
                continue;
            }
            $row = $tiers[$tier];
            $documents = is_array($row['documents'] ?? null) ? $row['documents'] : [];
            $rubric['tiers'][$tier] = [
                'months'    => self::bounded(
                    $row['months'] ?? null,
                    self::MIN_MONTHS,
                    self::MAX_MONTHS,
                    $default['months']
                ),
                'template'  => max(0, is_numeric($row['template'] ?? null) ? (int) $row['template'] : 0),
                'documents' => array_values(array_intersect(CertificationRules::DOCUMENTS, $documents)),
            ];
        }

        return $rubric;
    }

    /**
     * Seuils reçus, complétés par les seuils livrés.
     *
     * @param array<mixed> $input
     * @return array<string, int>
     */
    public static function thresholds(array $input): array
    {
        $values = is_array($input['thresholds'] ?? null) ? $input['thresholds'] : [];
        $thresholds = [];
        foreach (self::defaults()['thresholds'] as $tier => $default) {
            $thresholds[$tier] = self::bounded($values[$tier] ?? null, 1, 100, $default);
        }

        return $thresholds;
    }

    /** @param array<string, int> $thresholds */
    public static function thresholdsValid(array $thresholds): bool
    {
        return $thresholds[self::TIER_CRITICAL] > $thresholds[self::TIER_HIGH]
            && $thresholds[self::TIER_HIGH] > $thresholds[self::TIER_MEDIUM];
    }

    /** Valeur d'un critère entre 0 et 3, null si elle est vide ou invalide. */
    public static function level(mixed $value): ?int
    {
        if (!is_int($value) && !(is_string($value) && preg_match('/^\d$/', $value) === 1)) {
            return null;
        }
        $value = (int) $value;

        return $value >= 0 && $value <= self::MAX_LEVEL ? $value : null;
    }

    /**
     * Réponses par critère ; null pour un critère automatique laissé au registre, ou inconnu.
     *
     * @param array<mixed> $input
     * @return array<string, int|null>
     */
    public static function answers(array $input): array
    {
        $answers = [];
        foreach (self::CRITERIA as $criterion) {
            $answers[$criterion] = self::level($input[$criterion] ?? null);
        }

        return $answers;
    }

    /**
     * Critères sans réponse que l'utilisateur doit renseigner (aucun registre ne les donne).
     *
     * @param array<string, int|null> $answers
     * @return list<string>
     */
    public static function missingAnswers(array $answers): array
    {
        return array_values(array_filter(
            array_diff(self::CRITERIA, self::AUTOMATIC),
            static fn (string $criterion): bool => ($answers[$criterion] ?? null) === null
        ));
    }

    /**
     * Valeurs retenues : la réponse saisie, sinon la valeur du registre.
     *
     * @param array<string, int|null> $answers
     * @param array<string, int|null> $sources
     * @return array<string, int|null>
     */
    public static function resolve(array $answers, array $sources): array
    {
        $levels = [];
        foreach (self::CRITERIA as $criterion) {
            $levels[$criterion] = $answers[$criterion] ?? (in_array($criterion, self::AUTOMATIC, true)
                ? self::level($sources[$criterion] ?? null)
                : null);
        }

        return $levels;
    }

    /**
     * Score en pourcentage, sur les critères connus de poids non nul ; null si aucun ne l'est.
     *
     * @param array<string, int|null> $levels
     * @param array<string, int> $weights
     */
    public static function score(array $levels, array $weights): ?int
    {
        $sum = 0;
        $total = 0;
        foreach (self::CRITERIA as $criterion) {
            $level = $levels[$criterion] ?? null;
            $weight = $weights[$criterion] ?? 0;
            if ($level === null || $weight <= 0) {
                continue;
            }
            $sum += $level * $weight;
            $total += self::MAX_LEVEL * $weight;
        }

        return $total === 0 ? null : (int) round($sum * 100 / $total);
    }

    /** @param array<string, int> $thresholds */
    public static function tier(?int $score, array $thresholds): string
    {
        if ($score === null) {
            return '';
        }
        foreach ([self::TIER_CRITICAL, self::TIER_HIGH, self::TIER_MEDIUM] as $tier) {
            if ($score >= $thresholds[$tier]) {
                return $tier;
            }
        }

        return self::TIER_LOW;
    }

    public static function normalizeTier(mixed $value): string
    {
        return is_string($value) && in_array($value, self::TIERS, true) ? $value : '';
    }

    /** Niveau retenu : la surcharge manuelle si elle existe, sinon le niveau calculé. */
    public static function effectiveTier(string $computed, string $override): string
    {
        return self::normalizeTier($override) !== '' ? $override : self::normalizeTier($computed);
    }

    /**
     * Niveau d'un fournisseur d'après la BIA : le pire impact évalué parmi les processus qui en
     * dépendent (0 non évalué, 1 négligeable à 4 critique), ramené à 0-3. Null sans BIA évaluée.
     */
    public static function levelFromBia(int $worstImpact): ?int
    {
        return $worstImpact <= 0 ? null : min(self::MAX_LEVEL, $worstImpact - 1);
    }

    /**
     * Localisation et sous-traitance ultérieure d'après le registre #615. Zones : « eea »,
     * « adequate », « third » ou « unknown » (TransferRules::zone()), une liste par sous-traitant
     * ultérieur en service.
     *
     * @param list<list<string>> $subProcessors
     * @return array{location: int|null, sub_processing: int|null}
     */
    public static function levelsFromSubProcessors(array $subProcessors): array
    {
        if ($subProcessors === []) {
            // Aucune ligne au registre ne prouve pas qu'il n'y a pas de sous-traitant ultérieur.
            return ['location' => null, 'sub_processing' => null];
        }
        $levels = ['eea' => 0, 'adequate' => 1, 'third' => 3];
        $location = null;
        foreach ($subProcessors as $zones) {
            foreach ($zones as $zone) {
                if (isset($levels[$zone])) {
                    $location = max($location ?? 0, $levels[$zone]);
                }
            }
        }
        $count = count($subProcessors);

        return ['location' => $location, 'sub_processing' => $count >= 5 ? 3 : ($count >= 2 ? 2 : 1)];
    }

    /**
     * Échéance proposée par la fréquence du niveau : dernière évaluation terminée (à défaut,
     * aujourd'hui) plus le nombre de mois ; jamais dans le passé. Une proposition seulement.
     */
    public static function proposedReview(?string $lastEvaluation, int $months, string $today): string
    {
        $base = self::date($lastEvaluation) ?? $today;

        return max($today, self::addMonths($base, $months));
    }

    /** Ajout de mois sans débordement : 31 août + 6 mois = 28 (ou 29) février. */
    public static function addMonths(string $date, int $months): string
    {
        $start = new \DateTimeImmutable($date);
        $first = $start->modify('first day of this month')->modify('+' . max(0, $months) . ' months');
        $day = min((int) $start->format('d'), (int) $first->format('t'));

        return $first->setDate((int) $first->format('Y'), (int) $first->format('m'), $day)->format('Y-m-d');
    }

    /**
     * État de la réévaluation. L'échéance enregistrée sur le risque fournisseur fait foi ; sans
     * elle, la fréquence du niveau s'applique à la dernière évaluation terminée.
     *
     * @return array{status: string, due: string|null}
     */
    public static function review(?string $reviewDate, ?string $lastEvaluation, int $months, string $today): array
    {
        $last = self::date($lastEvaluation);
        $due = self::date($reviewDate) ?? ($last === null ? null : self::addMonths($last, $months));
        if ($due === null) {
            return ['status' => self::REVIEW_NEVER, 'due' => null];
        }
        if ($due < $today) {
            return ['status' => self::REVIEW_OVERDUE, 'due' => $due];
        }
        if ($last === null) {
            return ['status' => self::REVIEW_NEVER, 'due' => $due];
        }
        $soon = (new \DateTimeImmutable($today))->modify('+' . self::ALERT_DAYS . ' days')->format('Y-m-d');

        return ['status' => $due <= $soon ? self::REVIEW_DUE_SOON : self::REVIEW_OK, 'due' => $due];
    }

    /** Date AAAA-MM-JJ valide, null sinon (une date et heure de la base est réduite au jour). */
    public static function date(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = substr(trim($value), 0, 10);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }

    private static function bounded(mixed $value, int $min, int $max, int $default): int
    {
        return is_numeric($value) ? max($min, min($max, (int) $value)) : $default;
    }
}
