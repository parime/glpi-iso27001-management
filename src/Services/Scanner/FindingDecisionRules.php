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

namespace GlpiPlugin\Grcmanager\Services\Scanner;

use GlpiPlugin\Grcmanager\Services\Waiver\WaiverRules;

/**
 * Issue #2012 : décision prise sur un constat de scanner ou de test d'intrusion, règles pures.
 *
 * - Risque accepté : porté par une dérogation (registre des dérogations), donc motivé, daté, approuvé par
 *   une autre personne que le demandeur et limité dans le temps. Tant qu'elle n'est pas approuvée, ou
 *   dès que sa date de fin est passée, le constat est à traiter.
 * - Faux positif : motivé, signé et daté sur le constat lui-même ; aucun risque n'est accepté.
 *
 * L'état se calcule à la lecture : aucune tâche ne change un constat.
 */
final class FindingDecisionRules
{
    public const NONE = '';
    public const REQUESTED = 'requested';
    public const ACCEPTED = 'accepted';
    public const EXPIRED = 'expired';
    public const REJECTED = 'rejected';
    public const FALSE_POSITIVE = 'false_positive';

    /** États affichés comme filtres et compteurs de la page. */
    public const COUNTED = [self::ACCEPTED, self::REQUESTED, self::EXPIRED, self::FALSE_POSITIVE];

    /** États où une nouvelle décision peut être prise. */
    public const DECIDABLE = [self::NONE, self::EXPIRED, self::REJECTED];

    /**
     * @param array<string, mixed>|null $waiver dérogation liée (status, date_end, is_deleted)
     */
    public static function state(bool $falsePositive, ?array $waiver, string $today): string
    {
        if ($falsePositive) {
            return self::FALSE_POSITIVE;
        }
        if ($waiver === null || (int) ($waiver['is_deleted'] ?? 0) === 1) {
            return self::NONE;
        }
        $end = $waiver['date_end'] ?? null;
        $end = $end === null ? null : substr((string) $end, 0, 10);

        return match (WaiverRules::state((string) ($waiver['status'] ?? ''), $end, $today)) {
            WaiverRules::STATE_ACTIVE, WaiverRules::STATE_EXPIRING => self::ACCEPTED,
            WaiverRules::STATE_EXPIRED    => self::EXPIRED,
            WaiverRules::STATUS_REQUESTED => self::REQUESTED,
            WaiverRules::STATUS_REJECTED  => self::REJECTED,
            default                       => self::NONE,
        };
    }

    public static function canDecide(string $state): bool
    {
        return in_array($state, self::DECIDABLE, true);
    }

    /** Date de révision d'un risque accepté : obligatoire et à venir. */
    public static function isReviewDate(?string $date, string $today): bool
    {
        return $date !== null && $date > $today;
    }

    /** Gravité de la non-conformité proposée pour un constat. */
    public static function nonconformitySeverity(string $level): string
    {
        return match ($level) {
            ScannerReports::SEVERITY_CRITICAL => 'critical',
            ScannerReports::SEVERITY_HIGH     => 'major',
            default                           => 'minor',
        };
    }
}
