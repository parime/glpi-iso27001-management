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

use DateTimeImmutable;

/**
 * Issue #1832 : règles du tableau QRQC d'équipe, en PHP pur (testées sans GLPI).
 *
 * - semaine affichée : son lundi (AAAA-MM-JJ), numéro ISO, semaine précédente et suivante ;
 * - croix de sécurité du mois : 31 cases sur 7 colonnes, lignes de 3, 3, 7, 7, 7, 3 puis 1 jour ;
 *   état de chaque jour (accident, alerte, jour sûr, à valider, futur) d'après le registre des
 *   accidents du travail (WorkIncidentRules) et les jours validés au tableau ;
 * - jours sans accident depuis le dernier accident, ou depuis la date de départ du tableau ;
 * - actions de l'équipe : non-conformités en quatre états (à lancer, en cours, fait, efficacité
 *   vérifiée), en retard si l'échéance est passée, gardées d'une semaine à l'autre tant qu'elles
 *   sont ouvertes.
 */
final class QrqcRules
{
    /** États d'un jour de la croix. */
    public const DAY_ACCIDENT = 'accident';
    public const DAY_ALERT = 'alert';
    public const DAY_SAFE = 'safe';
    public const DAY_OPEN = 'open';
    public const DAY_FUTURE = 'future';

    /** Boutons de la zone Sécurité : type de fiche créée dans le registre. */
    public const EVENT_ACCIDENT = 'accident';
    public const EVENT_NEAR_MISS = 'near_miss';
    public const EVENT_DANGEROUS = 'dangerous';

    public const EVENT_TYPES = [
        self::EVENT_ACCIDENT  => WorkIncidentRules::TYPE_NO_LOST_TIME,
        self::EVENT_NEAR_MISS => WorkIncidentRules::TYPE_NEAR_MISS,
        self::EVENT_DANGEROUS => WorkIncidentRules::TYPE_DANGEROUS_SITUATION,
    ];

    /** États d'une action (statuts des non-conformités), dans l'ordre de l'avancement. */
    public const ACTION_TODO = 'open';
    public const ACTION_DOING = 'in_progress';
    public const ACTION_DONE = 'closed';
    public const ACTION_VERIFIED = 'verified';

    public const ACTION_STATUSES = [self::ACTION_TODO, self::ACTION_DOING, self::ACTION_DONE, self::ACTION_VERIFIED];

    /** Nombre de jours de chaque ligne de la croix, centrée sur 7 colonnes. */
    public const CROSS_ROWS = [3, 3, 7, 7, 7, 3, 1];
    public const CROSS_COLUMNS = 7;

    /** Date AAAA-MM-JJ valide, null sinon. */
    public static function date(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year) ? $value : null;
    }

    /** Lundi de la semaine qui contient $value (AAAA-MM-JJ), sinon celui de la semaine de $today. */
    public static function monday(mixed $value, string $today): string
    {
        $date = new DateTimeImmutable(self::date($value) ?? $today);

        return $date->modify('-' . ((int) $date->format('N') - 1) . ' days')->format('Y-m-d');
    }

    /** Lundi décalé de $weeks semaines. */
    public static function shiftWeek(string $monday, int $weeks): string
    {
        return (new DateTimeImmutable($monday))->modify(sprintf('%+d weeks', $weeks))->format('Y-m-d');
    }

    /** Jour décalé de $days jours. */
    public static function shiftDay(string $date, int $days): string
    {
        return (new DateTimeImmutable($date))->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    /** Numéro ISO de la semaine. */
    public static function weekNumber(string $monday): int
    {
        return (int) (new DateTimeImmutable($monday))->format('W');
    }

    /**
     * Mois de la croix affichée avec la semaine : celui de son jeudi (comme la semaine ISO).
     *
     * @return array{year: int, month: int, days: int}
     */
    public static function crossMonth(string $monday): array
    {
        $thursday = new DateTimeImmutable(self::shiftDay($monday, 3));

        return [
            'year'  => (int) $thursday->format('Y'),
            'month' => (int) $thursday->format('n'),
            'days'  => (int) $thursday->format('t'),
        ];
    }

    /**
     * Cases de la croix : une ligne par élément de CROSS_ROWS, 7 colonnes, numéro du jour ou null.
     *
     * @return list<list<int|null>>
     */
    public static function crossLayout(): array
    {
        $rows = [];
        $day = 1;
        foreach (self::CROSS_ROWS as $count) {
            $start = intdiv(self::CROSS_COLUMNS - $count, 2);
            $row = array_fill(0, self::CROSS_COLUMNS, null);
            for ($column = $start; $column < $start + $count; $column++) {
                $row[$column] = $day++;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * État d'un jour : accident ou alerte d'après le registre, jour sûr validé, futur, ou à valider.
     * Un accident l'emporte sur une alerte, une alerte sur une validation.
     *
     * @param array<string, true> $accidents jours (AAAA-MM-JJ) avec un accident
     * @param array<string, true> $alerts jours avec un incident, un presque-accident ou une situation dangereuse
     * @param array<string, true> $safe jours validés au tableau
     */
    public static function dayState(string $day, string $today, array $accidents, array $alerts, array $safe): string
    {
        return match (true) {
            isset($accidents[$day])   => self::DAY_ACCIDENT,
            isset($alerts[$day])      => self::DAY_ALERT,
            strcmp($day, $today) > 0  => self::DAY_FUTURE,
            isset($safe[$day])        => self::DAY_SAFE,
            default                   => self::DAY_OPEN,
        };
    }

    /**
     * Croix du mois : cases avec leur date et leur état, et compteurs par état.
     *
     * @param array<string, true> $accidents
     * @param array<string, true> $alerts
     * @param array<string, true> $safe
     * @return array{rows: list<list<array{day: int, date: string, state: string, today: bool}|null>>,
     *     counts: array<string, int>}
     */
    public static function cross(
        int $year,
        int $month,
        string $today,
        array $accidents,
        array $alerts,
        array $safe
    ): array {
        $days = (int) (new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)))->format('t');
        $counts = array_fill_keys([self::DAY_SAFE, self::DAY_ALERT, self::DAY_ACCIDENT], 0);
        $rows = [];
        foreach (self::crossLayout() as $layoutRow) {
            $row = [];
            foreach ($layoutRow as $day) {
                if ($day === null || $day > $days) {
                    $row[] = null;
                    continue;
                }
                $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
                $state = self::dayState($date, $today, $accidents, $alerts, $safe);
                if (isset($counts[$state])) {
                    $counts[$state]++;
                }
                $row[] = ['day' => $day, 'date' => $date, 'state' => $state, 'today' => $date === $today];
            }
            $rows[] = $row;
        }

        return ['rows' => $rows, 'counts' => $counts];
    }

    /**
     * Jours sans accident à $today : depuis le dernier accident passé, sinon depuis la date de départ
     * du tableau. null sans l'un ni l'autre.
     *
     * @return array{days: int, since: string, accident: bool}|null
     */
    public static function daysWithoutAccident(string $today, ?string $lastAccident, ?string $start): ?array
    {
        $reference = $lastAccident ?? $start;
        if ($reference === null || strcmp($reference, $today) > 0) {
            return null;
        }
        $days = (int) (new DateTimeImmutable($reference))->diff(new DateTimeImmutable($today))->days;

        return ['days' => $days, 'since' => $reference, 'accident' => $lastAccident !== null];
    }

    /** Bouton de la zone Sécurité connu, sinon chaîne vide. */
    public static function eventButton(mixed $value): string
    {
        return is_string($value) && isset(self::EVENT_TYPES[$value]) ? $value : '';
    }

    /** Une fiche du registre de ce type colore-t-elle le jour en rouge (accident) ? */
    public static function isAccident(string $type): bool
    {
        return WorkIncidentRules::isAccident($type);
    }

    /** État d'action connu, sinon chaîne vide. */
    public static function actionStatus(mixed $value): string
    {
        return in_array($value, self::ACTION_STATUSES, true) ? (string) $value : '';
    }

    /** État suivant d'une action, chaîne vide après « efficacité vérifiée ». */
    public static function nextActionStatus(string $status): string
    {
        $index = array_search($status, self::ACTION_STATUSES, true);
        if ($index === false) {
            return self::ACTION_DOING;
        }

        return self::ACTION_STATUSES[$index + 1] ?? '';
    }

    /** Avancement d'une action en quarts (1 à 4), pour le camembert. */
    public static function actionQuarters(string $status): int
    {
        $index = array_search($status, self::ACTION_STATUSES, true);

        return $index === false ? 1 : $index + 1;
    }

    /** Action ouverte (à lancer ou en cours) ? */
    public static function isOpenAction(string $status): bool
    {
        return in_array($status, [self::ACTION_TODO, self::ACTION_DOING], true)
            || self::actionStatus($status) === '';
    }

    /** Action ouverte dont l'échéance est passée ? */
    public static function isOverdue(string $status, ?string $due, string $today): bool
    {
        $due = self::date($due);

        return $due !== null && self::isOpenAction($status) && strcmp($due, $today) < 0;
    }

    /**
     * Action montrée la semaine du lundi $monday : créée au plus tard le dimanche, et encore ouverte,
     * ou terminée cette semaine ou après. Les actions ouvertes suivent ainsi de semaine en semaine.
     */
    public static function showInWeek(string $status, ?string $created, ?string $closed, string $monday): bool
    {
        $sunday = self::shiftDay($monday, 6);
        $createdDay = self::date(substr((string) $created, 0, 10));
        if ($createdDay !== null && strcmp($createdDay, $sunday) > 0) {
            return false;
        }
        if (self::isOpenAction($status)) {
            return true;
        }
        $closedDay = self::date(substr((string) $closed, 0, 10));

        return $closedDay === null || strcmp($closedDay, $monday) >= 0;
    }

    /** Texte saisi au tableau : espaces retirés, $max caractères au plus. */
    public static function text(mixed $value, int $max = 255): string
    {
        return is_scalar($value) ? mb_substr(trim((string) $value), 0, $max) : '';
    }
}
