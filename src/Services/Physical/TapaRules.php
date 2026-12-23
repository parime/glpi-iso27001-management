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

namespace GlpiPlugin\Grcmanager\Services\Physical;

/**
 * Issue #1509 : règles de la certification TAPA FSR d'un site, PHP pur.
 *
 * Seuls des faits publiés par TAPA dans son document public « FSR 2023 Certification Framework
 * Document » sont repris ici, sans aucun texte des exigences (réservé aux membres TAPA) :
 * https://tapa.memberclicks.net/assets/2023_FSR-TSR_Standards/2023-Standards-Final/
 *     FSR%202023%20Certification%20Framework%20Document%20%28Watermark%29.pdf
 *
 * - niveaux A (protection renforcée), B (modérée) et C (standard) ;
 * - certification mono-site ou multi-site (niveaux A, B ou C, audit par un organisme), ou
 *   auto-certification (niveau C seulement, mono-site : le multi-site n'est pas auto-certifiable) ;
 * - certificat valable trois ans sans prolongation ; ré-audit conseillé trois mois avant la fin ;
 * - audits intermédiaires aux 1er et 2e anniversaires, remis au plus tard 30 jours après ;
 * - action corrective (SCAR) : réponse sous 10 jours ouvrés, clôture sous 60 jours au plus.
 */
final class TapaRules
{
    public const LEVEL_A = 'A';
    public const LEVEL_B = 'B';
    public const LEVEL_C = 'C';

    /** Du plus exigeant au moins exigeant. */
    public const LEVELS = [self::LEVEL_A, self::LEVEL_B, self::LEVEL_C];

    public const SCHEME_SINGLE_SITE = 'single_site';
    public const SCHEME_MULTI_SITE = 'multi_site';
    public const SCHEME_SELF = 'self_certification';

    public const SCHEMES = [self::SCHEME_SINGLE_SITE, self::SCHEME_MULTI_SITE, self::SCHEME_SELF];

    /** Durée de validité du certificat, sans prolongation. */
    public const VALIDITY_YEARS = 3;

    /** Ré-audit de certification conseillé ce nombre de mois avant la fin du certificat. */
    public const RECERTIFICATION_ADVANCE_MONTHS = 3;

    /** Audits intermédiaires : anniversaires du certificat concernés. */
    public const INTERIM_ANNIVERSARIES = [1, 2];

    /** Remise de l'audit intermédiaire au plus tard ce nombre de jours après l'anniversaire. */
    public const INTERIM_SUBMISSION_DAYS = 30;

    /** Action corrective (SCAR) : délai de réponse en jours ouvrés. */
    public const SCAR_RESPONSE_BUSINESS_DAYS = 10;

    /** Action corrective (SCAR) : délai maximal de clôture en jours, sauf dérogation. */
    public const SCAR_MAX_DAYS = 60;

    /** Échéance proche : ce nombre de jours avant. */
    public const DUE_SOON_DAYS = 30;

    public const WARNING_SELF_LEVEL = 'self_certification_level_c_only';

    public const MILESTONE_INTERIM = 'interim_audit';
    public const MILESTONE_RECERTIFICATION = 'recertification';
    public const MILESTONE_EXPIRY = 'expiry';

    public const STATE_DONE = 'done';
    public const STATE_UPCOMING = 'upcoming';
    public const STATE_DUE_SOON = 'due_soon';
    public const STATE_OVERDUE = 'overdue';

    public const MAX_VERSION_LENGTH = 32;
    public const MAX_NUMBER_LENGTH = 64;

    public static function normalizeLevel(mixed $value): string
    {
        $level = strtoupper(trim(is_scalar($value) ? (string) $value : ''));

        return in_array($level, self::LEVELS, true) ? $level : '';
    }

    public static function normalizeScheme(mixed $value): string
    {
        $scheme = is_scalar($value) ? (string) $value : '';

        return in_array($scheme, self::SCHEMES, true) ? $scheme : '';
    }

    public static function cleanShortText(mixed $value, int $max): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', is_scalar($value) ? (string) $value : '') ?? '');

        return mb_substr($text, 0, $max);
    }

    /**
     * Le niveau visé est-il possible avec ce mode de certification ? L'auto-certification ne mène
     * qu'au niveau C.
     */
    public static function isAllowed(string $level, string $scheme): bool
    {
        return $scheme !== self::SCHEME_SELF || $level === '' || $level === self::LEVEL_C;
    }

    /**
     * Fin de validité du certificat émis le $certificateDate (Y-m-d), ou null.
     */
    public static function expiryDate(?string $certificateDate): ?string
    {
        return self::addMonths($certificateDate, self::VALIDITY_YEARS * 12);
    }

    /**
     * Jalons d'un certificat : audits intermédiaires (anniversaire, remise au plus tard), ré-audit
     * conseillé et fin de validité, avec leur état à $today. Un audit intermédiaire est fait quand
     * une évaluation terminée du site est datée entre le jalon précédent (exclu) et sa remise
     * (incluse).
     *
     * @param list<string> $completedAssessmentDates dates (Y-m-d) des évaluations terminées du site
     * @return list<array{type: string, number: int, date: string, deadline: string, state: string}>
     */
    public static function milestones(?string $certificateDate, array $completedAssessmentDates, string $today): array
    {
        $expiry = self::expiryDate($certificateDate);
        if ($certificateDate === null || $expiry === null) {
            return [];
        }
        $milestones = [];
        $previous = $certificateDate;
        foreach (self::INTERIM_ANNIVERSARIES as $year) {
            $anniversary = (string) self::addMonths($certificateDate, $year * 12);
            $deadline = (string) self::addDays($anniversary, self::INTERIM_SUBMISSION_DAYS);
            $done = false;
            foreach ($completedAssessmentDates as $date) {
                if ($date > $previous && $date <= $deadline) {
                    $done = true;
                    break;
                }
            }
            $milestones[] = [
                'type'     => self::MILESTONE_INTERIM,
                'number'   => $year,
                'date'     => $anniversary,
                'deadline' => $deadline,
                'state'    => $done ? self::STATE_DONE : self::dueState($anniversary, $deadline, $today),
            ];
            $previous = $deadline;
        }
        $recertification = (string) self::addMonths($expiry, -self::RECERTIFICATION_ADVANCE_MONTHS);
        $milestones[] = [
            'type'     => self::MILESTONE_RECERTIFICATION,
            'number'   => 0,
            'date'     => $recertification,
            'deadline' => $expiry,
            'state'    => self::dueState($recertification, $expiry, $today),
        ];
        $milestones[] = [
            'type'     => self::MILESTONE_EXPIRY,
            'number'   => 0,
            'date'     => $expiry,
            'deadline' => $expiry,
            'state'    => self::dueState($expiry, $expiry, $today),
        ];

        return $milestones;
    }

    /**
     * Prochain jalon non fait (le plus proche), ou null.
     *
     * @param list<array{type: string, number: int, date: string, deadline: string, state: string}> $milestones
     * @return array{type: string, number: int, date: string, deadline: string, state: string}|null
     */
    public static function nextMilestone(array $milestones): ?array
    {
        foreach ($milestones as $milestone) {
            if ($milestone['state'] !== self::STATE_DONE) {
                return $milestone;
            }
        }

        return null;
    }

    /**
     * Échéance de clôture d'une action corrective (SCAR) notifiée le $notified.
     */
    public static function scarDeadline(?string $notified): ?string
    {
        return self::addDays($notified, self::SCAR_MAX_DAYS);
    }

    /**
     * Échéance de réponse à une action corrective (SCAR) notifiée le $notified : 10 jours ouvrés
     * (du lundi au vendredi, jours fériés non connus ici).
     */
    public static function scarResponseDate(?string $notified): ?string
    {
        $date = self::parse($notified);
        if ($date === null) {
            return null;
        }
        $left = self::SCAR_RESPONSE_BUSINESS_DAYS;
        while ($left > 0) {
            $date = $date->modify('+1 day');
            if ((int) $date->format('N') <= 5) {
                $left--;
            }
        }

        return $date->format('Y-m-d');
    }

    /**
     * @return list<string> avertissements sur les réglages
     */
    public static function warnings(string $level, string $scheme): array
    {
        return self::isAllowed($level, $scheme) ? [] : [self::WARNING_SELF_LEVEL];
    }

    /**
     * En retard après la date limite ; proche dans les 30 jours qui précèdent la date du jalon.
     */
    private static function dueState(string $date, string $deadline, string $today): string
    {
        if ($deadline < $today) {
            return self::STATE_OVERDUE;
        }
        $soon = self::addDays($today, self::DUE_SOON_DAYS);

        return $soon !== null && $date <= $soon ? self::STATE_DUE_SOON : self::STATE_UPCOMING;
    }

    private static function parse(?string $date): ?\DateTimeImmutable
    {
        if ($date === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return null;
        }
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date ? $parsed : null;
    }

    /**
     * Ajoute des mois sans déborder sur le mois suivant (29 février + 1 an = 28 février).
     */
    private static function addMonths(?string $date, int $months): ?string
    {
        $parsed = self::parse($date);
        if ($parsed === null) {
            return null;
        }
        $day = (int) $parsed->format('d');
        $first = $parsed->modify('first day of this month')->modify(sprintf('%+d months', $months));
        $last = (int) $first->format('t');

        return $first->setDate((int) $first->format('Y'), (int) $first->format('m'), min($day, $last))
            ->format('Y-m-d');
    }

    private static function addDays(?string $date, int $days): ?string
    {
        $parsed = self::parse($date);

        return $parsed?->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }
}
