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

namespace GlpiPlugin\Grcmanager\Services\Cra;

/**
 * Issue #1809 : règles de l'évaluation des exigences de l'Annexe I du Cyber Resilience Act pour un
 * produit (CraProduct, CraAssessment). Logique pure, sans GLPI.
 *
 * - Statut d'une exigence : non évaluée, conforme, partiellement conforme, non conforme, non
 *   applicable. Seuls les points 2 a) à m) de la partie I peuvent être non applicables (selon
 *   l'analyse de risque du produit), et toujours avec une justification.
 * - Taux de conformité d'un produit : conforme = 1, partiel = 0,5, sur les exigences applicables
 *   (une exigence non évaluée compte 0).
 * - Échéances du règlement (article 71) : passée, à venir, avec le nombre de jours restants.
 */
final class CraRules
{
    public const STATUS_NOT_ASSESSED = '';
    public const STATUS_COMPLIANT = 'compliant';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_NON_COMPLIANT = 'non_compliant';
    public const STATUS_NOT_APPLICABLE = 'not_applicable';

    public const STATUSES = [
        self::STATUS_NOT_ASSESSED, self::STATUS_COMPLIANT, self::STATUS_PARTIAL, self::STATUS_NON_COMPLIANT,
        self::STATUS_NOT_APPLICABLE,
    ];

    /** Refus d'une saisie (CraRules::check()). */
    public const ERROR_STATUS = 'status';
    public const ERROR_NOT_APPLICABLE = 'not_applicable';
    public const ERROR_JUSTIFICATION = 'justification';

    /** État d'une échéance. */
    public const DEADLINE_PASSED = 'passed';
    public const DEADLINE_SOON = 'soon';
    public const DEADLINE_UPCOMING = 'upcoming';

    /** Une échéance à moins de 180 jours est proche. */
    public const SOON_DAYS = 180;

    public static function sanitizeStatus(mixed $value): string
    {
        $value = is_scalar($value) ? (string) $value : '';

        return in_array($value, self::STATUSES, true) ? $value : self::STATUS_NOT_ASSESSED;
    }

    /**
     * Contrôle d'une saisie : null si elle est acceptable, sinon le code de l'erreur.
     */
    public static function check(string $code, mixed $status, string $justification): ?string
    {
        if (!is_scalar($status) || !in_array((string) $status, self::STATUSES, true)) {
            return self::ERROR_STATUS;
        }
        if ((string) $status !== self::STATUS_NOT_APPLICABLE) {
            return null;
        }
        if (!CraCatalogDefaults::canBeNotApplicable($code)) {
            return self::ERROR_NOT_APPLICABLE;
        }

        return trim($justification) === '' ? self::ERROR_JUSTIFICATION : null;
    }

    /**
     * Synthèse d'un produit : nombre d'exigences par statut (toutes celles du catalogue, une absente
     * comptant comme non évaluée), exigences applicables, évaluées, prouvées (document joint) et taux.
     *
     * @param array<string, array{status?: mixed, documents_id?: mixed}> $byCode lignes enregistrées par code
     * @return array{counts: array<string, int>, total: int, applicable: int, assessed: int, proven: int,
     *     rate: float|null}
     */
    public static function summary(array $byCode): array
    {
        $counts = array_fill_keys(self::STATUSES, 0);
        $proven = 0;
        foreach (CraCatalogDefaults::codes() as $code) {
            $status = self::sanitizeStatus($byCode[$code]['status'] ?? '');
            $counts[$status]++;
            if ($status !== self::STATUS_NOT_APPLICABLE && (int) ($byCode[$code]['documents_id'] ?? 0) > 0) {
                $proven++;
            }
        }
        $total = count(CraCatalogDefaults::codes());
        $applicable = $total - $counts[self::STATUS_NOT_APPLICABLE];
        $points = $counts[self::STATUS_COMPLIANT] + $counts[self::STATUS_PARTIAL] / 2;

        return [
            'counts'     => $counts,
            'total'      => $total,
            'applicable' => $applicable,
            'assessed'   => $total - $counts[self::STATUS_NOT_ASSESSED],
            'proven'     => $proven,
            'rate'       => $applicable > 0 ? round($points * 100 / $applicable, 1) : null,
        ];
    }

    /**
     * Correspondance avec les états de mise en œuvre de l'évaluation par référentiel
     * (FrameworkAssessmentRules) : conforme = mise en œuvre, partiel = en cours, sinon non commencée.
     */
    public static function implementationStatus(string $status): string
    {
        return match ($status) {
            self::STATUS_COMPLIANT => 'implemented',
            self::STATUS_PARTIAL   => 'in_progress',
            default                => 'not_started',
        };
    }

    /**
     * Échéances du règlement, dans l'ordre chronologique, avec leur état au jour $today.
     *
     * @return list<array{key: string, date: string, state: string, days: int}>
     */
    public static function deadlines(string $today): array
    {
        $dates = [
            'notified_bodies' => CraCatalogDefaults::NOTIFIED_BODIES_FROM,
            'reporting'       => CraCatalogDefaults::REPORTING_FROM,
            'application'     => CraCatalogDefaults::APPLIES_FROM,
        ];
        $list = [];
        $from = strtotime($today . ' 00:00:00 UTC');
        foreach ($dates as $key => $date) {
            $days = (int) round((strtotime($date . ' 00:00:00 UTC') - $from) / 86400);
            $state = match (true) {
                $days <= 0                => self::DEADLINE_PASSED,
                $days <= self::SOON_DAYS  => self::DEADLINE_SOON,
                default                   => self::DEADLINE_UPCOMING,
            };
            $list[] = ['key' => $key, 'date' => $date, 'state' => $state, 'days' => max(0, $days)];
        }

        return $list;
    }

    /**
     * Fin de la période de support annoncée : null si elle n'est pas connue, sinon passée ou non.
     */
    public static function supportEnded(?string $supportEnd, string $today): ?bool
    {
        if ($supportEnd === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $supportEnd) !== 1) {
            return null;
        }

        return $supportEnd < $today;
    }

    /** Adresse de la politique de divulgation : vide, ou http(s) sans espace ni chevron. */
    public static function isPolicyUrl(string $url): bool
    {
        return $url === '' || preg_match('#^https?://[^\s<>"]+$#i', $url) === 1;
    }

    /** Date AAAA-MM-JJ valide, sinon null. */
    public static function sanitizeDate(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }
}
