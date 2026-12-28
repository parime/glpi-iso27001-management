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

namespace GlpiPlugin\Grcmanager\Services\Tisax;

use GlpiPlugin\Grcmanager\Services\Acn\NationalRegisterRules;
use GlpiPlugin\Grcmanager\Services\Tisax\TisaxCatalogDefaults as Catalog;

/**
 * Issue #1870 : règles du registre TISAX / VDA ISA, sans dépendance à GLPI.
 *
 * - Périmètre d'une entité (la « catégorie » de NationalRegisterRules) : niveau d'évaluation et
 *   modules, écrits « al2+info+data ». Le module des données personnelles comprend toujours la
 *   sécurité de l'information : le questionnaire refuse son évaluation isolée.
 * - Maturité de 0 à 5 pour la sécurité de l'information et les prototypes ; conforme ou non conforme
 *   pour les données personnelles, comme dans le questionnaire.
 * - Niveau visé : 3 pour chaque question, quel que soit le niveau d'évaluation. Celui-ci change la
 *   méthode de l'auditeur et les exigences supplémentaires (AL 2 : besoins élevés ; AL 3 : élevés et
 *   très élevés), pas la note attendue (manuel du participant TISAX, 4.3.3.5 et 5.2.4).
 * - Note : moyenne des niveaux ramenés au niveau visé, sur les questions évaluées et applicables,
 *   comme l'onglet « Results » du questionnaire.
 */
final class TisaxRules implements NationalRegisterRules
{
    public const LEVELS = ['al1', 'al2', 'al3'];

    public const TARGET = 3;
    public const MAX_MATURITY = 5;
    /** Question pas encore évaluée. */
    public const NOT_ASSESSED = -1;

    public const ANSWER_OK = 'ok';
    public const ANSWER_NOT_OK = 'not_ok';

    /**
     * Périmètre écrit pour l'enregistrement ; '' sans niveau connu ou sans module.
     *
     * @param array<mixed> $modules
     */
    public static function perimeter(mixed $level, array $modules): string
    {
        if (!in_array($level, self::LEVELS, true)) {
            return '';
        }
        if (in_array(Catalog::MODULE_DATA, $modules, true)) {
            $modules[] = Catalog::MODULE_INFO;
        }
        $kept = array_values(array_filter(
            Catalog::MODULES,
            static fn (string $module): bool => in_array($module, $modules, true)
        ));

        return $kept === [] ? '' : implode('+', array_merge([$level], $kept));
    }

    public static function normalizeCategory(mixed $value): string
    {
        $parts = explode('+', is_scalar($value) ? (string) $value : '');

        return self::perimeter($parts[0], array_slice($parts, 1));
    }

    /** Niveau d'évaluation du périmètre (« al2 »), '' sans périmètre. */
    public static function levelOf(string $category): string
    {
        return explode('+', self::normalizeCategory($category))[0];
    }

    /** @return list<string> */
    public static function modulesOf(string $category): array
    {
        return array_slice(explode('+', self::normalizeCategory($category)), 1);
    }

    /**
     * Besoins de protection dont les exigences supplémentaires s'ajoutent à la question pour ce
     * niveau d'évaluation.
     *
     * @return list<string>
     */
    public static function extraNeeds(string $code, string $level): array
    {
        $covered = [
            'al2' => [Catalog::NEED_HIGH],
            'al3' => [Catalog::NEED_HIGH, Catalog::NEED_VERY_HIGH],
        ][$level] ?? [];

        return array_values(array_intersect(Catalog::questions()[$code]['needs'] ?? [], $covered));
    }

    /** La question se note-t-elle de 0 à 5 (sinon : conforme ou non conforme) ? */
    public static function usesMaturity(string $code): bool
    {
        return Catalog::moduleOf($code) !== Catalog::MODULE_DATA;
    }

    public static function normalizeMaturity(mixed $value): int
    {
        $level = is_scalar($value) ? filter_var($value, FILTER_VALIDATE_INT) : false;

        return is_int($level) && $level >= 0 && $level <= self::MAX_MATURITY ? $level : self::NOT_ASSESSED;
    }

    public static function normalizeAnswer(mixed $value): string
    {
        return in_array($value, [self::ANSWER_OK, self::ANSWER_NOT_OK], true) ? $value : '';
    }

    /** Applicable par défaut ; le questionnaire ne connaît pas d'applicabilité partielle. */
    public static function normalizeApplicability(mixed $value): string
    {
        return $value === 'no' ? 'no' : 'yes';
    }

    /** @param array<string, mixed> $row */
    public static function isApplicable(array $row): bool
    {
        return self::normalizeApplicability($row['applicability'] ?? 'yes') === 'yes';
    }

    /**
     * Une question non applicable doit être justifiée.
     *
     * @param array<string, mixed> $row
     */
    public static function isJustificationMissing(array $row): bool
    {
        return !self::isApplicable($row) && trim((string) ($row['justification'] ?? '')) === '';
    }

    /** @param array<string, mixed> $row */
    public static function isAssessed(array $row): bool
    {
        return self::usesMaturity((string) ($row['code'] ?? ''))
            ? self::normalizeMaturity($row['maturity'] ?? null) !== self::NOT_ASSESSED
            : self::normalizeAnswer($row['answer'] ?? '') !== '';
    }

    /**
     * Niveau visé atteint (ou réponse conforme).
     *
     * @param array<string, mixed> $row
     */
    public static function isReached(array $row): bool
    {
        return self::usesMaturity((string) ($row['code'] ?? ''))
            ? self::normalizeMaturity($row['maturity'] ?? null) >= self::TARGET
            : self::normalizeAnswer($row['answer'] ?? '') === self::ANSWER_OK;
    }

    /**
     * État de mise en œuvre commun à tous les référentiels (évaluation par référentiel), déduit de la
     * réponse : niveau visé atteint, commencé (niveaux 1 et 2), pas commencé.
     *
     * @param array<string, mixed> $row
     */
    public static function implementationStatus(array $row): string
    {
        if (self::isReached($row)) {
            return 'implemented';
        }

        return self::usesMaturity((string) ($row['code'] ?? ''))
            && self::normalizeMaturity($row['maturity'] ?? null) > 0 ? 'in_progress' : 'not_started';
    }

    /** @param array<string, mixed> $row */
    public static function isOverdue(array $row, string $today): bool
    {
        $due = (string) ($row['due_date'] ?? '');

        return $due !== '' && $due < $today && self::isApplicable($row) && !self::isReached($row);
    }

    /**
     * Synthèse d'un ensemble de questions. `rate` : part des questions applicables au niveau visé ;
     * `score` : moyenne des niveaux ramenés au niveau visé (questions notées de 0 à 5 et évaluées).
     *
     * @param list<array<string, mixed>> $rows
     * @return array{total: int, applicable: int, not_applicable: int, assessed: int, reached: int,
     *     rate: float|null, score: float|null, overdue: int, unassigned: int}
     */
    public static function summary(array $rows, string $today): array
    {
        $summary = [
            'total' => count($rows), 'applicable' => 0, 'not_applicable' => 0, 'assessed' => 0, 'reached' => 0,
            'rate' => null, 'score' => null, 'overdue' => 0, 'unassigned' => 0,
        ];
        $levels = [];
        foreach ($rows as $row) {
            if (!self::isApplicable($row)) {
                $summary['not_applicable']++;
                continue;
            }
            $summary['applicable']++;
            $summary['reached'] += self::isReached($row) ? 1 : 0;
            $summary['overdue'] += self::isOverdue($row, $today) ? 1 : 0;
            $summary['unassigned'] += (int) ($row['users_id'] ?? 0) > 0 ? 0 : 1;
            if (!self::isAssessed($row)) {
                continue;
            }
            $summary['assessed']++;
            if (self::usesMaturity((string) ($row['code'] ?? ''))) {
                $levels[] = min(self::TARGET, self::normalizeMaturity($row['maturity'] ?? null));
            }
        }
        if ($summary['applicable'] > 0) {
            $summary['rate'] = round(100 * $summary['reached'] / $summary['applicable'], 1);
        }
        if ($levels !== []) {
            $summary['score'] = round(array_sum($levels) / count($levels), 2);
        }

        return $summary;
    }

    /**
     * Questions des modules du périmètre seulement, dans l'ordre du questionnaire.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function inCatalog(array $rows, string $category): array
    {
        $order = array_flip(Catalog::codes());
        $modules = self::modulesOf($category);
        $rows = array_values(array_filter(
            $rows,
            static fn (array $row): bool => in_array(Catalog::moduleOf((string) ($row['code'] ?? '')), $modules, true)
        ));
        usort(
            $rows,
            static fn (array $a, array $b): int => $order[(string) $a['code']] <=> $order[(string) $b['code']]
        );

        return $rows;
    }

    /**
     * Questions à créer pour qu'une entité ait tout le catalogue : activer ou retirer un module ne
     * perd rien.
     *
     * @param list<string> $existing codes déjà enregistrés
     * @return list<string>
     */
    public static function missingCodes(array $existing): array
    {
        return array_values(array_diff(Catalog::codes(), $existing));
    }

    public static function registerEntity(array $chain, array $categories): ?int
    {
        foreach ($chain as $entityId) {
            if (self::normalizeCategory($categories[$entityId] ?? '') !== '') {
                return $entityId;
            }
        }

        return null;
    }
}
