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

namespace GlpiPlugin\Grcmanager\Services\AiSystem;

use GlpiPlugin\Grcmanager\Services\ApprovedApplication\ApprovedApplicationRules;

/**
 * Issue #621 : règles du registre des systèmes d'IA (règlement (UE) 2024/1689, ISO/IEC 42001).
 *
 * - Rôle de l'organisation pour le système (article 3 du règlement) : déployeur, fournisseur,
 *   importateur ou distributeur.
 * - Catégorie de risque (approche du règlement) : pratique interdite (article 5), haut risque
 *   (article 6 et annexe III), obligation de transparence (article 50), risque minimal ; vide tant
 *   que le système n'est pas classé.
 * - Obligations du catalogue AI Act (AiActCatalogDefaults) qui s'appliquent : celles de toute
 *   organisation, et pour un système à haut risque celles du rôle (déployeur ou fournisseur). Le
 *   catalogue ne détaille pas les obligations des importateurs et des distributeurs (articles 23
 *   et 24) : la fiche le signale.
 * - Statut d'approbation : en évaluation, approuvé, refusé. Une pratique interdite n'est jamais
 *   approuvée.
 * - Revue périodique : mêmes règles que les applications approuvées (ApprovedApplicationRules).
 *
 * PHP pur (aucune dépendance à GLPI), testé unitairement.
 */
final class AiSystemRules
{
    public const ROLE_DEPLOYER = 'deployer';
    public const ROLE_PROVIDER = 'provider';
    public const ROLE_IMPORTER = 'importer';
    public const ROLE_DISTRIBUTOR = 'distributor';
    public const ROLES = [self::ROLE_DEPLOYER, self::ROLE_PROVIDER, self::ROLE_IMPORTER, self::ROLE_DISTRIBUTOR];

    public const CATEGORY_NONE = '';
    public const CATEGORY_PROHIBITED = 'prohibited';
    public const CATEGORY_HIGH = 'high';
    public const CATEGORY_LIMITED = 'limited';
    public const CATEGORY_MINIMAL = 'minimal';
    public const CATEGORIES = [
        self::CATEGORY_PROHIBITED, self::CATEGORY_HIGH, self::CATEGORY_LIMITED, self::CATEGORY_MINIMAL,
    ];

    public const STATUS_EVALUATION = 'evaluation';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REFUSED = 'refused';
    public const STATUSES = [self::STATUS_EVALUATION, self::STATUS_APPROVED, self::STATUS_REFUSED];

    /** Rôle du catalogue AI Act qui vise toute organisation. */
    public const CATALOG_ROLE_ALL = 'all';

    /** Écarts d'une fiche, à montrer devant l'auditeur. */
    public const GAP_NOT_CLASSIFIED = 'not_classified';
    public const GAP_NO_JUSTIFICATION = 'no_justification';
    public const GAP_NO_OWNER = 'no_owner';
    public const GAP_NO_PURPOSE = 'no_purpose';
    public const GAP_NO_OVERSIGHT = 'no_oversight';
    public const GAP_NO_DATA_LEVEL = 'no_data_level';

    public static function sanitizeRole(mixed $value): string
    {
        return is_string($value) && in_array($value, self::ROLES, true) ? $value : self::ROLE_DEPLOYER;
    }

    public static function sanitizeCategory(mixed $value): string
    {
        return is_string($value) && in_array($value, self::CATEGORIES, true) ? $value : self::CATEGORY_NONE;
    }

    public static function sanitizeStatus(mixed $value): string
    {
        return is_string($value) && in_array($value, self::STATUSES, true) ? $value : self::STATUS_EVALUATION;
    }

    public static function sanitizeLevel(mixed $value): string
    {
        return ApprovedApplicationRules::sanitizeLevel($value);
    }

    public static function sanitizeMonths(mixed $value): int
    {
        return ApprovedApplicationRules::sanitizeMonths($value);
    }

    public static function sanitizeDate(mixed $value): ?string
    {
        return ApprovedApplicationRules::sanitizeDate($value);
    }

    /** Une pratique interdite ne peut pas être approuvée. */
    public static function isConsistent(string $category, string $status): bool
    {
        return !($category === self::CATEGORY_PROHIBITED && $status === self::STATUS_APPROVED);
    }

    /**
     * Articles du catalogue AI Act qui s'appliquent au système, dans l'ordre du catalogue : ceux de
     * toute organisation, puis pour un système à haut risque ceux du rôle de l'organisation.
     *
     * @param array<int|string, array{role: string}> $articles catalogue (AiActCatalogDefaults::ARTICLES)
     *
     * @return list<string> numéros d'articles
     */
    public static function applicableArticles(string $role, string $category, array $articles): array
    {
        $list = [];
        foreach ($articles as $number => $article) {
            $target = (string) ($article['role'] ?? '');
            if (
                $target === self::CATALOG_ROLE_ALL
                || ($category === self::CATEGORY_HIGH && $target === $role)
            ) {
                $list[] = (string) $number;
            }
        }

        return $list;
    }

    /**
     * Le catalogue ne détaille pas les obligations du rôle pour ce système (importateur ou
     * distributeur d'un système à haut risque) : à vérifier dans le règlement.
     */
    public static function roleNotDetailed(string $role, string $category): bool
    {
        return $category === self::CATEGORY_HIGH
            && in_array($role, [self::ROLE_IMPORTER, self::ROLE_DISTRIBUTOR], true);
    }

    /**
     * Prochaine revue : dernière revue (à défaut la création de la fiche) plus le cycle. Null si
     * aucune revue n'est attendue (cycle 0, système refusé).
     *
     * @param array<string, mixed> $system
     */
    public static function nextReview(array $system, string $today): ?string
    {
        $months = (int) ($system['review_months'] ?? 0);
        if ($months <= 0 || (string) ($system['status'] ?? '') === self::STATUS_REFUSED) {
            return null;
        }
        foreach (['last_review_date', 'date_creation'] as $field) {
            $base = self::sanitizeDate($system[$field] ?? null);
            if ($base !== null) {
                return ApprovedApplicationRules::addMonths($base, $months);
            }
        }

        return $today;
    }

    /** none, ok, soon ou overdue (mêmes états que les applications approuvées). */
    public static function reviewState(?string $next, string $today): string
    {
        return ApprovedApplicationRules::reviewState($next, $today);
    }

    /**
     * Écarts d'une fiche (hors système refusé) : non classé, classé sans justification, sans
     * responsable, sans finalité, haut risque sans contrôle humain, sans niveau de données.
     *
     * @param array<string, mixed> $system
     *
     * @return list<string>
     */
    public static function gaps(array $system): array
    {
        if ((string) ($system['status'] ?? '') === self::STATUS_REFUSED) {
            return [];
        }
        $category = self::sanitizeCategory($system['risk_category'] ?? '');
        $gaps = [];
        if ($category === self::CATEGORY_NONE) {
            $gaps[] = self::GAP_NOT_CLASSIFIED;
        } elseif (self::isBlank($system['category_justification'] ?? '')) {
            $gaps[] = self::GAP_NO_JUSTIFICATION;
        }
        if ((int) ($system['users_id_owner'] ?? 0) <= 0) {
            $gaps[] = self::GAP_NO_OWNER;
        }
        if (self::isBlank($system['purpose'] ?? '')) {
            $gaps[] = self::GAP_NO_PURPOSE;
        }
        if ($category === self::CATEGORY_HIGH && self::isBlank($system['human_oversight'] ?? '')) {
            $gaps[] = self::GAP_NO_OVERSIGHT;
        }
        if (self::sanitizeLevel($system['max_data_level'] ?? '') === '') {
            $gaps[] = self::GAP_NO_DATA_LEVEL;
        }

        return $gaps;
    }

    /**
     * Indicateurs du registre : total, par catégorie (clé vide : non classés), non approuvés (en
     * évaluation ou refusés), revues en retard, fiches à compléter.
     *
     * @param list<array<string, mixed>> $systems
     *
     * @return array{total: int, by_category: array<string, int>, not_approved: int, refused: int,
     *     review_overdue: int, with_gaps: int}
     */
    public static function indicators(array $systems, string $today): array
    {
        $byCategory = array_fill_keys(array_merge(self::CATEGORIES, [self::CATEGORY_NONE]), 0);
        $result = [
            'total' => 0, 'by_category' => $byCategory, 'not_approved' => 0, 'refused' => 0,
            'review_overdue' => 0, 'with_gaps' => 0,
        ];
        foreach ($systems as $system) {
            $result['total']++;
            $result['by_category'][self::sanitizeCategory($system['risk_category'] ?? '')]++;
            $status = self::sanitizeStatus($system['status'] ?? '');
            if ($status !== self::STATUS_APPROVED) {
                $result['not_approved']++;
            }
            if ($status === self::STATUS_REFUSED) {
                $result['refused']++;
            }
            $next = self::nextReview($system, $today);
            if (self::reviewState($next, $today) === ApprovedApplicationRules::REVIEW_OVERDUE) {
                $result['review_overdue']++;
            }
            if (self::gaps($system) !== []) {
                $result['with_gaps']++;
            }
        }

        return $result;
    }

    private static function isBlank(mixed $value): bool
    {
        return !is_string($value) || trim($value) === '';
    }
}
