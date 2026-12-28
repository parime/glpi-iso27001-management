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

namespace GlpiPlugin\Grcmanager\Services\Governance;

use DateTimeImmutable;

/**
 * Issue #1864 : règles pures de la planification des modifications du SMSI (exigence 6.3), sans
 * GLPI (tests/Unit/Services/Governance/IsmsChangeRulesTest.php).
 *
 * - Cycle : proposée, approuvée, en cours, réalisée, abandonnée. « Approuvée » ne s'obtient que par
 *   l'action d'approbation (jamais par la liste des statuts) ; une modification refusée est
 *   abandonnée, avec le motif du refus.
 * - Approbation : jamais par le demandeur ; si des approbateurs sont réglés, seulement par eux.
 * - Tâches de mise à jour (analyse d'impact) : une par domaine touché. La modification ne passe à
 *   « réalisée » que lorsque chacune est faite, ou écartée avec une justification.
 * - Preuve de l'exigence 6.3 : modifications des douze derniers mois, réalisées, réalisées avec une
 *   analyse d'impact complète, revues après la mise en œuvre, en retard.
 */
final class IsmsChangeRules
{
    public const STATUS_PROPOSED    = 'proposed';
    public const STATUS_APPROVED    = 'approved';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_DONE        = 'done';
    public const STATUS_ABANDONED   = 'abandoned';

    /** Ordre d'affichage. */
    public const STATUSES = [
        self::STATUS_PROPOSED, self::STATUS_APPROVED, self::STATUS_IN_PROGRESS, self::STATUS_DONE,
        self::STATUS_ABANDONED,
    ];

    /** Statuts encore ouverts (à suivre, comptés en retard après la date prévue). */
    public const OPEN_STATUSES = [self::STATUS_PROPOSED, self::STATUS_APPROVED, self::STATUS_IN_PROGRESS];

    /** Passages permis par la liste des statuts de la fiche (l'approbation a son action). */
    private const TRANSITIONS = [
        self::STATUS_PROPOSED    => [self::STATUS_ABANDONED],
        self::STATUS_APPROVED    => [self::STATUS_IN_PROGRESS, self::STATUS_DONE, self::STATUS_ABANDONED],
        self::STATUS_IN_PROGRESS => [self::STATUS_DONE, self::STATUS_ABANDONED],
        self::STATUS_DONE        => [self::STATUS_IN_PROGRESS],
        self::STATUS_ABANDONED   => [self::STATUS_PROPOSED],
    ];

    public const REASON_ORGANISATION = 'organisation';
    public const REASON_SITE         = 'site';
    public const REASON_ACQUISITION  = 'acquisition';
    public const REASON_SUPPLIER     = 'supplier';
    public const REASON_TECHNOLOGY   = 'technology';
    public const REASON_PEOPLE       = 'people';
    public const REASON_FRAMEWORK    = 'framework';
    public const REASON_REGULATION   = 'regulation';
    public const REASON_IMPROVEMENT  = 'improvement';
    public const REASON_OTHER        = 'other';

    public const REASONS = [
        self::REASON_ORGANISATION, self::REASON_SITE, self::REASON_ACQUISITION, self::REASON_SUPPLIER,
        self::REASON_TECHNOLOGY, self::REASON_PEOPLE, self::REASON_FRAMEWORK, self::REASON_REGULATION,
        self::REASON_IMPROVEMENT, self::REASON_OTHER,
    ];

    /** Domaines de l'analyse d'impact : chacun devient une tâche de mise à jour. */
    public const AREA_SCOPE            = 'scope';
    public const AREA_CONTEXT          = 'context';
    public const AREA_RISKS            = 'risks';
    public const AREA_SOA              = 'soa';
    public const AREA_POLICIES         = 'policies';
    public const AREA_RESPONSIBILITIES = 'responsibilities';
    public const AREA_TRAINING         = 'training';
    public const AREA_COMMUNICATION    = 'communication';
    public const AREA_OTHER            = 'other';

    public const AREAS = [
        self::AREA_SCOPE, self::AREA_CONTEXT, self::AREA_RISKS, self::AREA_SOA, self::AREA_POLICIES,
        self::AREA_RESPONSIBILITIES, self::AREA_TRAINING, self::AREA_COMMUNICATION, self::AREA_OTHER,
    ];

    public const TASK_OPEN      = 'open';
    public const TASK_DONE      = 'done';
    public const TASK_JUSTIFIED = 'justified';

    public const TASK_STATUSES = [self::TASK_OPEN, self::TASK_DONE, self::TASK_JUSTIFIED];

    /** Erreurs renvoyées par les contrôles (traduites par la classe GLPI). */
    public const ERROR_TRANSITION       = 'transition';
    public const ERROR_APPROVE_BY_LIST  = 'approve_by_list';
    public const ERROR_TASKS_OPEN       = 'tasks_open';
    public const ERROR_JUSTIFICATION    = 'justification';
    public const ERROR_NOT_PROPOSED     = 'not_proposed';
    public const ERROR_SELF_APPROVAL    = 'self_approval';
    public const ERROR_NOT_APPROVER     = 'not_approver';
    public const ERROR_REJECTION_REASON = 'rejection_reason';
    public const ERROR_REVIEW_TOO_EARLY = 'review_too_early';

    /** Fenêtre de la preuve de l'exigence 6.3. */
    public const EVIDENCE_MONTHS = 12;

    public static function status(mixed $value): string
    {
        return in_array($value, self::STATUSES, true) ? (string) $value : self::STATUS_PROPOSED;
    }

    public static function reason(mixed $value): string
    {
        return in_array($value, self::REASONS, true) ? (string) $value : self::REASON_OTHER;
    }

    public static function area(mixed $value): string
    {
        return in_array($value, self::AREAS, true) ? (string) $value : self::AREA_OTHER;
    }

    public static function taskStatus(mixed $value): string
    {
        return in_array($value, self::TASK_STATUSES, true) ? (string) $value : self::TASK_OPEN;
    }

    /** Date AAAA-MM-JJ valide, sinon null. */
    public static function date(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }

    /**
     * Couleur (Tabler) et icône d'un statut.
     *
     * @return array{color: string, icon: string}
     */
    public static function statusStyle(string $status): array
    {
        return match ($status) {
            self::STATUS_APPROVED    => ['color' => 'info', 'icon' => 'ti-circle-check'],
            self::STATUS_IN_PROGRESS => ['color' => 'warning', 'icon' => 'ti-progress'],
            self::STATUS_DONE        => ['color' => 'success', 'icon' => 'ti-flag-check'],
            self::STATUS_ABANDONED   => ['color' => 'secondary', 'icon' => 'ti-ban'],
            default                  => ['color' => 'primary', 'icon' => 'ti-bulb'],
        };
    }

    /** @return array{color: string, icon: string} */
    public static function taskStatusStyle(string $status): array
    {
        return match ($status) {
            self::TASK_DONE      => ['color' => 'success', 'icon' => 'ti-check'],
            self::TASK_JUSTIFIED => ['color' => 'secondary', 'icon' => 'ti-circle-minus'],
            default              => ['color' => 'warning', 'icon' => 'ti-hourglass'],
        };
    }

    /**
     * Passage de statut par la fiche (pas par l'approbation). Le même statut est toujours permis.
     * Renvoie un code d'erreur, ou '' si le passage est permis.
     *
     * @param list<array{status: string, justification?: string|null}> $tasks
     */
    public static function transitionError(string $old, string $new, array $tasks): string
    {
        if ($old === $new) {
            return '';
        }
        if ($new === self::STATUS_APPROVED) {
            return self::ERROR_APPROVE_BY_LIST;
        }
        if (!in_array($new, self::TRANSITIONS[$old] ?? [], true)) {
            return self::ERROR_TRANSITION;
        }
        if ($new === self::STATUS_DONE && !self::tasksClosed($tasks)) {
            return self::ERROR_TASKS_OPEN;
        }

        return '';
    }

    /**
     * Toutes les tâches sont-elles faites, ou écartées avec une justification ? Vrai sans tâche : la
     * preuve distingue alors une modification réalisée sans analyse d'impact.
     *
     * @param list<array{status: string, justification?: string|null}> $tasks
     */
    public static function tasksClosed(array $tasks): bool
    {
        foreach ($tasks as $task) {
            if (!self::taskClosed($task)) {
                return false;
            }
        }

        return true;
    }

    /** @param array{status: string, justification?: string|null} $task */
    public static function taskClosed(array $task): bool
    {
        $status = self::taskStatus($task['status'] ?? '');

        return $status === self::TASK_DONE
            || ($status === self::TASK_JUSTIFIED && trim((string) ($task['justification'] ?? '')) !== '');
    }

    /** Une tâche écartée doit dire pourquoi. Renvoie un code d'erreur ou ''. */
    public static function taskError(string $status, ?string $justification): string
    {
        return $status === self::TASK_JUSTIFIED && trim((string) $justification) === ''
            ? self::ERROR_JUSTIFICATION
            : '';
    }

    /**
     * La personne $approverId peut-elle approuver (ou refuser) la modification ? Code d'erreur ou ''.
     *
     * @param list<int> $approvers approbateurs réglés ; vide : toute personne qui peut modifier
     */
    public static function approvalError(string $status, int $approverId, int $requesterId, array $approvers): string
    {
        if ($status !== self::STATUS_PROPOSED) {
            return self::ERROR_NOT_PROPOSED;
        }
        if ($approverId <= 0 || $approverId === $requesterId) {
            return self::ERROR_SELF_APPROVAL;
        }
        if ($approvers !== [] && !in_array($approverId, $approvers, true)) {
            return self::ERROR_NOT_APPROVER;
        }

        return '';
    }

    /** Un refus doit être motivé. */
    public static function rejectionError(?string $comment): string
    {
        return trim((string) $comment) === '' ? self::ERROR_REJECTION_REASON : '';
    }

    /** La revue après mise en œuvre ne se note que sur une modification réalisée. */
    public static function reviewError(string $status, ?string $reviewDate, ?string $reviewComment): string
    {
        $hasReview = $reviewDate !== null || trim((string) $reviewComment) !== '';

        return $hasReview && $status !== self::STATUS_DONE ? self::ERROR_REVIEW_TOO_EARLY : '';
    }

    public static function isOverdue(?string $plannedDate, string $status, string $today): bool
    {
        $planned = self::date($plannedDate);

        return $planned !== null && $planned < $today && in_array($status, self::OPEN_STATUSES, true);
    }

    /**
     * Domaines de l'analyse d'impact encore sans tâche, dans l'ordre de AREAS (« autre » toujours
     * proposé : plusieurs tâches libres sont possibles).
     *
     * @param list<string> $existingAreas
     * @return list<string>
     */
    public static function areasWithoutTask(array $existingAreas): array
    {
        return array_values(array_filter(
            self::AREAS,
            static fn (string $area): bool => $area === self::AREA_OTHER || !in_array($area, $existingAreas, true)
        ));
    }

    /**
     * Domaines cochés retenus : connus, sans doublon, sans ceux qui ont déjà leur tâche.
     *
     * @param array<mixed> $checked
     * @param list<string> $existingAreas
     * @return list<string>
     */
    public static function areasToCreate(array $checked, array $existingAreas): array
    {
        $allowed = self::areasWithoutTask($existingAreas);
        $areas = [];
        foreach ($checked as $area) {
            if (is_string($area) && in_array($area, $allowed, true) && !in_array($area, $areas, true)) {
                $areas[] = $area;
            }
        }

        return $areas;
    }

    /** Début de la fenêtre de la preuve (douze mois avant $today). */
    public static function evidenceStart(string $today): string
    {
        return (new DateTimeImmutable($today))->modify('-' . self::EVIDENCE_MONTHS . ' months')->format('Y-m-d');
    }

    /**
     * Synthèse des modifications : compteurs pour la preuve de 6.3, la revue de direction et la carte.
     * $changes : lignes (id, status, date_planned, date_creation, date_done, date_review) ; $tasks :
     * tâches par identifiant de modification. Fenêtre : créées ou réalisées depuis $start.
     *
     * @param list<array<string, mixed>> $changes
     * @param array<int, list<array{status: string, justification?: string|null}>> $tasks
     * @return array{total: int, open: int, overdue: int, done: int, done_complete: int, reviewed: int,
     *     abandoned: int, open_tasks: int, complete_rate: int|null}
     */
    public static function summarize(array $changes, array $tasks, string $start, string $today): array
    {
        $summary = [
            'total' => 0, 'open' => 0, 'overdue' => 0, 'done' => 0, 'done_complete' => 0, 'reviewed' => 0,
            'abandoned' => 0, 'open_tasks' => 0,
        ];
        foreach ($changes as $change) {
            $status = self::status($change['status'] ?? '');
            $created = substr((string) ($change['date_creation'] ?? ''), 0, 10);
            $done = self::date($change['date_done'] ?? null);
            $isOpen = in_array($status, self::OPEN_STATUSES, true);
            // Ouvertes : toutes ; closes : seulement celles de la fenêtre.
            if (!$isOpen && $created < $start && ($done === null || $done < $start)) {
                continue;
            }
            $changeTasks = $tasks[(int) ($change['id'] ?? 0)] ?? [];
            $summary['total']++;
            foreach ($changeTasks as $task) {
                if ($isOpen && !self::taskClosed($task)) {
                    $summary['open_tasks']++;
                }
            }
            if ($isOpen) {
                $summary['open']++;
                if (self::isOverdue($change['date_planned'] ?? null, $status, $today)) {
                    $summary['overdue']++;
                }
            } elseif ($status === self::STATUS_DONE) {
                $summary['done']++;
                if ($changeTasks !== [] && self::tasksClosed($changeTasks)) {
                    $summary['done_complete']++;
                }
                if (self::date($change['date_review'] ?? null) !== null) {
                    $summary['reviewed']++;
                }
            } else {
                $summary['abandoned']++;
            }
        }
        $summary['complete_rate'] = $summary['done'] === 0
            ? null
            : (int) round(100 * $summary['done_complete'] / $summary['done']);

        return $summary;
    }
}
