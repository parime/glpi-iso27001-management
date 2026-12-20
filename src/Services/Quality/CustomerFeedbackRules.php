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
 * Issue #1507 (lot 6) : règles des retours clients (ISO 9001, 9.1.2 satisfaction du client), sans
 * accès à la base. Un retour (enquête, réclamation, compliment, suggestion) est enregistré « à
 * analyser » ; son analyse et les actions décidées le font passer à « analysé », puis il est clos. Le
 * statut ne change jamais seul : ces règles refusent seulement un passage incohérent (analyse absente,
 * réclamation close sans réponse au client) et calculent les indicateurs (note moyenne pondérée, taux
 * de réponse, part de clients satisfaits).
 */
final class CustomerFeedbackRules
{
    public const TYPE_SURVEY = 'survey';
    public const TYPE_COMPLAINT = 'complaint';
    public const TYPE_COMPLIMENT = 'compliment';
    public const TYPE_SUGGESTION = 'suggestion';

    public const TYPES = [self::TYPE_SURVEY, self::TYPE_COMPLAINT, self::TYPE_COMPLIMENT, self::TYPE_SUGGESTION];

    public const STATUS_NEW = 'new';
    public const STATUS_ANALYSED = 'analysed';
    public const STATUS_CLOSED = 'closed';

    public const STATUSES = [self::STATUS_NEW, self::STATUS_ANALYSED, self::STATUS_CLOSED];

    /** Saisi à la main, ou résultats repris des enquêtes de satisfaction des tickets de GLPI. */
    public const ORIGIN_MANUAL = 'manual';
    public const ORIGIN_TICKETS = 'tickets';

    public const ORIGINS = [self::ORIGIN_MANUAL, self::ORIGIN_TICKETS];

    /** Note sur 5, comme la note ramenée sur 5 des enquêtes de GLPI (satisfaction_scaled_to_5). */
    public const MAX_SCORE = 5;

    /** Seuils de la note sur 5 : satisfait à partir de 4, insatisfait jusqu'à 2. */
    public const SATISFIED_FROM = 4;
    public const DISSATISFIED_UP_TO = 2;

    /** Périodes proposées pour les indicateurs, en mois. */
    public const PERIODS = [3, 6, 12, 24];
    public const DEFAULT_PERIOD = 12;

    /** Champs manquants signalés par missing(). */
    public const MISSING_ANALYSIS = 'analysis';
    public const MISSING_RESPONSE_DATE = 'response_date';

    public static function type(mixed $value): string
    {
        return in_array($value, self::TYPES, true) ? (string) $value : self::TYPE_COMPLAINT;
    }

    public static function status(mixed $value): string
    {
        return in_array($value, self::STATUSES, true) ? (string) $value : self::STATUS_NEW;
    }

    public static function origin(mixed $value): string
    {
        return in_array($value, self::ORIGINS, true) ? (string) $value : self::ORIGIN_MANUAL;
    }

    /** Date au format AAAA-MM-JJ si elle existe, null sinon. */
    public static function date(mixed $value): ?string
    {
        return CalibrationRules::date($value);
    }

    /** Période connue (mois), sinon 12. */
    public static function months(mixed $value): int
    {
        $months = is_numeric($value) ? (int) $value : 0;

        return in_array($months, self::PERIODS, true) ? $months : self::DEFAULT_PERIOD;
    }

    /** Premier jour de la période de $months mois qui finit le jour $today (AAAA-MM-JJ). */
    public static function periodStart(string $today, int $months): string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $today) ?: new \DateTimeImmutable('today');

        return $date->modify(sprintf('-%d months', self::months($months)))->modify('+1 day')->format('Y-m-d');
    }

    /**
     * Note sur 5 (deux décimales), null si absente ; une virgule est acceptée. $valid passe à false
     * pour une valeur donnée mais hors de 0 à 5 ou illisible.
     *
     * @param-out bool $valid
     */
    public static function score(mixed $value, ?bool &$valid = null): ?float
    {
        $valid = true;
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        $text = is_string($value) ? str_replace(',', '.', trim($value)) : $value;
        if (!is_numeric($text) || (float) $text < 0 || (float) $text > self::MAX_SCORE) {
            $valid = false;

            return null;
        }

        return round((float) $text, 2);
    }

    /** Nombre entier positif ou nul. */
    public static function count(mixed $value): int
    {
        return is_numeric($value) ? max(0, (int) $value) : 0;
    }

    /**
     * Passage de statut permis : tout passage, sauf rouvrir directement un retour clos à « à
     * analyser » (il repasse par « analysé »).
     */
    public static function canTransition(string $from, string $to): bool
    {
        return !(self::status($from) === self::STATUS_CLOSED && self::status($to) === self::STATUS_NEW);
    }

    /**
     * Ce qui manque pour le statut $status : l'analyse (analysé ou clos), la date de réponse au client
     * (réclamation close). Rien n'est exigé d'un retour à analyser.
     *
     * @param array<string, mixed> $fields
     * @return list<string>
     */
    public static function missing(string $status, array $fields): array
    {
        $status = self::status($status);
        if ($status === self::STATUS_NEW) {
            return [];
        }
        $missing = [];
        if (trim((string) ($fields['analysis'] ?? '')) === '') {
            $missing[] = self::MISSING_ANALYSIS;
        }
        if (
            $status === self::STATUS_CLOSED
            && self::type($fields['feedback_type'] ?? '') === self::TYPE_COMPLAINT
            && self::date($fields['response_date'] ?? null) === null
        ) {
            $missing[] = self::MISSING_RESPONSE_DATE;
        }

        return $missing;
    }

    /**
     * Erreur de dates ou de nombres, ou chaîne vide : retour et réponse au plus tard aujourd'hui,
     * début de période au plus tard le jour du retour, réponse au plus tôt le jour du retour, pas plus
     * de répondants que de questionnaires envoyés.
     *
     * @param array<string, mixed> $fields
     */
    public static function error(array $fields, string $today): string
    {
        $feedback = self::date($fields['feedback_date'] ?? null);
        $start = self::date($fields['period_start'] ?? null);
        $response = self::date($fields['response_date'] ?? null);
        if ($feedback !== null && strcmp($feedback, $today) > 0) {
            return 'feedback_future';
        }
        if ($response !== null && strcmp($response, $today) > 0) {
            return 'response_future';
        }
        if ($start !== null && $feedback !== null && strcmp($start, $feedback) > 0) {
            return 'period_after_feedback';
        }
        if ($response !== null && $feedback !== null && strcmp($response, $feedback) < 0) {
            return 'response_before_feedback';
        }
        $sent = self::count($fields['surveys_sent'] ?? 0);
        if ($sent > 0 && self::count($fields['respondents'] ?? 0) > $sent) {
            return 'respondents_above_sent';
        }

        return '';
    }

    /** Taux de réponse en pour cent (entier), null sans questionnaire envoyé. */
    public static function rate(int $part, int $total): ?int
    {
        return $total > 0 ? (int) round(100 * min($part, $total) / $total) : null;
    }

    /**
     * Note moyenne des enquêtes, pondérée par le nombre de répondants (une enquête sans répondant
     * compte pour un), null sans note.
     *
     * @param list<array{score: float|null, respondents: int}> $surveys
     */
    public static function weightedAverage(array $surveys): ?float
    {
        $sum = 0.0;
        $weight = 0;
        foreach ($surveys as $survey) {
            if ($survey['score'] === null) {
                continue;
            }
            $w = max(1, $survey['respondents']);
            $sum += $survey['score'] * $w;
            $weight += $w;
        }

        return $weight > 0 ? round($sum / $weight, 2) : null;
    }

    /**
     * Couleur et icône d'une note sur 5 : vert dès 4, orange de 3 à 4, rouge en dessous, gris sans
     * note.
     *
     * @return array{color: string, icon: string}
     */
    public static function scoreStyle(?float $score): array
    {
        return match (true) {
            $score === null                => ['color' => 'secondary', 'icon' => 'ti-minus'],
            $score >= self::SATISFIED_FROM => ['color' => 'green', 'icon' => 'ti-mood-happy'],
            $score >= 3                    => ['color' => 'orange', 'icon' => 'ti-mood-neutral'],
            default                        => ['color' => 'red', 'icon' => 'ti-mood-sad'],
        };
    }

    /** @return array{color: string, icon: string} */
    public static function typeStyle(string $type): array
    {
        return match (self::type($type)) {
            self::TYPE_SURVEY     => ['color' => 'blue', 'icon' => 'ti-clipboard-list'],
            self::TYPE_COMPLAINT  => ['color' => 'red', 'icon' => 'ti-message-report'],
            self::TYPE_COMPLIMENT => ['color' => 'green', 'icon' => 'ti-thumb-up'],
            default               => ['color' => 'purple', 'icon' => 'ti-bulb'],
        };
    }

    /** @return array{color: string, icon: string} */
    public static function statusStyle(string $status): array
    {
        return match (self::status($status)) {
            self::STATUS_NEW      => ['color' => 'orange', 'icon' => 'ti-inbox'],
            self::STATUS_ANALYSED => ['color' => 'blue', 'icon' => 'ti-list-check'],
            default               => ['color' => 'green', 'icon' => 'ti-circle-check'],
        };
    }
}
