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

namespace GlpiPlugin\Grcmanager\Services\Environment;

use GlpiPlugin\Grcmanager\Services\Quality\CalibrationRules;

/**
 * Issue #1506 (lot 1) : règles du registre des aspects et impacts environnementaux (ISO 14001,
 * exigence 6.1.2), sans accès à la base.
 *
 * Aucun texte de norme n'est repris. Source publique suivie : le règlement (CE) n° 1221/2009 (EMAS),
 * version consolidée, https://eur-lex.europa.eu/legal-content/EN/TXT/?uri=CELEX:02009R1221-20190109
 * (texte en français : https://eur-lex.europa.eu/legal-content/FR/TXT/?uri=CELEX:02009R1221-20190109) :
 * - article 2, points 5 à 7 : aspect environnemental significatif, direct (activités que
 *   l'organisation maîtrise) ou indirect (interaction avec des tiers sur laquelle elle a une influence) ;
 * - annexe I, point 4.1 : familles d'aspects directs (rejets dans l'air, dans l'eau, déchets, usage et
 *   contamination des sols, énergie et ressources naturelles, additifs et produits semi-finis,
 *   nuisances locales comme le bruit, les vibrations, les odeurs ou la poussière), plus le transport ;
 * - annexe I, point 5 : critères de significativité (dommage ou bénéfice potentiel, état du milieu,
 *   ampleur, fréquence et réversibilité, exigences de la législation, avis des parties intéressées),
 *   à apprécier en fonctionnement normal, au démarrage et à l'arrêt, et en situation d'urgence
 *   raisonnablement prévisible.
 *
 * La grille gravité x fréquence de 1 à 4 et le seuil de significativité sont un choix par défaut du
 * plugin : EMAS demande des critères vérifiables et reproductibles, sans imposer de méthode.
 * Significativité retenue :
 * - score gravité x fréquence au moins égal à SIGNIFICANT_FROM (dommage potentiel, ampleur, fréquence) ;
 * - ou une obligation de conformité liée (existence d'une exigence légale, critère 4) ;
 * - ou une attente exprimée par une partie intéressée (critère 5) ;
 * - ou une situation d'urgence dont la gravité est au moins GRAVE (urgence raisonnablement prévisible).
 */
final class EnvironmentalAspectRules
{
    public const CATEGORY_AIR = 'air';
    public const CATEGORY_WATER = 'water';
    public const CATEGORY_WASTE = 'waste';
    public const CATEGORY_LAND = 'land';
    public const CATEGORY_ENERGY = 'energy';
    public const CATEGORY_RESOURCES = 'resources';
    public const CATEGORY_MATERIALS = 'materials';
    public const CATEGORY_NUISANCE = 'nuisance';
    public const CATEGORY_TRANSPORT = 'transport';
    public const CATEGORY_OTHER = 'other';

    public const CATEGORIES = [
        self::CATEGORY_AIR, self::CATEGORY_WATER, self::CATEGORY_WASTE, self::CATEGORY_LAND,
        self::CATEGORY_ENERGY, self::CATEGORY_RESOURCES, self::CATEGORY_MATERIALS, self::CATEGORY_NUISANCE,
        self::CATEGORY_TRANSPORT, self::CATEGORY_OTHER,
    ];

    /** Conditions de fonctionnement (annexe I, point 5, d'EMAS). */
    public const SITUATION_NORMAL = 'normal';
    public const SITUATION_ABNORMAL = 'abnormal';
    public const SITUATION_EMERGENCY = 'emergency';

    public const SITUATIONS = [self::SITUATION_NORMAL, self::SITUATION_ABNORMAL, self::SITUATION_EMERGENCY];

    /** Aspect direct ou indirect (article 2, points 6 et 7, d'EMAS). */
    public const SCOPE_DIRECT = 'direct';
    public const SCOPE_INDIRECT = 'indirect';

    public const SCOPES = [self::SCOPE_DIRECT, self::SCOPE_INDIRECT];

    /** Maîtrise opérationnelle de l'aspect : aucune, partielle ou efficace. */
    public const CONTROL_NONE = 'none';
    public const CONTROL_PARTIAL = 'partial';
    public const CONTROL_EFFECTIVE = 'effective';

    public const CONTROLS = [self::CONTROL_NONE, self::CONTROL_PARTIAL, self::CONTROL_EFFECTIVE];

    public const STATUS_IDENTIFIED = 'identified';
    public const STATUS_ACTIONS = 'actions';
    public const STATUS_CONTROLLED = 'controlled';

    public const STATUSES = [self::STATUS_IDENTIFIED, self::STATUS_ACTIONS, self::STATUS_CONTROLLED];

    /** Raisons de la significativité (critères de l'annexe I, point 5, d'EMAS). */
    public const REASON_SCORE = 'score';
    public const REASON_LEGAL = 'legal';
    public const REASON_STAKEHOLDER = 'stakeholder';
    public const REASON_EMERGENCY = 'emergency';

    public const REASONS = [self::REASON_SCORE, self::REASON_LEGAL, self::REASON_STAKEHOLDER, self::REASON_EMERGENCY];

    /** Échelle de gravité et de fréquence. */
    public const SCALE_MAX = 4;

    /** Gravité à partir de laquelle une situation d'urgence rend l'aspect significatif. */
    public const SEVERE = 3;

    /** Score (gravité x fréquence, de 1 à 16) à partir duquel l'aspect est significatif. */
    public const SIGNIFICANT_FROM = 9;

    /** Champs manquants signalés par missing(). */
    public const MISSING_ACTIONS = 'planned_actions';
    public const MISSING_DUE_DATE = 'action_due_date';
    public const MISSING_CONTROLS = 'existing_controls';
    public const MISSING_EFFECTIVE = 'control_level';

    public static function category(mixed $value): string
    {
        return self::oneOf($value, self::CATEGORIES, self::CATEGORY_OTHER);
    }

    public static function situation(mixed $value): string
    {
        return self::oneOf($value, self::SITUATIONS, self::SITUATION_NORMAL);
    }

    public static function scope(mixed $value): string
    {
        return self::oneOf($value, self::SCOPES, self::SCOPE_DIRECT);
    }

    public static function control(mixed $value): string
    {
        return self::oneOf($value, self::CONTROLS, self::CONTROL_NONE);
    }

    public static function status(mixed $value): string
    {
        return self::oneOf($value, self::STATUSES, self::STATUS_IDENTIFIED);
    }

    /** Date au format AAAA-MM-JJ si elle existe, null sinon. */
    public static function date(mixed $value): ?string
    {
        return CalibrationRules::date($value);
    }

    /** Identifiant d'un objet lié, 0 sinon. */
    public static function id(mixed $value): int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : 0;
    }

    /** Valeur de l'échelle 1 à 4 ; hors échelle, ramenée à la borne la plus proche. */
    public static function scale(mixed $value): int
    {
        return is_numeric($value) ? min(self::SCALE_MAX, max(1, (int) $value)) : 1;
    }

    /**
     * Raisons qui rendent l'aspect significatif, dans l'ordre de REASONS ; liste vide : aspect non
     * significatif.
     *
     * @param array<string, mixed> $fields
     * @return list<string>
     */
    public static function reasons(array $fields): array
    {
        $severity = self::scale($fields['severity'] ?? 1);
        $checks = [
            self::REASON_SCORE       => $severity * self::scale($fields['frequency'] ?? 1) >= self::SIGNIFICANT_FROM,
            self::REASON_LEGAL       => self::id($fields['complianceobligations_id'] ?? 0) > 0,
            self::REASON_STAKEHOLDER => (int) ($fields['stakeholder_concern'] ?? 0) === 1,
            self::REASON_EMERGENCY   => self::situation($fields['situation'] ?? '') === self::SITUATION_EMERGENCY
                && $severity >= self::SEVERE,
        ];

        return array_keys(array_filter($checks));
    }

    /**
     * Champs calculés à chaque enregistrement : score et significativité.
     *
     * @param array<string, mixed> $fields
     * @return array{score: int, is_significant: int}
     */
    public static function computed(array $fields): array
    {
        return [
            'score'          => self::scale($fields['severity'] ?? 1) * self::scale($fields['frequency'] ?? 1),
            'is_significant' => self::reasons($fields) === [] ? 0 : 1,
        ];
    }

    /**
     * Ce qui manque pour le statut choisi : actions prévues et échéance (actions en cours), moyens de
     * maîtrise décrits et jugés efficaces (maîtrisé). Rien pour un aspect identifié.
     *
     * @param array<string, mixed> $fields
     * @return list<string>
     */
    public static function missing(array $fields): array
    {
        $status = self::status($fields['status'] ?? '');
        $missing = [];
        if ($status === self::STATUS_ACTIONS) {
            $missing[] = self::blank($fields['planned_actions'] ?? '') ? self::MISSING_ACTIONS : '';
            $missing[] = self::date($fields['action_due_date'] ?? null) === null ? self::MISSING_DUE_DATE : '';
        } elseif ($status === self::STATUS_CONTROLLED) {
            $missing[] = self::blank($fields['existing_controls'] ?? '') ? self::MISSING_CONTROLS : '';
            $missing[] = self::control($fields['control_level'] ?? '') !== self::CONTROL_EFFECTIVE
                ? self::MISSING_EFFECTIVE : '';
        }

        return array_values(array_filter($missing));
    }

    /** Date de la dernière revue dans le futur : refusée. */
    public static function reviewInFuture(mixed $lastReview, string $today): bool
    {
        $date = self::date($lastReview);

        return $date !== null && $date > $today;
    }

    /**
     * Aspect significatif sans maîtrise efficace ni action prévue : à traiter en priorité (6.1.4,
     * planification d'actions).
     *
     * @param array<string, mixed> $fields
     */
    public static function needsAction(array $fields): bool
    {
        return self::reasons($fields) !== []
            && self::control($fields['control_level'] ?? '') !== self::CONTROL_EFFECTIVE
            && self::blank($fields['planned_actions'] ?? '');
    }

    /** Actions prévues en retard : échéance passée et aspect pas encore maîtrisé. */
    public static function actionOverdue(mixed $status, mixed $dueDate, string $today): bool
    {
        $due = self::date($dueDate);

        return $due !== null && $due < $today && self::status($status) !== self::STATUS_CONTROLLED;
    }

    /** @return array{color: string, icon: string} */
    public static function significanceStyle(bool $significant): array
    {
        return $significant
            ? ['color' => 'red', 'icon' => 'ti-alert-triangle']
            : ['color' => 'green', 'icon' => 'ti-leaf'];
    }

    /** @return array{color: string, icon: string} */
    public static function situationStyle(string $situation): array
    {
        return match (self::situation($situation)) {
            self::SITUATION_EMERGENCY => ['color' => 'red', 'icon' => 'ti-urgent'],
            self::SITUATION_ABNORMAL  => ['color' => 'orange', 'icon' => 'ti-alert-circle'],
            default                   => ['color' => 'secondary', 'icon' => 'ti-player-play'],
        };
    }

    /** @return array{color: string, icon: string} */
    public static function statusStyle(string $status): array
    {
        return match (self::status($status)) {
            self::STATUS_ACTIONS    => ['color' => 'blue', 'icon' => 'ti-list-check'],
            self::STATUS_CONTROLLED => ['color' => 'green', 'icon' => 'ti-shield-check'],
            default                 => ['color' => 'orange', 'icon' => 'ti-eye'],
        };
    }

    /** @param list<string> $allowed */
    private static function oneOf(mixed $value, array $allowed, string $default): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }

    private static function blank(mixed $value): bool
    {
        return trim(is_scalar($value) ? (string) $value : '') === '';
    }
}
