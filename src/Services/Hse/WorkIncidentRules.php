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
 * Issue #1508 (lot 2) : règles du registre des accidents du travail, incidents et presque-accidents
 * (ISO 45001, exigence 10.2), sans accès à la base. Aucun texte de norme n'est repris.
 *
 * Le registre ne contient aucune donnée de santé (pas de nom de victime, de nature de lésion ni de
 * diagnostic) : seulement les faits, l'analyse des causes, les jours d'arrêt et la référence de la
 * déclaration, tenue ailleurs (RGPD, article 9 : minimisation).
 *
 * Taux de fréquence et de gravité, formules publiques de l'INRS
 * (https://www.inrs.fr/demarche/atmp/statistiques-nationales.html) :
 * - taux de fréquence = accidents avec arrêt / heures travaillées x 1 000 000 ;
 * - taux de gravité = journées perdues / heures travaillées x 1 000.
 * Les heures travaillées de la période sont saisies par l'utilisateur au moment du calcul.
 */
final class WorkIncidentRules
{
    public const TYPE_LOST_TIME = 'lost_time';
    public const TYPE_NO_LOST_TIME = 'no_lost_time';
    public const TYPE_COMMUTING = 'commuting';
    public const TYPE_INCIDENT = 'incident';
    public const TYPE_NEAR_MISS = 'near_miss';
    public const TYPE_DANGEROUS_SITUATION = 'dangerous';

    public const TYPES = [
        self::TYPE_LOST_TIME, self::TYPE_NO_LOST_TIME, self::TYPE_COMMUTING, self::TYPE_INCIDENT,
        self::TYPE_NEAR_MISS, self::TYPE_DANGEROUS_SITUATION,
    ];

    /** Accidents (avec ou sans arrêt, de trajet) : un travailleur a été blessé. */
    public const ACCIDENT_TYPES = [self::TYPE_LOST_TIME, self::TYPE_NO_LOST_TIME, self::TYPE_COMMUTING];

    public const STATUS_REPORTED = 'reported';
    public const STATUS_ANALYSED = 'analysed';
    public const STATUS_CLOSED = 'closed';

    public const STATUSES = [self::STATUS_REPORTED, self::STATUS_ANALYSED, self::STATUS_CLOSED];

    /** Périodes proposées pour les indicateurs, en mois. */
    public const PERIODS = [3, 6, 12, 24];
    public const DEFAULT_PERIOD = 12;

    /** Champs manquants signalés par missing(). */
    public const MISSING_ANALYSIS = 'analysis';
    public const MISSING_ACTIONS = 'actions';

    public static function type(mixed $value): string
    {
        return in_array($value, self::TYPES, true) ? (string) $value : self::TYPE_NEAR_MISS;
    }

    public static function status(mixed $value): string
    {
        return in_array($value, self::STATUSES, true) ? (string) $value : self::STATUS_REPORTED;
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

    /** Un travailleur a-t-il été blessé (accident avec ou sans arrêt, de trajet) ? */
    public static function isAccident(string $type): bool
    {
        return in_array(self::type($type), self::ACCIDENT_TYPES, true);
    }

    /** Jours d'arrêt : seulement pour un accident avec arrêt, 0 sinon. */
    public static function lostDays(string $type, mixed $days): int
    {
        return self::type($type) === self::TYPE_LOST_TIME ? self::count($days) : 0;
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

    /** Heures travaillées saisies (nombre entier positif), 0 si absentes ou illisibles. */
    public static function hours(mixed $value): int
    {
        $text = is_string($value) ? preg_replace('/[\s\x{00A0}\x{202F}]/u', '', $value) : $value;

        return is_numeric($text) ? max(0, (int) round((float) $text)) : 0;
    }

    /** Taux de fréquence (INRS) à deux décimales, null sans heures travaillées. */
    public static function frequencyRate(int $lostTimeAccidents, int $hours): ?float
    {
        return $hours > 0 ? round($lostTimeAccidents * 1000000 / $hours, 2) : null;
    }

    /** Taux de gravité (INRS) à deux décimales, null sans heures travaillées. */
    public static function severityRate(int $lostDays, int $hours): ?float
    {
        return $hours > 0 ? round($lostDays * 1000 / $hours, 2) : null;
    }

    /**
     * Erreur de saisie, ou chaîne vide : événement au plus tard aujourd'hui.
     *
     * @param array<string, mixed> $fields
     */
    public static function error(array $fields, string $today): string
    {
        $date = self::date($fields['event_date'] ?? null);
        if ($date === null) {
            return 'date_missing';
        }

        return strcmp($date, $today) > 0 ? 'date_future' : '';
    }

    /**
     * Ce qui manque pour le statut $status : l'analyse des causes (analysé ou clos), les actions
     * décidées (clos). Rien pour un événement signalé.
     *
     * @param array<string, mixed> $fields
     * @return list<string>
     */
    public static function missing(string $status, array $fields): array
    {
        $status = self::status($status);
        if ($status === self::STATUS_REPORTED) {
            return [];
        }
        $missing = [];
        if (trim((string) ($fields['analysis'] ?? '')) === '') {
            $missing[] = self::MISSING_ANALYSIS;
        }
        if ($status === self::STATUS_CLOSED && trim((string) ($fields['actions'] ?? '')) === '') {
            $missing[] = self::MISSING_ACTIONS;
        }

        return $missing;
    }

    /** @return array{color: string, icon: string} */
    public static function typeStyle(string $type): array
    {
        return match (self::type($type)) {
            self::TYPE_LOST_TIME    => ['color' => 'red', 'icon' => 'ti-ambulance'],
            self::TYPE_NO_LOST_TIME => ['color' => 'orange', 'icon' => 'ti-first-aid-kit'],
            self::TYPE_COMMUTING    => ['color' => 'orange', 'icon' => 'ti-car-crash'],
            self::TYPE_INCIDENT     => ['color' => 'yellow', 'icon' => 'ti-alert-circle'],
            self::TYPE_NEAR_MISS    => ['color' => 'blue', 'icon' => 'ti-eye-exclamation'],
            default                 => ['color' => 'purple', 'icon' => 'ti-alert-triangle'],
        };
    }

    /** @return array{color: string, icon: string} */
    public static function statusStyle(string $status): array
    {
        return match (self::status($status)) {
            self::STATUS_REPORTED => ['color' => 'orange', 'icon' => 'ti-inbox'],
            self::STATUS_ANALYSED => ['color' => 'blue', 'icon' => 'ti-list-check'],
            default               => ['color' => 'green', 'icon' => 'ti-circle-check'],
        };
    }
}
