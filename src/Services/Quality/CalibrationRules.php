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
 * Issue #1507 (lot 4) : règles des équipements de surveillance et de mesure (ISO 9001, 7.1.5), sans
 * accès à la base. Un matériel du parc devient un équipement de mesure quand il a un plan
 * d'étalonnage (périodicité, délai d'alerte, prochaine échéance) ; chaque étalonnage ou vérification
 * enregistré a un résultat et recalcule l'échéance.
 */
final class CalibrationRules
{
    public const RESULT_CONFORMING = 'conforming';
    public const RESULT_NONCONFORMING = 'nonconforming';
    public const RESULT_ADJUSTED = 'adjusted';

    public const RESULTS = [self::RESULT_CONFORMING, self::RESULT_NONCONFORMING, self::RESULT_ADJUSTED];

    public const KIND_CALIBRATION = 'calibration';
    public const KIND_VERIFICATION = 'verification';

    public const KINDS = [self::KIND_CALIBRATION, self::KIND_VERIFICATION];

    /** Pas d'échéance connue : plan sans date ni étalonnage. */
    public const STATUS_NONE = 'none';
    public const STATUS_OK = 'ok';
    public const STATUS_DUE_SOON = 'due_soon';
    public const STATUS_OVERDUE = 'overdue';
    /** Dernier étalonnage non conforme : l'équipement ne doit pas servir tant qu'il n'est pas repris. */
    public const STATUS_NONCONFORMING = 'nonconforming';

    public const STATUSES = [
        self::STATUS_NONCONFORMING, self::STATUS_OVERDUE, self::STATUS_DUE_SOON, self::STATUS_OK, self::STATUS_NONE,
    ];

    public const DEFAULT_PERIODICITY = 12;
    public const MAX_PERIODICITY = 120;
    public const DEFAULT_ALERT_DAYS = 30;
    public const MAX_ALERT_DAYS = 365;

    /** Un équipement toujours en retard est rappelé au plus une fois par période (jours). */
    public const REMINDER_DAYS = 30;

    /** Périodicité en mois, entre 1 et 120 ; 12 par défaut (valeur vide ou invalide). */
    public static function periodicity(mixed $months): int
    {
        $value = is_numeric($months) ? (int) $months : 0;

        return $value <= 0 ? self::DEFAULT_PERIODICITY : min($value, self::MAX_PERIODICITY);
    }

    /** Délai d'alerte avant l'échéance, en jours, entre 0 et 365 ; 30 par défaut (valeur vide). */
    public static function alertDays(mixed $days): int
    {
        if (!is_numeric($days)) {
            return self::DEFAULT_ALERT_DAYS;
        }

        return max(0, min((int) $days, self::MAX_ALERT_DAYS));
    }

    /** Date au format AAAA-MM-JJ si elle existe, null sinon. */
    public static function date(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = substr(trim($value), 0, 10);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }

    public static function result(mixed $value): string
    {
        return in_array($value, self::RESULTS, true) ? (string) $value : self::RESULT_CONFORMING;
    }

    public static function kind(mixed $value): string
    {
        return in_array($value, self::KINDS, true) ? (string) $value : self::KIND_CALIBRATION;
    }

    /**
     * Échéance suivante : date de l'étalonnage plus la périodicité. Un 31 suivi d'un mois plus court
     * donne le dernier jour de ce mois (31 janvier + 1 mois : 28 ou 29 février).
     */
    public static function nextDue(string $date, int $months): ?string
    {
        $start = self::date($date);
        if ($start === null) {
            return null;
        }
        $months = self::periodicity($months);
        $day = (int) substr($start, 8, 2);
        $first = (new \DateTimeImmutable(substr($start, 0, 8) . '01'))->modify('+' . $months . ' months');
        $last = (int) $first->format('t');

        return $first->format('Y-m-') . sprintf('%02d', min($day, $last));
    }

    /**
     * Échéance retenue pour un étalonnage : celle saisie (certificat qui fixe sa propre validité), si
     * elle suit la date de l'étalonnage, sinon la date plus la périodicité.
     */
    public static function dueFor(string $date, mixed $given, int $months): ?string
    {
        $given = self::date($given);
        $start = self::date($date);
        if ($given !== null && $start !== null && strcmp($given, $start) > 0) {
            return $given;
        }

        return self::nextDue($date, $months);
    }

    /**
     * Statut de l'équipement le jour $today : non conforme (dernier résultat), en retard, bientôt dû
     * (dans le délai d'alerte), à jour.
     */
    public static function status(?string $nextDue, string $today, int $alertDays, string $lastResult = ''): string
    {
        if ($lastResult === self::RESULT_NONCONFORMING) {
            return self::STATUS_NONCONFORMING;
        }
        $nextDue = self::date($nextDue);
        if ($nextDue === null) {
            return self::STATUS_NONE;
        }
        if (strcmp($nextDue, $today) < 0) {
            return self::STATUS_OVERDUE;
        }
        $limit = (new \DateTimeImmutable($today))->modify('+' . self::alertDays($alertDays) . ' days');

        return strcmp($nextDue, $limit->format('Y-m-d')) <= 0 ? self::STATUS_DUE_SOON : self::STATUS_OK;
    }

    /** Jours restants avant l'échéance (négatif : jours de retard), null sans échéance. */
    public static function daysLeft(?string $nextDue, string $today): ?int
    {
        $nextDue = self::date($nextDue);
        $today = self::date($today);
        if ($nextDue === null || $today === null) {
            return null;
        }
        $diff = (new \DateTimeImmutable($today))->diff(new \DateTimeImmutable($nextDue));

        return (int) $diff->days * ($diff->invert === 1 ? -1 : 1);
    }

    /**
     * L'alerte part-elle ? Seulement pour un équipement bientôt dû ou en retard : à chaque changement
     * de statut, puis au plus une fois tous les REMINDER_DAYS jours tant qu'il reste dans ce statut.
     */
    public static function shouldAlert(string $status, string $lastStatus, ?string $lastDate, string $today): bool
    {
        if (!in_array($status, [self::STATUS_DUE_SOON, self::STATUS_OVERDUE], true)) {
            return false;
        }
        $lastDate = self::date($lastDate);
        if ($status !== $lastStatus || $lastDate === null) {
            return true;
        }
        $days = self::daysLeft($lastDate, $today);

        return $days !== null && -$days >= self::REMINDER_DAYS;
    }

    /** Un résultat non conforme propose une non-conformité. */
    public static function needsNonconformity(string $result): bool
    {
        return $result === self::RESULT_NONCONFORMING;
    }

    /**
     * Couleur et icône Tabler du statut (badges bg-<couleur>-subtle text-<couleur>-emphasis).
     *
     * @return array{color: string, icon: string}
     */
    public static function statusStyle(string $status): array
    {
        return match ($status) {
            self::STATUS_NONCONFORMING => ['color' => 'red', 'icon' => 'ti-circle-x'],
            self::STATUS_OVERDUE  => ['color' => 'red', 'icon' => 'ti-alert-octagon'],
            self::STATUS_DUE_SOON => ['color' => 'orange', 'icon' => 'ti-clock-exclamation'],
            self::STATUS_OK       => ['color' => 'green', 'icon' => 'ti-circle-check'],
            default               => ['color' => 'secondary', 'icon' => 'ti-help-circle'],
        };
    }

    /** @return array{color: string, icon: string} */
    public static function resultStyle(string $result): array
    {
        return match ($result) {
            self::RESULT_NONCONFORMING => ['color' => 'red', 'icon' => 'ti-circle-x'],
            self::RESULT_ADJUSTED      => ['color' => 'blue', 'icon' => 'ti-adjustments'],
            default                    => ['color' => 'green', 'icon' => 'ti-circle-check'],
        };
    }
}
