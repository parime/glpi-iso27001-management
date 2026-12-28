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

namespace GlpiPlugin\Grcmanager\Services\Control;

/**
 * Issue #1813 : état de la qualification SecNumCloud d'un fournisseur, d'après la case « prestataire
 * qualifié » et la date de fin de qualification saisies sur sa fiche. PHP pur.
 *
 * L'annexe 2 du référentiel (b et c) recommande au client de choisir un prestataire de la liste des
 * prestataires qualifiés de l'ANSSI et d'exiger une prestation qualifiée ; 19.1 g) lui ouvre une
 * résiliation sans pénalité si la qualification est perdue : la fin de validité se suit donc.
 */
final class SecNumCloudQualificationRules
{
    /** Alerte ouverte ce nombre de jours avant la fin de la qualification. */
    public const WARN_DAYS = 90;

    public const STATE_NONE = 'none';
    public const STATE_NO_END = 'no_end';
    public const STATE_VALID = 'valid';
    public const STATE_EXPIRING = 'expiring';
    public const STATE_EXPIRED = 'expired';

    /** Date AAAA-MM-JJ valide, ou null (vide, mal formée ou impossible). */
    public static function normalizeDate(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = substr(trim($value), 0, 10);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }

    /**
     * État de la qualification au jour $today (AAAA-MM-JJ).
     */
    public static function state(bool $qualified, ?string $end, string $today, int $warnDays = self::WARN_DAYS): string
    {
        if (!$qualified) {
            return self::STATE_NONE;
        }
        $end = self::normalizeDate($end);
        if ($end === null) {
            return self::STATE_NO_END;
        }
        if ($end < $today) {
            return self::STATE_EXPIRED;
        }

        return $end <= self::addDays($today, $warnDays) ? self::STATE_EXPIRING : self::STATE_VALID;
    }

    /** Une alerte (ticket) est due : qualification bientôt finie ou finie. */
    public static function alertDue(string $state): bool
    {
        return in_array($state, [self::STATE_EXPIRING, self::STATE_EXPIRED], true);
    }

    /** Dernière date de fin qui déclenche l'alerte au jour $today. */
    public static function alertLimit(string $today, int $warnDays = self::WARN_DAYS): string
    {
        return self::addDays($today, $warnDays);
    }

    /** Jours restants jusqu'à $end (négatif si passée). */
    public static function daysLeft(string $end, string $today): int
    {
        return (int) round((strtotime($end . ' 00:00:00 UTC') - strtotime($today . ' 00:00:00 UTC')) / 86400);
    }

    private static function addDays(string $date, int $days): string
    {
        return gmdate('Y-m-d', strtotime($date . ' 00:00:00 UTC') + $days * 86400);
    }
}
