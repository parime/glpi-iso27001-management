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

namespace GlpiPlugin\Grcmanager\Services\Grundschutz;

use GlpiPlugin\Grcmanager\Services\Grundschutz\GrundschutzProperties as Properties;
use GlpiPlugin\Grcmanager\Services\Standard\RequirementAssessmentRules as Assessment;

/**
 * Issue #1873 : modélisation et vérification d'IT-Grundschutz (« IT-Grundschutz-Check »). PHP pur.
 *
 * Une exigence s'applique à un objet cible si elle vise une de ses catégories (ou aucune catégorie, pour
 * l'objet qui porte les exigences générales), si elle est dans un des modules retenus (tous sans choix), et si
 * son niveau est celui de l'objet : les exigences du niveau élevé s'ajoutent à celles du niveau normal.
 */
final class GrundschutzRules
{
    public const STATE_TO_DO = 'todo';
    public const STATE_GAP = 'gap';
    public const STATE_LATE = 'late';
    public const STATE_DONE = 'done';
    public const STATES = [self::STATE_TO_DO, self::STATE_GAP, self::STATE_LATE, self::STATE_DONE];

    /**
     * @param array<string, mixed> $requirement ligne de l'exigence
     * @param array<string, mixed> $object ligne de l'objet cible
     */
    public static function appliesTo(array $requirement, array $object): bool
    {
        if ((int) ($requirement['is_removed'] ?? 0) === 1) {
            return false;
        }
        if (
            ($requirement['security_level'] ?? '') === Properties::HIGH
            && ($object['security_level'] ?? '') !== Properties::HIGH
        ) {
            return false;
        }
        $modules = Properties::decode($object['modules'] ?? '');
        if ($modules !== [] && !in_array($requirement['module'] ?? '', $modules, true)) {
            return false;
        }
        $categories = Properties::decode($requirement['target_categories'] ?? '');

        return $categories === []
            ? (int) ($object['covers_general'] ?? 0) === 1
            : array_intersect($categories, Properties::decode($object['categories'] ?? '')) !== [];
    }

    /**
     * Exigences qui s'appliquent à l'objet, par identifiant, dans l'ordre reçu.
     *
     * @param array<int, array<string, mixed>> $requirements
     * @param array<string, mixed> $object
     * @return array<int, array<string, mixed>>
     */
    public static function applicable(array $requirements, array $object): array
    {
        return array_filter($requirements, static fn (array $row): bool => self::appliesTo($row, $object));
    }

    /**
     * Synthèse de la vérification d'un objet. Une exigence facultative (« KANN ») ne compte qu'une fois
     * évaluée : elle n'oblige à rien tant que l'organisation ne l'a pas retenue.
     *
     * @param array<int, array<string, mixed>> $requirements exigences applicables
     * @param array<int, array<string, mixed>> $checks vérifications, par exigence
     * @return array{counts: array<string, int>, total: int, applicable: int, assessed: int, proven: int,
     *     rate: int|null, gaps: int, must_gaps: int, late: int}
     */
    public static function summary(array $requirements, array $checks, string $today): array
    {
        $gaps = 0;
        $mustGaps = 0;
        $late = 0;
        $counted = [];
        foreach ($requirements as $id => $requirement) {
            $check = $checks[$id] ?? [];
            $state = self::states($check, $today);
            $late += (int) in_array(self::STATE_LATE, $state, true);
            if (in_array(self::STATE_GAP, $state, true)) {
                $gaps++;
                $mustGaps += (int) (($requirement['obligation'] ?? '') === Properties::MUST);
            }
            if (($requirement['obligation'] ?? '') !== Properties::MAY || !in_array(self::STATE_TO_DO, $state, true)) {
                $counted[] = 'r' . $id;
            }
        }
        $rows = [];
        foreach ($checks as $id => $check) {
            $rows['r' . $id] = $check;
        }

        return Assessment::summary($counted, $rows) + ['gaps' => $gaps, 'must_gaps' => $mustGaps, 'late' => $late];
    }

    /**
     * Synthèse de plusieurs objets : une exigence compte une fois par objet auquel elle s'applique.
     *
     * @param list<array<string, mixed>> $summaries
     * @return array{applicable: int, assessed: int, must_gaps: int, late: int, rate: int|null}
     */
    public static function total(array $summaries): array
    {
        $sum = static fn (string $key): int => (int) array_sum(array_column($summaries, $key));
        $done = 0.0;
        foreach ($summaries as $summary) {
            $done += $summary['counts'][Assessment::COMPLIANT] + $summary['counts'][Assessment::PARTIAL] / 2;
        }

        return [
            'applicable' => $sum('applicable'),
            'assessed'   => $sum('assessed'),
            'must_gaps'  => $sum('must_gaps'),
            'late'       => $sum('late'),
            'rate'       => $sum('applicable') > 0 ? (int) round(100 * $done / $sum('applicable')) : null,
        ];
    }

    /**
     * États d'une vérification : à évaluer, écart (non ou partiellement conforme), écart en retard, ou réglée.
     *
     * @param array<string, mixed> $check
     * @return list<string>
     */
    public static function states(array $check, string $today): array
    {
        $states = match (Assessment::status($check['status'] ?? '')) {
            Assessment::NOT_ASSESSED                         => [self::STATE_TO_DO],
            Assessment::PARTIAL, Assessment::NON_COMPLIANT   => [self::STATE_GAP],
            default                                          => [self::STATE_DONE],
        };
        $due = (string) ($check['date_due'] ?? '');
        if ($states !== [self::STATE_DONE] && $due !== '' && $due < $today) {
            $states[] = self::STATE_LATE;
        }

        return $states;
    }

    /** Date « AAAA-MM-JJ » valide, vide sans date, null si elle est refusée. */
    public static function date(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';
        if ($value === '') {
            return '';
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }
}
