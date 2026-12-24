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

namespace GlpiPlugin\Grcmanager\Services\Hse;

use GlpiPlugin\Grcmanager\Services\Quality\CalibrationRules;

/**
 * Issue #1508 (lot 1) : règles du registre des dangers et risques professionnels (ISO 45001,
 * exigence 6.1.2 ; document unique d'évaluation des risques en France), sans accès à la base.
 *
 * Aucun texte de norme n'est repris. Sources publiques suivies :
 * - INRS, « Évaluation des risques professionnels » :
 *   https://www.inrs.fr/demarche/evaluation-risques-professionnels (l'employeur choisit sa méthode
 *   de hiérarchisation ; mise à jour au moins une fois par an à partir de 11 salariés) ;
 * - INRS, « Document unique d'évaluation des risques » : https://www.inrs.fr/demarche/document-unique
 *   (unité de travail, inventaire des risques, critères comme le nombre de personnes exposées et la
 *   gravité, actions de prévention) ;
 * - INRS, « Principes généraux de prévention » : https://www.inrs.fr/demarche/principes-generaux
 *   (article L. 4121-2 du Code du travail), dont viennent les types de mesures, du plus efficace
 *   (éviter le risque) au moins efficace (protection individuelle, après la protection collective).
 *
 * La grille gravité x probabilité de 1 à 4 et les seuils des niveaux sont un choix par défaut du
 * plugin, pas une exigence : l'INRS laisse l'employeur choisir sa méthode. Les familles de dangers
 * sont des catégories génériques du plugin, pour trier et filtrer ; « Autre » couvre le reste.
 */
final class OccupationalRiskRules
{
    public const CATEGORY_FALLS = 'falls';
    public const CATEGORY_HANDLING = 'handling';
    public const CATEGORY_MACHINERY = 'machinery';
    public const CATEGORY_TRAFFIC = 'traffic';
    public const CATEGORY_CHEMICAL = 'chemical';
    public const CATEGORY_BIOLOGICAL = 'biological';
    public const CATEGORY_PHYSICAL = 'physical';
    public const CATEGORY_ELECTRICAL = 'electrical';
    public const CATEGORY_FIRE = 'fire';
    public const CATEGORY_PSYCHOSOCIAL = 'psychosocial';
    public const CATEGORY_OTHER = 'other';

    public const CATEGORIES = [
        self::CATEGORY_FALLS, self::CATEGORY_HANDLING, self::CATEGORY_MACHINERY, self::CATEGORY_TRAFFIC,
        self::CATEGORY_CHEMICAL, self::CATEGORY_BIOLOGICAL, self::CATEGORY_PHYSICAL, self::CATEGORY_ELECTRICAL,
        self::CATEGORY_FIRE, self::CATEGORY_PSYCHOSOCIAL, self::CATEGORY_OTHER,
    ];

    /** Types de mesures, dans l'ordre des principes généraux de prévention (le premier d'abord). */
    public const MEASURE_AVOID = 'avoid';
    public const MEASURE_SOURCE = 'source';
    public const MEASURE_SUBSTITUTE = 'substitute';
    public const MEASURE_COLLECTIVE = 'collective';
    public const MEASURE_ORGANISATION = 'organisation';
    public const MEASURE_INDIVIDUAL = 'individual';

    public const MEASURES = [
        self::MEASURE_AVOID, self::MEASURE_SOURCE, self::MEASURE_SUBSTITUTE, self::MEASURE_COLLECTIVE,
        self::MEASURE_ORGANISATION, self::MEASURE_INDIVIDUAL,
    ];

    public const STATUS_IDENTIFIED = 'identified';
    public const STATUS_ACTIONS = 'actions';
    public const STATUS_CONTROLLED = 'controlled';

    public const STATUSES = [self::STATUS_IDENTIFIED, self::STATUS_ACTIONS, self::STATUS_CONTROLLED];

    public const LEVEL_HIGH = 'high';
    public const LEVEL_MEDIUM = 'medium';
    public const LEVEL_LOW = 'low';

    public const LEVELS = [self::LEVEL_HIGH, self::LEVEL_MEDIUM, self::LEVEL_LOW];

    /** Gravité et probabilité de 1 à 4 ; 0 pour une cotation résiduelle pas encore faite. */
    public const MAX_RATING = 4;

    /** Seuils des niveaux (score = gravité x probabilité, de 1 à 16). */
    public const HIGH_FROM = 9;
    public const MEDIUM_FROM = 4;

    /** Mise à jour attendue : au moins une fois par an (INRS, entreprises d'au moins 11 salariés). */
    public const REVIEW_MONTHS = 12;

    public const REVIEW_NEVER = 'never';
    public const REVIEW_OVERDUE = 'overdue';
    public const REVIEW_OK = 'ok';

    /** Champs manquants signalés par missing(). */
    public const MISSING_ACTIONS = 'planned_actions';
    public const MISSING_DUE_DATE = 'action_due_date';
    public const MISSING_MEASURES = 'existing_measures';
    public const MISSING_RESIDUAL = 'residual';

    public static function category(mixed $value): string
    {
        return in_array($value, self::CATEGORIES, true) ? (string) $value : self::CATEGORY_OTHER;
    }

    /** Type de mesure connu, vide sinon (pas encore choisi). */
    public static function measure(mixed $value): string
    {
        return in_array($value, self::MEASURES, true) ? (string) $value : '';
    }

    public static function status(mixed $value): string
    {
        return in_array($value, self::STATUSES, true) ? (string) $value : self::STATUS_IDENTIFIED;
    }

    public static function level(mixed $value): string
    {
        return in_array($value, self::LEVELS, true) ? (string) $value : self::LEVEL_LOW;
    }

    /** Date au format AAAA-MM-JJ si elle existe, null sinon. */
    public static function date(mixed $value): ?string
    {
        return CalibrationRules::date($value);
    }

    /** Nombre entier positif ou nul. */
    public static function count(mixed $value): int
    {
        return is_numeric($value) ? max(0, (int) $value) : 0;
    }

    /**
     * Cotation de 1 à 4 ; $allowEmpty : 0 accepté (cotation résiduelle pas encore faite). Une valeur
     * hors de l'échelle est ramenée dans l'échelle.
     */
    public static function rating(mixed $value, bool $allowEmpty = false): int
    {
        $rating = is_numeric($value) ? (int) $value : 0;
        $min = $allowEmpty ? 0 : 1;

        return max($min, min(self::MAX_RATING, $rating));
    }

    /** Score gravité x probabilité, 0 si l'une manque. */
    public static function score(int $severity, int $probability): int
    {
        return $severity > 0 && $probability > 0 ? $severity * $probability : 0;
    }

    /** Niveau d'un score de 1 à 16. */
    public static function levelOf(int $score): string
    {
        return match (true) {
            $score >= self::HIGH_FROM   => self::LEVEL_HIGH,
            $score >= self::MEDIUM_FROM => self::LEVEL_MEDIUM,
            default                     => self::LEVEL_LOW,
        };
    }

    /**
     * Scores et niveau actuel : le résiduel quand il est coté (mesures en place), sinon l'initial.
     *
     * @param array<string, mixed> $fields
     * @return array{initial_score: int, residual_score: int, current_level: string}
     */
    public static function computed(array $fields): array
    {
        $initial = self::score(
            self::rating($fields['severity'] ?? 1),
            self::rating($fields['probability'] ?? 1)
        );
        $residual = self::score(
            self::rating($fields['residual_severity'] ?? 0, true),
            self::rating($fields['residual_probability'] ?? 0, true)
        );

        return [
            'initial_score'  => $initial,
            'residual_score' => $residual,
            'current_level'  => self::levelOf($residual > 0 ? $residual : $initial),
        ];
    }

    /**
     * Erreur de saisie, ou chaîne vide : cotation résiduelle complète ou absente, pas au-dessus de
     * l'initiale (une mesure ne fait pas monter le risque), date de mise à jour au plus tard
     * aujourd'hui.
     *
     * @param array<string, mixed> $fields
     */
    public static function error(array $fields, string $today): string
    {
        $severity = self::rating($fields['residual_severity'] ?? 0, true);
        $probability = self::rating($fields['residual_probability'] ?? 0, true);
        if (($severity === 0) !== ($probability === 0)) {
            return 'residual_incomplete';
        }
        $computed = self::computed($fields);
        if ($computed['residual_score'] > $computed['initial_score']) {
            return 'residual_above_initial';
        }
        $review = self::date($fields['last_review_date'] ?? null);
        if ($review !== null && strcmp($review, $today) > 0) {
            return 'review_future';
        }

        return '';
    }

    /**
     * Ce qui manque pour le statut $status : les actions prévues et leur échéance (actions en cours),
     * les mesures en place et la cotation résiduelle (maîtrisé). Rien pour un risque identifié.
     *
     * @param array<string, mixed> $fields
     * @return list<string>
     */
    public static function missing(string $status, array $fields): array
    {
        $missing = [];
        $status = self::status($status);
        if ($status === self::STATUS_ACTIONS) {
            if (trim((string) ($fields['planned_actions'] ?? '')) === '') {
                $missing[] = self::MISSING_ACTIONS;
            }
            if (self::date($fields['action_due_date'] ?? null) === null) {
                $missing[] = self::MISSING_DUE_DATE;
            }
        }
        if ($status === self::STATUS_CONTROLLED) {
            if (trim((string) ($fields['existing_measures'] ?? '')) === '') {
                $missing[] = self::MISSING_MEASURES;
            }
            if (self::computed($fields)['residual_score'] === 0) {
                $missing[] = self::MISSING_RESIDUAL;
            }
        }

        return $missing;
    }

    /** Prochaine mise à jour attendue : dernière mise à jour + 12 mois, null sans mise à jour. */
    public static function nextReview(?string $lastReview): ?string
    {
        $date = $lastReview === null ? false : \DateTimeImmutable::createFromFormat('!Y-m-d', $lastReview);

        return $date === false ? null : $date->modify(sprintf('+%d months', self::REVIEW_MONTHS))->format('Y-m-d');
    }

    /** Mise à jour du risque : jamais faite, en retard (plus de 12 mois), ou à jour. */
    public static function reviewState(?string $lastReview, string $today): string
    {
        $next = self::nextReview(self::date($lastReview));
        if ($next === null) {
            return self::REVIEW_NEVER;
        }

        return strcmp($next, $today) < 0 ? self::REVIEW_OVERDUE : self::REVIEW_OK;
    }

    /** Date limite de la mise à jour annuelle : un risque revu avant cette date est en retard. */
    public static function reviewLimit(string $today): string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $today) ?: new \DateTimeImmutable('today');

        return $date->modify(sprintf('-%d months', self::REVIEW_MONTHS))->format('Y-m-d');
    }

    /** Actions prévues en retard : échéance passée et risque pas encore maîtrisé. */
    public static function actionOverdue(string $status, ?string $dueDate, string $today): bool
    {
        return self::status($status) !== self::STATUS_CONTROLLED
            && $dueDate !== null
            && strcmp($dueDate, $today) < 0;
    }

    /** @return array{color: string, icon: string} */
    public static function levelStyle(string $level): array
    {
        return match (self::level($level)) {
            self::LEVEL_HIGH   => ['color' => 'red', 'icon' => 'ti-alert-triangle'],
            self::LEVEL_MEDIUM => ['color' => 'orange', 'icon' => 'ti-alert-circle'],
            default            => ['color' => 'green', 'icon' => 'ti-circle-check'],
        };
    }

    /** @return array{color: string, icon: string} */
    public static function statusStyle(string $status): array
    {
        return match (self::status($status)) {
            self::STATUS_IDENTIFIED => ['color' => 'orange', 'icon' => 'ti-eye'],
            self::STATUS_ACTIONS    => ['color' => 'blue', 'icon' => 'ti-list-check'],
            default                 => ['color' => 'green', 'icon' => 'ti-shield-check'],
        };
    }

    /**
     * Rang d'efficacité d'un type de mesure (0 : éviter le risque ; 5 : protection individuelle),
     * null sans type choisi.
     */
    public static function measureRank(string $measure): ?int
    {
        $rank = array_search(self::measure($measure), self::MEASURES, true);

        return $rank === false ? null : (int) $rank;
    }

    /**
     * Un risque élevé traité seulement par la protection individuelle : la protection collective et
     * les mesures en amont passent d'abord (principes généraux de prévention).
     */
    public static function individualOnlyOnHighRisk(string $measure, string $level): bool
    {
        return self::measure($measure) === self::MEASURE_INDIVIDUAL && self::level($level) === self::LEVEL_HIGH;
    }
}
