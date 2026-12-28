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

namespace GlpiPlugin\Grcmanager\Services\Standard;

/**
 * Issue #1880 : règles de l'évaluation des exigences d'une norme suivie, communes à toutes les normes
 * qui ont un catalogue (RequirementCatalog). PHP pur.
 *
 * Taux de conformité : conforme = 1, partiel = 0,5, sur les exigences applicables ; une exigence non
 * évaluée compte 0. Une exigence écartée doit être justifiée.
 */
final class RequirementAssessmentRules
{
    public const NOT_ASSESSED = '';
    public const COMPLIANT = 'compliant';
    public const PARTIAL = 'partial';
    public const NON_COMPLIANT = 'non_compliant';
    public const NOT_APPLICABLE = 'not_applicable';

    public const STATUSES = [
        self::NOT_ASSESSED, self::COMPLIANT, self::PARTIAL, self::NON_COMPLIANT, self::NOT_APPLICABLE,
    ];

    public const ERROR_CODE = 'code';
    public const ERROR_STATUS = 'status';
    public const ERROR_JUSTIFICATION = 'justification';

    public const MAX_COMMENT = 5000;

    /** Statut enregistré ; une valeur inconnue vaut « non évaluée ». */
    public static function status(mixed $value): string
    {
        return is_string($value) && in_array($value, self::STATUSES, true) ? $value : self::NOT_ASSESSED;
    }

    /**
     * Contrôle d'une saisie : null si elle est acceptable, sinon le code du refus.
     *
     * @param list<string> $codes exigences du catalogue
     */
    public static function check(array $codes, mixed $code, mixed $status, string $comment): ?string
    {
        if (!is_string($code) || !in_array($code, $codes, true)) {
            return self::ERROR_CODE;
        }
        if (!is_string($status) || !in_array($status, self::STATUSES, true)) {
            return self::ERROR_STATUS;
        }

        return $status === self::NOT_APPLICABLE && trim($comment) === '' ? self::ERROR_JUSTIFICATION : null;
    }

    /** Texte saisi, nettoyé et borné. */
    public static function comment(mixed $value): string
    {
        return is_scalar($value) ? mb_substr(trim((string) $value), 0, self::MAX_COMMENT) : '';
    }

    /**
     * Synthèse de l'évaluation : exigences par statut, applicables, évaluées, prouvées et taux.
     *
     * @param list<string> $codes exigences du catalogue
     * @param array<string, array<string, mixed>> $rows évaluation enregistrée, par numéro
     * @return array{counts: array<string, int>, total: int, applicable: int, assessed: int, proven: int,
     *     rate: int|null}
     */
    public static function summary(array $codes, array $rows): array
    {
        $statuses = [];
        $proven = 0;
        foreach ($codes as $code) {
            $row = $rows[$code] ?? [];
            $statuses[] = $status = self::status($row['status'] ?? '');
            $proven += $status !== self::NOT_APPLICABLE && (int) ($row['documents_id'] ?? 0) > 0 ? 1 : 0;
        }
        $counts = array_merge(array_fill_keys(self::STATUSES, 0), array_count_values($statuses));
        $applicable = count($codes) - $counts[self::NOT_APPLICABLE];

        return [
            'counts'     => $counts,
            'total'      => count($codes),
            'applicable' => $applicable,
            'assessed'   => count($codes) - $counts[self::NOT_ASSESSED],
            'proven'     => $proven,
            'rate'       => $applicable > 0
                ? (int) round(100 * ($counts[self::COMPLIANT] + $counts[self::PARTIAL] / 2) / $applicable) : null,
        ];
    }

    /**
     * Exigences groupées par article de premier niveau, dans l'ordre du catalogue.
     *
     * @param list<string> $codes
     * @return array<int, list<string>>
     */
    public static function grouped(array $codes): array
    {
        $groups = [];
        foreach ($codes as $code) {
            $groups[(int) $code][] = $code;
        }

        return $groups;
    }
}
