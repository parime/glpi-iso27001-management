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

namespace GlpiPlugin\Grcmanager\Services\Privacy;

use DateTimeImmutable;

/**
 * Issue #1907 : durées de conservation en jours, mois ou années, sans plafond, et calcul des échéances
 * (sans dépendance à GLPI, testé unitairement).
 *
 * Fin de mois : une échéance qui tomberait un jour absent du mois d'arrivée est ramenée au dernier jour
 * de ce mois (31 janvier + 1 mois = 28 ou 29 février ; 29 février + 1 an = 28 février). Une donnée est
 * à échéance le jour même de cette date.
 */
final class RetentionPeriod
{
    public const DAY = 'day';
    public const MONTH = 'month';
    public const YEAR = 'year';

    public const UNITS = [self::DAY, self::MONTH, self::YEAR];

    /** Sort final, toujours une proposition : rien n'est exécuté par le plugin. */
    public const ACTIONS = ['review', 'delete', 'anonymize', 'archive'];

    /** Données GLPI listées par une ligne du référentiel => type d'objet GLPI. */
    public const SOURCES = ['ticket' => 'Ticket', 'user' => 'User', 'document' => 'Document'];

    public const EXCEPTION_REASONS = ['litigation', 'legal_hold', 'legal_obligation', 'other'];

    /** Limite technique de la colonne, pas une limite de durée. */
    private const MAX_VALUE = 2147483647;

    /** Au-delà (environ 10 000 ans), l'échéance sort du calendrier. */
    private const MAX_DAYS = 3652059;

    /**
     * Durée saisie : entier positif, null si vide (durée à fixer), false si la saisie n'est pas une durée.
     */
    public static function normalizeValue(mixed $value): int|false|null
    {
        $text = is_scalar($value) ? trim((string) $value) : '';
        if ($text === '') {
            return null;
        }
        if (!ctype_digit($text) || strlen($text) > 10) {
            return false;
        }
        $number = (int) $text;

        return $number >= 1 && $number <= self::MAX_VALUE ? $number : false;
    }

    /**
     * Valeur connue du catalogue, sinon $default.
     *
     * @param list<string> $catalog
     */
    public static function oneOf(mixed $value, array $catalog, string $default): string
    {
        return is_string($value) && in_array($value, $catalog, true) ? $value : $default;
    }

    /** Lien vers le texte de référence : vide, ou adresse http(s) complète. */
    public static function isValidUrl(string $url): bool
    {
        return $url === ''
            || (preg_match('#^https?://#i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false);
    }

    /**
     * Date d'échéance (AAAA-MM-JJ) d'une donnée dont la conservation commence à $start, null si elle
     * tombe après l'an 9999.
     */
    public static function dueDate(string $start, int $value, string $unit): ?string
    {
        if ($unit === self::DAY) {
            return $value > self::MAX_DAYS ? null : self::shiftDays($start, $value);
        }

        return self::shiftMonths($start, $unit === self::YEAR ? $value * 12 : $value);
    }

    /**
     * Point de départ le plus récent dont l'échéance est atteinte le jour $today : une donnée est à
     * échéance si et seulement si son point de départ est à cette date ou avant. Null si aucune date du
     * calendrier ne convient.
     */
    public static function latestDueStart(string $today, int $value, string $unit): ?string
    {
        if ($unit === self::DAY) {
            return $value > self::MAX_DAYS ? null : self::shiftDays($today, -$value);
        }
        $start = self::shiftMonths($today, -($unit === self::YEAR ? $value * 12 : $value));
        if ($start === null) {
            return null;
        }
        // Fin de mois : le 28 février, les données du 28 au 31 janvier (1 mois) arrivent ensemble à échéance.
        $next = self::shiftDays($start, 1);
        while ($next !== null && (string) self::dueDate($next, $value, $unit) <= $today) {
            $start = $next;
            $next = self::shiftDays($start, 1);
        }

        return $start;
    }

    private static function shiftDays(string $date, int $days): ?string
    {
        return self::inCalendar((new DateTimeImmutable($date))->modify(sprintf('%+d days', $days)));
    }

    private static function shiftMonths(string $date, int $months): ?string
    {
        [$year, $month, $day] = array_map('intval', explode('-', $date));
        $total = $year * 12 + $month - 1 + $months;
        $targetYear = intdiv($total, 12);
        if ($targetYear < 1000 || $targetYear > 9999) {
            return null;
        }
        $first = new DateTimeImmutable(sprintf('%04d-%02d-01', $targetYear, $total % 12 + 1));

        return $first->format('Y-m-') . sprintf('%02d', min($day, (int) $first->format('t')));
    }

    private static function inCalendar(DateTimeImmutable|false $date): ?string
    {
        if ($date === false) {
            return null;
        }
        $year = (int) $date->format('Y');

        return $year < 1000 || $year > 9999 ? null : $date->format('Y-m-d');
    }
}
