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

namespace GlpiPlugin\Grcmanager\Services\UsFederal;

use GlpiPlugin\Grcmanager\Services\Standard\RequirementAssessmentRules as Rules;

/**
 * Issue #1885 : méthode de score CMMC (32 CFR 170.24, lue le 28 décembre 2026) et conditions d'un plan
 * d'action (32 CFR 170.21), PHP pur. Le résultat est une aide au calcul : il ne vaut ni auto-évaluation
 * déclarée, ni statut CMMC, et une personne conclut.
 *
 * Constats du règlement : MET (conforme), NOT MET, N/A (compte comme MET). Une exigence partiellement en
 * place est NOT MET, sauf les deux de CmmcCatalog::PARTIAL ; une exigence non évaluée est comptée NOT MET.
 */
final class CmmcRules
{
    /** Part du score maximal à atteindre pour un statut conditionnel (§ 170.21(a)(2)(i)), en %. */
    public const CONDITIONAL_PERCENT = 80;

    /** Délai pour clore le plan d'action d'un statut conditionnel, en jours (§ 170.21(b)). */
    public const CLOSEOUT_DAYS = 180;

    /** Statuts proposés pour une exigence : « partiel » seulement là où le règlement le reconnaît. */
    public static function allows(string $code, string $status): bool
    {
        return $status !== Rules::PARTIAL || in_array($code, CmmcCatalog::PARTIAL, true);
    }

    public static function isMet(string $status): bool
    {
        return in_array($status, [Rules::COMPLIANT, Rules::NOT_APPLICABLE], true);
    }

    /** Points retirés du score du niveau 2 pour une exigence. */
    public static function deduction(string $code, string $status): int
    {
        if (self::isMet($status)) {
            return 0;
        }

        return $status === Rules::PARTIAL && in_array($code, CmmcCatalog::PARTIAL, true)
            ? CmmcCatalog::PARTIAL_POINTS : CmmcCatalog::REQUIREMENTS[$code]['points'];
    }

    /** L'exigence non satisfaite peut-elle figurer dans un plan d'action (§ 170.21(a)(2)) ? */
    public static function canBePlanned(string $code, string $status): bool
    {
        if (in_array($code, CmmcCatalog::NOT_IN_PLAN, true)) {
            return false;
        }

        return self::deduction($code, $status) <= 1
            || ($code === CmmcCatalog::ENCRYPTION && $status === Rules::PARTIAL);
    }

    /**
     * Synthèse du niveau : exigences satisfaites, à évaluer, et, au niveau 2, score et exigences qui
     * empêchent un statut conditionnel.
     *
     * score null : pas de plan de sécurité du système (CA.L2-3.12.4), donc pas d'évaluation possible.
     *
     * @param array<string, array<string, mixed>> $rows évaluation enregistrée, par numéro
     * @return array{level: int, total: int, met: int, pending: int, all_met: bool, plan: bool,
     *     score: int|null, max: int, threshold: int, reached: bool, blocking: list<string>}
     */
    public static function summary(int $level, array $rows): array
    {
        $codes = array_keys(CmmcCatalog::requirements($level));
        $met = 0;
        $pending = 0;
        $score = count($codes);
        $blocking = [];
        $statuses = [];
        foreach ($codes as $code) {
            $status = $statuses[$code] = Rules::status($rows[$code]['status'] ?? '');
            $pending += $status === Rules::NOT_ASSESSED ? 1 : 0;
            if (self::isMet($status)) {
                $met++;
                continue;
            }
            if ($level === CmmcCatalog::LEVEL_2) {
                $score -= self::deduction($code, $status);
                if (!self::canBePlanned($code, $status)) {
                    $blocking[] = $code;
                }
            }
        }
        $isLevel2 = $level === CmmcCatalog::LEVEL_2;
        $plan = !$isLevel2 || $statuses[CmmcCatalog::PLAN] === Rules::COMPLIANT;
        $threshold = (int) ceil(count($codes) * self::CONDITIONAL_PERCENT / 100);

        return [
            'level'     => $level,
            'total'     => count($codes),
            'met'       => $met,
            'pending'   => $pending,
            'all_met'   => $met === count($codes),
            'plan'      => $plan,
            'score'     => $isLevel2 && $plan ? $score : null,
            'max'       => count($codes),
            'threshold' => $threshold,
            'reached'   => $isLevel2 && $plan && $score >= $threshold,
            'blocking'  => $blocking,
        ];
    }
}
