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

namespace GlpiPlugin\Grcmanager\Services\Environment;

use DateTimeImmutable;

/**
 * Issue #1506 (lot 2) : règles des situations d'urgence environnementales (ISO 14001, exigence 8.2 :
 * préparation et réponse aux situations d'urgence), sans accès à la base.
 *
 * Aucun texte de norme n'est repris. Source publique suivie : la directive 2012/18/UE (Seveso III),
 * https://eur-lex.europa.eu/legal-content/FR/TXT/?uri=CELEX:32012L0018 :
 * - article 12, paragraphe 6 : les plans d'urgence sont réexaminés, testés et mis à jour à des
 *   intervalles appropriés de trois ans au plus ; d'où la périodicité des exercices, de 1 à 36 mois,
 *   12 par défaut (choix du plugin) ;
 * - annexe IV, point 1 : contenu d'un plan d'urgence interne (qui déclenche et coordonne, qui prévient
 *   les autorités, actions pour maîtriser l'événement et limiter ses conséquences avec les équipements
 *   et moyens disponibles, alerte des personnes, formation), d'où les rubriques d'une fiche prête.
 * La directive vise les sites Seveso ; le plugin s'en sert comme repère public pour tout site.
 */
final class EnvironmentalEmergencyRules
{
    public const RESULT_NONE = '';
    public const RESULT_SUCCESS = 'success';
    public const RESULT_PARTIAL = 'partial';
    public const RESULT_FAILED = 'failed';

    public const RESULTS = [self::RESULT_SUCCESS, self::RESULT_PARTIAL, self::RESULT_FAILED];

    public const STATE_NEVER = 'never';
    public const STATE_OVERDUE = 'overdue';
    public const STATE_SOON = 'soon';
    public const STATE_OK = 'ok';

    /** Périodicité des exercices, en mois : 12 par défaut, trois ans au plus (Seveso III, art. 12-6). */
    public const DEFAULT_MONTHS = 12;
    public const MAX_MONTHS = 36;

    /** Exercice à prévoir : moins de 30 jours avant l'échéance. */
    public const SOON_DAYS = 30;

    /** Rubriques d'une fiche prête (annexe IV, point 1, de Seveso III). */
    public const READY_MEANS = 'response_means';
    public const READY_ACTIONS = 'response_actions';
    public const READY_LEAD = 'users_id_owner';
    public const READY_ALERT = 'alert_contacts';

    public const ERROR_EXERCISE_FUTURE = 'exercise_future';
    public const ERROR_RESULT_WITHOUT_DATE = 'result_without_date';
    public const ERROR_DATE_WITHOUT_RESULT = 'date_without_result';
    public const ERROR_LESSONS_MISSING = 'lessons_missing';

    public static function result(mixed $value): string
    {
        return is_string($value) && in_array($value, self::RESULTS, true) ? $value : self::RESULT_NONE;
    }

    /** Périodicité de 1 à 36 mois ; vide ou illisible : 12. */
    public static function months(mixed $value): int
    {
        if (!is_numeric($value) || (int) $value <= 0) {
            return self::DEFAULT_MONTHS;
        }

        return min(self::MAX_MONTHS, (int) $value);
    }

    /** Date AAAA-MM-JJ valide, null sinon. */
    public static function date(mixed $value): ?string
    {
        return EnvironmentalAspectRules::date($value);
    }

    /** Prochain exercice attendu : dernier exercice + périodicité ; null sans exercice. */
    public static function nextExercise(?string $last, int $months): ?string
    {
        $date = $last === null ? false : DateTimeImmutable::createFromFormat('!Y-m-d', $last);
        if ($date === false) {
            return null;
        }

        return $date->modify(sprintf('+%d months', self::months($months)))->format('Y-m-d');
    }

    /** Exercice jamais fait, en retard, à prévoir dans les 30 jours, ou à jour. */
    public static function exerciseState(mixed $last, mixed $months, string $today): string
    {
        $next = self::nextExercise(self::date($last), self::months($months));
        if ($next === null) {
            return self::STATE_NEVER;
        }
        if ($next < $today) {
            return self::STATE_OVERDUE;
        }
        $soon = DateTimeImmutable::createFromFormat('!Y-m-d', $today);

        return $soon !== false && $next <= $soon->modify(sprintf('+%d days', self::SOON_DAYS))->format('Y-m-d')
            ? self::STATE_SOON
            : self::STATE_OK;
    }

    /**
     * Date limite : un scénario dont le dernier exercice est antérieur à cette date est en retard pour
     * la périodicité $months.
     */
    public static function overdueBefore(string $today, int $months): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $today) ?: new DateTimeImmutable('today');

        return $date->modify(sprintf('-%d months', self::months($months)))->format('Y-m-d');
    }

    /**
     * Erreur de saisie, ou chaîne vide : exercice pas dans le futur, date et résultat donnés ensemble,
     * retour d'expérience écrit après un exercice partiel ou en échec.
     *
     * @param array<string, mixed> $fields
     */
    public static function error(array $fields, string $today): string
    {
        $date = self::date($fields['last_exercise_date'] ?? null);
        $result = self::result($fields['last_exercise_result'] ?? '');
        $lessons = trim(is_scalar($fields['lessons_learned'] ?? null) ? (string) $fields['lessons_learned'] : '');

        return match (true) {
            $date !== null && $date > $today                                => self::ERROR_EXERCISE_FUTURE,
            $date === null && $result !== self::RESULT_NONE                  => self::ERROR_RESULT_WITHOUT_DATE,
            $date !== null && $result === self::RESULT_NONE                  => self::ERROR_DATE_WITHOUT_RESULT,
            in_array($result, [self::RESULT_PARTIAL, self::RESULT_FAILED], true) && $lessons === ''
                                                                            => self::ERROR_LESSONS_MISSING,
            default                                                         => '',
        };
    }

    /**
     * Rubriques encore vides d'une fiche (moyens, actions, responsable, contacts d'alerte) : la fiche
     * n'est pas prête tant que la liste n'est pas vide. Signalé, jamais refusé.
     *
     * @param array<string, mixed> $fields
     * @return list<string>
     */
    public static function notReady(array $fields): array
    {
        $empty = [];
        foreach ([self::READY_MEANS, self::READY_ACTIONS, self::READY_LEAD, self::READY_ALERT] as $field) {
            $value = $fields[$field] ?? '';
            $missing = $field === self::READY_LEAD
                ? EnvironmentalAspectRules::id($value) === 0
                : trim(is_scalar($value) ? (string) $value : '') === '';
            if ($missing) {
                $empty[] = $field;
            }
        }

        return $empty;
    }

    /** @return array{color: string, icon: string} */
    public static function stateStyle(string $state): array
    {
        return match ($state) {
            self::STATE_OVERDUE => ['color' => 'red', 'icon' => 'ti-calendar-exclamation'],
            self::STATE_NEVER   => ['color' => 'orange', 'icon' => 'ti-calendar-question'],
            self::STATE_SOON    => ['color' => 'yellow', 'icon' => 'ti-calendar-due'],
            default             => ['color' => 'green', 'icon' => 'ti-calendar-check'],
        };
    }

    /** @return array{color: string, icon: string} */
    public static function resultStyle(string $result): array
    {
        return match (self::result($result)) {
            self::RESULT_SUCCESS => ['color' => 'green', 'icon' => 'ti-circle-check'],
            self::RESULT_PARTIAL => ['color' => 'orange', 'icon' => 'ti-alert-circle'],
            self::RESULT_FAILED  => ['color' => 'red', 'icon' => 'ti-circle-x'],
            default              => ['color' => 'secondary', 'icon' => 'ti-minus'],
        };
    }
}
