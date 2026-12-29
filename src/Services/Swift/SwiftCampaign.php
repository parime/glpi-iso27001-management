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

namespace GlpiPlugin\Grcmanager\Services\Swift;

/**
 * Issue #1886 : campagne d'attestation annuelle de Swift, sans dépendance à GLPI. Par défaut du 1er
 * juillet au 31 décembre, dates données par https://nhimg.org/swift-customer-security-programme-guide et
 * https://www.encryptionconsulting.com/compliance-hub/frameworks/swift-cscf/ ; l'organisation peut les
 * changer dans la configuration.
 */
final class SwiftCampaign
{
    public const DEFAULT_OPENING = '07-01';
    public const DEFAULT_CLOSING = '12-31';

    /** Attestation de la campagne enregistrée. */
    public const DONE = 'done';
    /** Campagne ouverte, attestation à faire. */
    public const OPEN = 'open';
    /** Campagne terminée sans attestation enregistrée. */
    public const MISSED = 'missed';

    /** Jour et mois au format MM-JJ, null si ce jour n'existe pas chaque année. */
    public static function dayOfYear(mixed $month, mixed $day): ?string
    {
        if (!is_numeric($month) || !is_numeric($day) || !checkdate((int) $month, (int) $day, 2025)) {
            return null;
        }

        return sprintf('%02d-%02d', (int) $month, (int) $day);
    }

    /**
     * Réglages lisibles : ouverture avant clôture, sinon les dates par défaut.
     *
     * @return array{opening: string, closing: string}
     */
    public static function settings(mixed $opening, mixed $closing): array
    {
        $dates = [];
        foreach ([$opening, $closing] as $date) {
            $parts = is_string($date) ? explode('-', $date) : [];
            $dates[] = count($parts) === 2 ? self::dayOfYear($parts[0], $parts[1]) : null;
        }
        if ($dates[0] === null || $dates[1] === null || $dates[0] >= $dates[1]) {
            return ['opening' => self::DEFAULT_OPENING, 'closing' => self::DEFAULT_CLOSING];
        }

        return ['opening' => $dates[0], 'closing' => $dates[1]];
    }

    /** Date AAAA-MM-JJ valide, null sinon. */
    public static function date(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
    }

    /**
     * Dernière campagne ouverte à cette date, et où en est l'attestation.
     *
     * @param array{opening: string, closing: string} $settings
     * @return array{year: int, opens: string, closes: string, next_opens: string, state: string, days_left: int}
     */
    public static function state(array $settings, ?string $attestedOn, string $today): array
    {
        $year = (int) substr($today, 0, 4);
        if ($today < $year . '-' . $settings['opening']) {
            $year--;
        }
        $opens = $year . '-' . $settings['opening'];
        $closes = $year . '-' . $settings['closing'];
        $done = $attestedOn !== null && $attestedOn >= $opens;

        return [
            'year'       => $year,
            'opens'      => $opens,
            'closes'     => $closes,
            'next_opens' => ($year + 1) . '-' . $settings['opening'],
            'state'      => $done ? self::DONE : ($today <= $closes ? self::OPEN : self::MISSED),
            'days_left'  => max(0, (int) round((strtotime($closes . ' UTC') - strtotime($today . ' UTC')) / 86400)),
        ];
    }
}
