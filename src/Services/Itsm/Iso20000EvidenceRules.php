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

namespace GlpiPlugin\Grcmanager\Services\Itsm;

/**
 * Issue #1810 : règles des preuves ISO/IEC 20000-1 tirées des données ITIL de GLPI (période, taux,
 * niveau d'un taux, adresse d'une recherche GLPI). Logique pure, sans GLPI : le calcul est dans
 * Iso20000GlpiEvidence.
 */
final class Iso20000EvidenceRules
{
    /** Périodes proposées, en mois. */
    public const PERIODS = [1, 3, 12];
    public const DEFAULT_PERIOD = 3;

    /** Seuils d'un taux : bon à partir de GOOD %, à surveiller à partir de FAIR %, insuffisant en dessous. */
    public const GOOD = 90;
    public const FAIR = 70;

    /** Période demandée (paramètre de l'adresse), ramenée à une période proposée. */
    public static function period(mixed $raw): int
    {
        $months = is_scalar($raw) ? (int) $raw : 0;

        return in_array($months, self::PERIODS, true) ? $months : self::DEFAULT_PERIOD;
    }

    /** Date relative comprise par la recherche de GLPI (Html::computeGenerationDate), par exemple « -3MONTH ». */
    public static function relativeDate(int $months): string
    {
        return '-' . $months . 'MONTH';
    }

    /** Début de la période, au format de la base, compté depuis $now (horodatage). */
    public static function periodStart(int $months, int $now): string
    {
        return date('Y-m-d H:i:s', (int) strtotime('-' . $months . ' months', $now));
    }

    /** Taux entier en %, ou null s'il n'y a rien à mesurer. */
    public static function rate(int $part, int $total): ?int
    {
        if ($total <= 0) {
            return null;
        }

        return (int) round(100 * max(0, min($part, $total)) / $total);
    }

    /** Niveau d'un taux pour la couleur du badge : success, warning, danger, ou secondary sans mesure. */
    public static function level(?int $rate): string
    {
        return match (true) {
            $rate === null     => 'secondary',
            $rate >= self::GOOD => 'success',
            $rate >= self::FAIR => 'warning',
            default             => 'danger',
        };
    }

    /**
     * Adresse d'une recherche GLPI : $searchUrl suivi des critères, chacun [option, type, valeur],
     * reliés par ET. La recherche repart de zéro (reset) pour ne pas mêler les critères enregistrés.
     *
     * @param list<array{0: int, 1: string, 2: int|string}> $criteria
     */
    public static function searchUrl(string $searchUrl, array $criteria): string
    {
        $query = ['reset' => 'reset', 'criteria' => []];
        foreach ($criteria as [$field, $searchtype, $value]) {
            $query['criteria'][] = [
                'link'       => 'AND',
                'field'      => $field,
                'searchtype' => $searchtype,
                'value'      => $value,
            ];
        }

        return $searchUrl . (str_contains($searchUrl, '?') ? '&' : '?') . http_build_query($query);
    }
}
