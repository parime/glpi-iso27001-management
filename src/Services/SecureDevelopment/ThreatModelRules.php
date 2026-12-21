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

namespace GlpiPlugin\Grcmanager\Services\SecureDevelopment;

/**
 * Issue #1688 : règles de l'analyse des menaces d'une application (mesures A.8.25 à A.8.27).
 *
 * - Catégories de la grille STRIDE (Microsoft) : seuls les noms des six catégories sont repris,
 *   sans texte de la documentation. Source : documentation Microsoft (SOURCE_URL).
 * - Statut d'une menace : à traiter, mesure prévue, mesure en place, risque accepté. Une menace « à
 *   traiter » ou « mesure prévue » reste ouverte ; une mesure en place doit être décrite.
 * - Revue : l'analyse est revue au moins tous les REVIEW_MONTHS mois ; sans revue, ou revue plus
 *   ancienne, elle est à revoir.
 *
 * PHP pur (aucune dépendance à GLPI), testé unitairement.
 */
final class ThreatModelRules
{
    /** Source officielle de la grille STRIDE (documentation Microsoft du Threat Modeling Tool). */
    public const SOURCE_URL = 'https://learn.microsoft.com/azure/security/develop/threat-modeling-tool-threats';

    /** Catégories STRIDE, dans l'ordre de l'acronyme. */
    public const SPOOFING = 'spoofing';
    public const TAMPERING = 'tampering';
    public const REPUDIATION = 'repudiation';
    public const INFORMATION_DISCLOSURE = 'information_disclosure';
    public const DENIAL_OF_SERVICE = 'denial_of_service';
    public const ELEVATION_OF_PRIVILEGE = 'elevation_of_privilege';
    public const CATEGORIES = [
        self::SPOOFING, self::TAMPERING, self::REPUDIATION, self::INFORMATION_DISCLOSURE,
        self::DENIAL_OF_SERVICE, self::ELEVATION_OF_PRIVILEGE,
    ];

    /** Statuts d'une menace. */
    public const STATUS_OPEN = 'open';
    public const STATUS_PLANNED = 'planned';
    public const STATUS_MITIGATED = 'mitigated';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUSES = [self::STATUS_OPEN, self::STATUS_PLANNED, self::STATUS_MITIGATED, self::STATUS_ACCEPTED];

    /** Statuts qui laissent la menace ouverte (aucune mesure en place, risque non accepté). */
    public const OPEN_STATUSES = [self::STATUS_OPEN, self::STATUS_PLANNED];

    /** Périodicité de la revue de l'analyse (mois). */
    public const REVIEW_MONTHS = 12;

    /** État de la revue de l'analyse d'une application. */
    public const REVIEW_NEVER = 'never';
    public const REVIEW_DUE = 'due';
    public const REVIEW_OK = 'ok';

    /** Longueur maximale du composant ou flux concerné. */
    public const COMPONENT_MAX = 255;

    public static function sanitizeCategory(mixed $value): string
    {
        $value = is_string($value) ? $value : '';

        return in_array($value, self::CATEGORIES, true) ? $value : '';
    }

    public static function sanitizeStatus(mixed $value): string
    {
        $value = is_string($value) ? $value : '';

        return in_array($value, self::STATUSES, true) ? $value : self::STATUS_OPEN;
    }

    public static function sanitizeComponent(mixed $value): string
    {
        return mb_substr(trim(is_scalar($value) ? (string) $value : ''), 0, self::COMPONENT_MAX);
    }

    public static function sanitizeText(mixed $value): string
    {
        return trim(is_scalar($value) ? (string) $value : '');
    }

    public static function isOpen(string $status): bool
    {
        return in_array($status, self::OPEN_STATUSES, true);
    }

    /**
     * Erreur de saisie d'une menace, null si elle est valable : composant, catégorie et description
     * obligatoires ; une mesure en place doit être décrite.
     *
     * @param array{component: string, category: string, description: string, mitigation: string,
     *     status: string} $threat
     * @return string|null code d'erreur : component, category, description, mitigation
     */
    public static function invalidField(array $threat): ?string
    {
        foreach (['component', 'category', 'description'] as $field) {
            if ($threat[$field] === '') {
                return $field;
            }
        }
        if ($threat['status'] === self::STATUS_MITIGATED && $threat['mitigation'] === '') {
            return 'mitigation';
        }

        return null;
    }

    /**
     * État de la revue : jamais revue, à revoir (dernière revue de plus de REVIEW_MONTHS mois) ou à
     * jour. Dates au format Y-m-d[ H:i:s].
     */
    public static function reviewState(?string $lastReview, string $now): string
    {
        if ($lastReview === null || $lastReview === '' || strtotime($lastReview) === false) {
            return self::REVIEW_NEVER;
        }

        return self::nextReview($lastReview) < substr($now, 0, 10) ? self::REVIEW_DUE : self::REVIEW_OK;
    }

    /** Date de la prochaine revue (Y-m-d) après une revue faite le $lastReview. */
    public static function nextReview(string $lastReview): string
    {
        $day = (int) strtotime(substr($lastReview, 0, 10));

        return date('Y-m-d', (int) strtotime('+' . self::REVIEW_MONTHS . ' months', $day));
    }

    /**
     * Bilan des menaces d'une application : total, ouvertes, nombre par catégorie et par statut,
     * catégories STRIDE sans aucune menace étudiée.
     *
     * @param list<array{category: string, status: string}> $threats
     * @return array{total: int, open: int, by_category: array<string, int>, by_status: array<string, int>,
     *     uncovered: list<string>}
     */
    public static function summary(array $threats): array
    {
        $byCategory = array_fill_keys(self::CATEGORIES, 0);
        $byStatus = array_fill_keys(self::STATUSES, 0);
        $open = 0;
        foreach ($threats as $threat) {
            if (isset($byCategory[$threat['category']])) {
                $byCategory[$threat['category']]++;
            }
            if (isset($byStatus[$threat['status']])) {
                $byStatus[$threat['status']]++;
            }
            if (self::isOpen($threat['status'])) {
                $open++;
            }
        }

        return [
            'total'       => count($threats),
            'open'        => $open,
            'by_category' => $byCategory,
            'by_status'   => $byStatus,
            'uncovered'   => array_keys(array_filter($byCategory, static fn (int $n): bool => $n === 0)),
        ];
    }

    /**
     * Indicateurs de preuve sur les applications du registre : avec une analyse (au moins une
     * menace), analyse revue à temps, menaces ouvertes.
     *
     * @param list<array{threats: int, open: int, last_review: ?string}> $applications
     * @return array{applications: int, analysed: int, reviewed: int, open_threats: int}
     */
    public static function indicators(array $applications, string $now): array
    {
        $analysed = 0;
        $reviewed = 0;
        $open = 0;
        foreach ($applications as $app) {
            if ($app['threats'] > 0) {
                $analysed++;
            }
            if ($app['threats'] > 0 && self::reviewState($app['last_review'], $now) === self::REVIEW_OK) {
                $reviewed++;
            }
            $open += $app['open'];
        }

        return [
            'applications' => count($applications),
            'analysed'     => $analysed,
            'reviewed'     => $reviewed,
            'open_threats' => $open,
        ];
    }
}
