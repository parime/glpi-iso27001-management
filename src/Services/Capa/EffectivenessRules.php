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

namespace GlpiPlugin\Grcmanager\Services\Capa;

use GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules;

/**
 * Issue #2060 (articles 10.2 d) et e) des normes ISO de management) : règles des actions d'une
 * non-conformité et de la vérification de leur efficacité, sans accès à la base.
 *
 * Les statuts d'une action sont ceux d'une action de traitement des risques (TreatmentPlanRules).
 */
final class EffectivenessRules
{
    public const TYPE_CORRECTION = 'correction';
    public const TYPE_CORRECTIVE = 'corrective';
    public const TYPE_PREVENTIVE = 'preventive';
    public const TYPES = [self::TYPE_CORRECTION, self::TYPE_CORRECTIVE, self::TYPE_PREVENTIVE];

    /** Textes de la fiche, et le type de l'action qui les suit. */
    public const SOURCES = [
        'correction'        => self::TYPE_CORRECTION,
        'corrective_action' => self::TYPE_CORRECTIVE,
        'preventive_action' => self::TYPE_PREVENTIVE,
    ];

    public const RESULT_EFFECTIVE = 'effective';
    public const RESULT_INEFFECTIVE = 'ineffective';
    public const RESULTS = [self::RESULT_EFFECTIVE, self::RESULT_INEFFECTIVE];

    /** Raisons d'un refus. */
    public const REFUSED_MISSING = 'missing';
    public const REFUSED_RESULT = 'result';
    public const REFUSED_REVIEWER = 'reviewer';
    public const REFUSED_COMMENT = 'comment';
    public const REFUSED_UNFINISHED = 'unfinished';
    public const REFUSED_OWN_ACTION = 'own_action';

    /** Type d'une action, l'action corrective par défaut. */
    public static function normalizeType(mixed $type): string
    {
        return is_string($type) && in_array($type, self::TYPES, true) ? $type : self::TYPE_CORRECTIVE;
    }

    /** Statut de l'action reprise d'un texte, selon celui de sa fiche. */
    public static function statusFrom(string $findingStatus): string
    {
        return match ($findingStatus) {
            'closed', 'verified' => TreatmentPlanRules::STATUS_DONE,
            'in_progress'        => TreatmentPlanRules::STATUS_IN_PROGRESS,
            default              => TreatmentPlanRules::STATUS_PLANNED,
        };
    }

    /**
     * Responsables des actions. Une action sans responsable, ou une fiche sans action, relève du
     * responsable de la fiche.
     *
     * @param list<array<string, mixed>> $actions
     * @return list<int>
     */
    public static function owners(array $actions, int $findingOwner): array
    {
        $owners = $actions === [] ? [$findingOwner] : [];
        foreach ($actions as $action) {
            $owners[] = (int) ($action['users_id'] ?? 0) ?: $findingOwner;
        }

        return array_values(array_unique(array_filter($owners, static fn (int $id): bool => $id > 0)));
    }

    /** @param list<array<string, mixed>> $actions */
    public static function unfinished(array $actions): int
    {
        return count(array_filter(
            $actions,
            static fn (array $a): bool => $a['action_status'] !== TreatmentPlanRules::STATUS_DONE
        ));
    }

    /**
     * Pourquoi une vérification ne peut pas être retenue ; null si elle le peut. Seule une conclusion
     * « efficace » demande des actions terminées : constater plus tôt que cela ne marche pas est utile.
     *
     * @param array<string, mixed>       $review    result, users_id_reviewer, users_id_recorder, comment
     * @param list<array<string, mixed>> $actions
     * @param bool                       $separated le responsable d'une action ne vérifie pas seul
     */
    public static function refusal(array $review, array $actions, int $findingOwner, bool $separated): ?string
    {
        if (!in_array($review['result'] ?? '', self::RESULTS, true)) {
            return self::REFUSED_RESULT;
        }
        if ((int) ($review['users_id_reviewer'] ?? 0) <= 0) {
            return self::REFUSED_REVIEWER;
        }
        if (trim((string) ($review['comment'] ?? '')) === '') {
            return self::REFUSED_COMMENT;
        }
        if ($review['result'] === self::RESULT_EFFECTIVE && self::unfinished($actions) > 0) {
            return self::REFUSED_UNFINISHED;
        }

        return $separated && self::isOwnReview($review, $actions, $findingOwner) ? self::REFUSED_OWN_ACTION : null;
    }

    /**
     * La personne qui vérifie, ou celle qui enregistre le résultat, est responsable d'une des actions.
     *
     * @param array<string, mixed>       $review
     * @param list<array<string, mixed>> $actions
     */
    public static function isOwnReview(array $review, array $actions, int $findingOwner): bool
    {
        return array_intersect(
            [(int) ($review['users_id_reviewer'] ?? 0), (int) ($review['users_id_recorder'] ?? 0)],
            self::owners($actions, $findingOwner)
        ) !== [];
    }

    /**
     * La fiche peut-elle passer à « Vérifiée » ? Sa dernière vérification doit conclure à l'efficacité ;
     * une vérification faite avant une réouverture ne compte plus.
     *
     * @param list<array<string, mixed>> $reviews vérifications conclues, de la plus récente à la plus ancienne
     * @param list<array<string, mixed>> $actions
     */
    public static function verifiedRefusal(array $reviews, array $actions, int $findingOwner, bool $separated): ?string
    {
        $last = $reviews[0] ?? null;
        if (
            $last === null || (int) ($last['is_superseded'] ?? 0) === 1
            || $last['result'] !== self::RESULT_EFFECTIVE
        ) {
            return self::REFUSED_MISSING;
        }

        return self::refusal($last, $actions, $findingOwner, $separated);
    }

    /**
     * Action qui ne fait que reprendre un texte de la fiche, avec le même responsable et la même
     * échéance : la fiche la rappelle déjà à cette personne.
     *
     * @param array<string, mixed> $action
     * @param array<string, mixed> $finding
     */
    public static function repeatsFinding(array $action, array $finding): bool
    {
        return (string) ($action['source_field'] ?? '') !== ''
            && (int) $action['users_id'] === (int) $finding['users_id']
            && (string) ($action['due_date'] ?? '') === (string) ($finding['due_date'] ?? '');
    }
}
