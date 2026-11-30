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

namespace GlpiPlugin\Grcmanager\Services\Risk;

use GlpiPlugin\Grcmanager\Services\Policy\OperatingProcedureRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLifecycle;

/**
 * Issue #1200 : règles, en PHP pur, d'un élément du plan de traitement relié à un projet GLPI, à
 * une politique ou à une procédure d'exploitation (une procédure est une politique de catégorie
 * « procédure d'exploitation », voir OperatingProcedureRules).
 *
 * L'état de l'élément lié est recopié dans le statut de l'action (planned, in_progress, done) : tout
 * ce qui lit le plan (efficacité du traitement, trajectoire, cartes, rappels d'échéance) le voit
 * sans rien connaître des projets ni des politiques. La recopie se fait à chaque lecture du plan et
 * par la tâche planifiée des échéances (voir \GlpiPlugin\Grcmanager\RiskTreatmentItem).
 *
 * - Projet : terminé (état final ou 100 %) = fait ; commencé (avancement > 0) = en cours ; sinon
 *   prévu. La date de réalisation est la fin réelle du projet.
 * - Politique ou procédure : approuvée = fait (le texte est en vigueur ; une revue en retard est
 *   signalée à part, sans changer le statut) ; brouillon = en cours (le texte s'écrit) ; archivée =
 *   prévu (le texte ne traite plus le risque, à remplacer). La date de réalisation est la date
 *   d'approbation.
 */
final class TreatmentItemRules
{
    public const KIND_PROJECT   = 'project';
    public const KIND_POLICY    = 'policy';
    public const KIND_PROCEDURE = 'operating_procedure';

    /** @var list<string> */
    public const KINDS = [self::KIND_PROJECT, self::KIND_POLICY, self::KIND_PROCEDURE];

    public const ITEMTYPE_PROJECT = 'Project';
    public const ITEMTYPE_POLICY  = 'GlpiPlugin\\Grcmanager\\Policy';

    /** @var list<string> */
    public const ITEMTYPES = [self::ITEMTYPE_PROJECT, self::ITEMTYPE_POLICY];

    public static function isKind(?string $kind): bool
    {
        return in_array($kind, self::KINDS, true);
    }

    public static function isItemtype(?string $itemtype): bool
    {
        return in_array($itemtype, self::ITEMTYPES, true);
    }

    /** Type GLPI porté par une sorte d'élément (les deux textes vont dans la bibliothèque). */
    public static function itemtypeForKind(string $kind): string
    {
        return $kind === self::KIND_PROJECT ? self::ITEMTYPE_PROJECT : self::ITEMTYPE_POLICY;
    }

    /**
     * Sorte d'un élément lié, d'après son type et, pour un texte, sa catégorie (vide pour les
     * politiques créées avant l'arrivée des procédures).
     */
    public static function kindFor(string $itemtype, string $category = ''): string
    {
        if ($itemtype === self::ITEMTYPE_PROJECT) {
            return self::KIND_PROJECT;
        }

        return $category === OperatingProcedureRules::CATEGORY_PROCEDURE ? self::KIND_PROCEDURE : self::KIND_POLICY;
    }

    /** Une sorte demandée correspond-elle à la catégorie du texte choisi ? */
    public static function kindMatchesCategory(string $kind, string $category): bool
    {
        return self::kindFor(self::ITEMTYPE_POLICY, $category) === $kind;
    }

    /** Statut d'action recopié d'un projet GLPI (avancement en %, état final atteint). */
    public static function statusFromProject(int $percentDone, bool $isFinished): string
    {
        if ($isFinished || $percentDone >= 100) {
            return TreatmentPlanRules::STATUS_DONE;
        }

        return $percentDone > 0 ? TreatmentPlanRules::STATUS_IN_PROGRESS : TreatmentPlanRules::STATUS_PLANNED;
    }

    /** Statut d'action recopié d'une politique ou d'une procédure (cycle de vie du texte). */
    public static function statusFromPolicy(string $policyStatus): string
    {
        return match ($policyStatus) {
            PolicyLifecycle::STATUS_APPROVED => TreatmentPlanRules::STATUS_DONE,
            PolicyLifecycle::STATUS_DRAFT    => TreatmentPlanRules::STATUS_IN_PROGRESS,
            default                          => TreatmentPlanRules::STATUS_PLANNED,
        };
    }

    /** Un texte approuvé dont la prochaine revue est passée : signalé, sans changer le statut. */
    public static function isReviewDue(string $policyStatus, ?string $nextReview, string $today): bool
    {
        if ($policyStatus !== PolicyLifecycle::STATUS_APPROVED || $nextReview === null || $nextReview === '') {
            return false;
        }

        return substr($nextReview, 0, 10) < $today;
    }

    /**
     * Champs recopiés sur l'action pour un projet : statut et date de réalisation (fin réelle du
     * projet, sinon la date du jour quand il se termine, sinon aucune).
     *
     * @return array{status: string, completion_date: ?string}
     */
    public static function mirrorProject(int $percentDone, bool $isFinished, ?string $realEnd, string $today): array
    {
        $status = self::statusFromProject($percentDone, $isFinished);

        return [
            'status'          => $status,
            'completion_date' => $status === TreatmentPlanRules::STATUS_DONE
                ? (self::dateOrNull($realEnd) ?? $today) : null,
        ];
    }

    /**
     * Champs recopiés sur l'action pour un texte : statut et date de réalisation (approbation).
     *
     * @return array{status: string, completion_date: ?string}
     */
    public static function mirrorPolicy(string $policyStatus, ?string $approvalDate, string $today): array
    {
        $status = self::statusFromPolicy($policyStatus);

        return [
            'status'          => $status,
            'completion_date' => $status === TreatmentPlanRules::STATUS_DONE
                ? (self::dateOrNull($approvalDate) ?? $today) : null,
        ];
    }

    /**
     * Quand un élément lié a disparu (projet supprimé définitivement sans passer par le rappel de
     * GLPI, base restaurée...), l'action garde son dernier statut : rien n'est inventé.
     *
     * @param array<string, mixed> $row
     * @return array{status: string, completion_date: ?string}
     */
    public static function mirrorMissing(array $row): array
    {
        return [
            'status'          => TreatmentPlanRules::normalizeStatus(
                isset($row['status']) ? (string) $row['status'] : null
            ),
            'completion_date' => self::dateOrNull(
                isset($row['completion_date']) ? (string) $row['completion_date'] : null
            ),
        ];
    }

    /** Date au format AAAA-MM-JJ, ou null pour une valeur vide ou nulle de GLPI. */
    public static function dateOrNull(?string $value): ?string
    {
        if ($value === null || $value === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }

        return substr($value, 0, 10);
    }
}
