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

use DateInterval;
use DateTimeImmutable;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalIndicatorRules as NumberRules;

/**
 * Issue #1832 : règles du tableau QRQC d'équipe (réunion courte de terrain : sécurité, objectifs,
 * performance, actions), sans accès à la base.
 *
 * - semaine ISO (« 2026-W52 ») : lundi, jours, semaines voisines, mois de la croix de sécurité
 *   (celui du jeudi, comme la numérotation ISO) ;
 * - croix de sécurité : place de chaque jour du mois dans une croix de 7 x 7 cases, état du jour
 *   (accident, alerte, jour sûr validé, à valider, à venir) à partir du registre des accidents,
 *   incidents et presque-accidents (WorkIncidentRules) ; jours sans accident depuis le dernier ;
 * - objectifs de la semaine : trois au plus, à faire, en cours ou atteint ;
 * - performance : valeur du jour comparée à la cible selon le sens attendu (au-dessus ou en dessous) ;
 * - actions : étape de la non-conformité réutilisée (ouverte, en traitement, close, efficacité
 *   vérifiée) et retard.
 * Aucun texte de norme n'est repris ; rien ne change automatiquement.
 */
final class QrqcRules
{
    public const STATE_ACCIDENT = 'accident';
    public const STATE_ALERT = 'alert';
    public const STATE_SAFE = 'safe';
    public const STATE_TO_VALIDATE = 'to_validate';
    public const STATE_FUTURE = 'future';

    public const GOAL_TODO = 'todo';
    public const GOAL_DOING = 'doing';
    public const GOAL_DONE = 'done';
    public const GOAL_STATUSES = [self::GOAL_TODO, self::GOAL_DOING, self::GOAL_DONE];

    /** Objectifs de la semaine affichés sur le tableau, au plus. */
    public const MAX_GOALS = 3;

    public const DIRECTION_ABOVE = 'above';
    public const DIRECTION_BELOW = 'below';
    public const DIRECTIONS = [self::DIRECTION_ABOVE, self::DIRECTION_BELOW];

    /** Étapes d'une action : statuts de la non-conformité, dans l'ordre. */
    public const ACTION_STEPS = ['open', 'in_progress', 'closed', 'verified'];

    /** Jours ouvrés de la semaine (lundi à vendredi) pour la performance. */
    public const WORKING_DAYS = 5;

    /**
     * Lignes de la croix de sécurité : [première colonne, nombre de cases] ; 3 + 3 + 7 + 7 + 7 + 3 + 1
     * = 31 cases, une par jour du mois.
     */
    private const CROSS_ROWS = [[3, 3], [3, 3], [1, 7], [1, 7], [1, 7], [3, 3], [4, 1]];

    /** Semaine ISO lue (« AAAA-Www »), sinon celle du jour $today (AAAA-MM-JJ). */
    public static function week(mixed $value, string $today): string
    {
        if (is_string($value) && preg_match('/^(\d{4})-W(\d{2})$/', $value, $m) === 1) {
            $monday = (new DateTimeImmutable())->setISODate((int) $m[1], (int) $m[2]);
            if ($monday->format('o-\WW') === $value) {
                return $value;
            }
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $today) ?: new DateTimeImmutable('today');

        return $date->format('o-\WW');
    }

    /** Lundi de la semaine $week (déjà normalisée par week()). */
    public static function monday(string $week): string
    {
        [$year, $number] = explode('-W', $week);

        return (new DateTimeImmutable())->setISODate((int) $year, (int) $number)->format('Y-m-d');
    }

    /**
     * Les $count jours de la semaine à partir du lundi (7 : toute la semaine, 5 : jours ouvrés).
     *
     * @return list<string>
     */
    public static function days(string $week, int $count = 7): array
    {
        $monday = new DateTimeImmutable(self::monday($week));
        $days = [];
        for ($i = 0; $i < $count; $i++) {
            $days[] = $monday->add(new DateInterval('P' . $i . 'D'))->format('Y-m-d');
        }

        return $days;
    }

    /** Semaine décalée de $offset semaines (-1 : précédente, 1 : suivante). */
    public static function shift(string $week, int $offset): string
    {
        $monday = new DateTimeImmutable(self::monday($week));

        return $monday->modify(sprintf('%+d weeks', $offset))->format('o-\WW');
    }

    /** Mois de la croix de sécurité (AAAA-MM) : celui du jeudi de la semaine. */
    public static function month(string $week): string
    {
        return (new DateTimeImmutable(self::monday($week)))->add(new DateInterval('P3D'))->format('Y-m');
    }

    /**
     * Jours du mois $month (AAAA-MM).
     *
     * @return list<string>
     */
    public static function monthDays(string $month): array
    {
        $first = new DateTimeImmutable($month . '-01');
        $days = [];
        for ($i = 0, $n = (int) $first->format('t'); $i < $n; $i++) {
            $days[] = $first->add(new DateInterval('P' . $i . 'D'))->format('Y-m-d');
        }

        return $days;
    }

    /**
     * Place du jour $day (1 à 31) dans la croix : ligne et colonne (1 à 7).
     *
     * @return array{row: int, col: int}
     */
    public static function crossCell(int $day): array
    {
        $index = max(1, min(31, $day));
        foreach (self::CROSS_ROWS as $row => [$first, $count]) {
            if ($index <= $count) {
                return ['row' => $row + 1, 'col' => $first + $index - 1];
            }
            $index -= $count;
        }

        return ['row' => 7, 'col' => 4];
    }

    /**
     * État d'un jour de la croix : un accident l'emporte sur une alerte (incident, presque-accident,
     * situation dangereuse), elle-même sur le jour sûr validé ; un jour passé ou du jour sans rien est
     * à valider, un jour à venir reste vide.
     *
     * @param list<string> $types types d'événements du registre ce jour-là (WorkIncidentRules)
     */
    public static function dayState(string $day, string $today, array $types, bool $validated): string
    {
        foreach ($types as $type) {
            if (WorkIncidentRules::isAccident($type)) {
                return self::STATE_ACCIDENT;
            }
        }
        if ($types !== []) {
            return self::STATE_ALERT;
        }
        if ($day > $today) {
            return self::STATE_FUTURE;
        }

        return $validated ? self::STATE_SAFE : self::STATE_TO_VALIDATE;
    }

    /** Jours sans accident depuis le dernier (date ou null s'il n'y en a aucun), au jour $today. */
    public static function daysWithoutAccident(?string $lastAccident, string $today): ?int
    {
        if ($lastAccident === null) {
            return null;
        }
        $last = DateTimeImmutable::createFromFormat('!Y-m-d', $lastAccident);
        $now = DateTimeImmutable::createFromFormat('!Y-m-d', $today);
        if ($last === false || $now === false) {
            return null;
        }

        return max(0, (int) $last->diff($now)->format('%r%a'));
    }

    /** @return array{color: string, icon: string} */
    public static function stateStyle(string $state): array
    {
        return match ($state) {
            self::STATE_ACCIDENT    => ['color' => 'red', 'icon' => 'ti-ambulance'],
            self::STATE_ALERT       => ['color' => 'orange', 'icon' => 'ti-alert-triangle'],
            self::STATE_SAFE        => ['color' => 'green', 'icon' => 'ti-circle-check'],
            self::STATE_TO_VALIDATE => ['color' => 'secondary', 'icon' => 'ti-help-circle'],
            default                 => ['color' => 'secondary', 'icon' => 'ti-calendar'],
        };
    }

    public static function goalStatus(mixed $value): string
    {
        return in_array($value, self::GOAL_STATUSES, true) ? (string) $value : self::GOAL_TODO;
    }

    /** @return array{color: string, icon: string} */
    public static function goalStyle(string $status): array
    {
        return match (self::goalStatus($status)) {
            self::GOAL_DONE  => ['color' => 'green', 'icon' => 'ti-circle-check'],
            self::GOAL_DOING => ['color' => 'blue', 'icon' => 'ti-progress'],
            default          => ['color' => 'secondary', 'icon' => 'ti-circle-dashed'],
        };
    }

    public static function direction(mixed $value): string
    {
        return in_array($value, self::DIRECTIONS, true) ? (string) $value : self::DIRECTION_ABOVE;
    }

    /** Nombre saisi (virgule décimale acceptée), null si vide, illisible ou hors bornes. */
    public static function number(mixed $value): ?float
    {
        $number = NumberRules::number($value);

        return $number !== null && abs($number) <= NumberRules::MAX_ABS ? $number : null;
    }

    /**
     * Valeur conforme à la cible ? null sans valeur ou sans cible ; au-dessus : valeur >= cible,
     * en dessous : valeur <= cible.
     */
    public static function onTarget(?float $value, ?float $target, string $direction): ?bool
    {
        if ($value === null || $target === null) {
            return null;
        }

        return self::direction($direction) === self::DIRECTION_BELOW ? $value <= $target : $value >= $target;
    }

    /** Étape de l'action (1 à 4) d'après le statut de la non-conformité. */
    public static function actionStep(mixed $status): int
    {
        $index = array_search($status, self::ACTION_STEPS, true);

        return $index === false ? 1 : $index + 1;
    }

    /** Action en retard : échéance passée et action pas encore close. */
    public static function isOverdue(mixed $status, mixed $dueDate, string $today): bool
    {
        $due = WorkIncidentRules::date($dueDate);

        return $due !== null && $due < $today && self::actionStep($status) <= 2;
    }

    /** @return array{color: string, icon: string} */
    public static function actionStyle(int $step): array
    {
        return match ($step) {
            4       => ['color' => 'green', 'icon' => 'ti-rosette-discount-check'],
            3       => ['color' => 'teal', 'icon' => 'ti-circle-check'],
            2       => ['color' => 'blue', 'icon' => 'ti-progress'],
            default => ['color' => 'orange', 'icon' => 'ti-circle-dot'],
        };
    }

    /**
     * Barres de l'histogramme de la semaine : hauteur en pourcentage du maximum (valeurs et cible),
     * couleur verte (cible tenue), rouge (manquée) ou grise (sans cible) ; ligne de la cible.
     *
     * @param array<string, float|null> $values jour => valeur
     * @return array{bars: array<string, array{value: float|null, height: int, color: string}>, target: int|null}
     */
    public static function chart(array $values, ?float $target, string $direction): array
    {
        $numbers = array_filter($values, static fn (?float $value): bool => $value !== null);
        if ($target !== null) {
            $numbers[] = $target;
        }
        $max = $numbers === [] ? 0.0 : max(array_map('abs', $numbers));
        $height = static fn (?float $value): int => $value === null || $max <= 0.0
            ? 0
            : (int) round(abs($value) / $max * 100);
        $bars = [];
        foreach ($values as $day => $value) {
            $ok = self::onTarget($value, $target, $direction);
            $bars[$day] = [
                'value'  => $value,
                'height' => $height($value),
                'color'  => $ok === null ? 'secondary' : ($ok ? 'green' : 'red'),
            ];
        }

        return ['bars' => $bars, 'target' => $target === null ? null : $height($target)];
    }
}
