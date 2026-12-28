<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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

namespace GlpiPlugin\Grcmanager\Services\Regulatory;

/**
 * Issue #1869 : règles de la veille réglementaire (mesure A.5.31, exigence 4.2), PHP pur : états d'une
 * évolution réglementaire, décision d'applicabilité, actions qui en découlent et synthèse.
 *
 * Une évolution arrive « à qualifier » ; une personne la déclare applicable (analyse d'impact
 * obligatoire) ou non applicable (motif obligatoire) ; applicable, elle se clôt quand ses actions le
 * sont. Aucun état ne change sans décision d'une personne.
 */
final class RegulatoryChangeRules
{
    public const STATUS_TO_QUALIFY = 'to_qualify';
    public const STATUS_APPLICABLE = 'applicable';
    public const STATUS_NOT_APPLICABLE = 'not_applicable';
    public const STATUS_CLOSED = 'closed';
    public const STATUSES = [
        self::STATUS_TO_QUALIFY, self::STATUS_APPLICABLE, self::STATUS_NOT_APPLICABLE, self::STATUS_CLOSED,
    ];

    public const NATURE_NEW = 'new_text';
    public const NATURE_AMENDMENT = 'amendment';
    public const NATURE_IMPLEMENTING = 'implementing_act';
    public const NATURE_TRANSPOSITION = 'transposition';
    public const NATURE_GUIDANCE = 'guidance';
    public const NATURE_DECISION = 'decision';
    public const NATURE_REPEAL = 'repeal';
    public const NATURE_CONTRACT = 'contract';
    public const NATURE_OTHER = 'other';
    public const NATURES = [
        self::NATURE_NEW, self::NATURE_AMENDMENT, self::NATURE_IMPLEMENTING, self::NATURE_TRANSPOSITION,
        self::NATURE_GUIDANCE, self::NATURE_DECISION, self::NATURE_REPEAL, self::NATURE_CONTRACT,
        self::NATURE_OTHER,
    ];

    public const AREA_OBLIGATION = 'obligation';
    public const AREA_POLICY = 'policy';
    public const AREA_CONTROL = 'control';
    public const AREA_SOA = 'soa';
    public const AREA_RISK = 'risk';
    public const AREA_SUPPLIER = 'supplier';
    public const AREA_TRAINING = 'training';
    public const AREA_OTHER = 'other';
    public const AREAS = [
        self::AREA_OBLIGATION, self::AREA_POLICY, self::AREA_CONTROL, self::AREA_SOA, self::AREA_RISK,
        self::AREA_SUPPLIER, self::AREA_TRAINING, self::AREA_OTHER,
    ];

    public const TASK_OPEN = 'open';
    public const TASK_DONE = 'done';
    public const TASK_JUSTIFIED = 'justified';
    public const TASK_STATUSES = [self::TASK_OPEN, self::TASK_DONE, self::TASK_JUSTIFIED];

    public const ERROR_CLOSED = 'closed';
    public const ERROR_IMPACT = 'impact';
    public const ERROR_REASON = 'reason';
    public const ERROR_NOT_APPLICABLE_YET = 'not_applicable_yet';
    public const ERROR_TASKS_OPEN = 'tasks_open';
    public const ERROR_CLOSING_COMMENT = 'closing_comment';
    public const ERROR_NOT_CLOSED = 'not_closed';
    public const ERROR_JUSTIFICATION = 'justification';

    /** Origine d'une évolution saisie à la main ; sinon la clé de la source publique. */
    public const ORIGIN_MANUAL = 'manual';

    public static function status(mixed $value): string
    {
        return in_array($value, self::STATUSES, true) ? (string) $value : self::STATUS_TO_QUALIFY;
    }

    public static function nature(mixed $value): string
    {
        return in_array($value, self::NATURES, true) ? (string) $value : self::NATURE_OTHER;
    }

    public static function area(mixed $value): string
    {
        return in_array($value, self::AREAS, true) ? (string) $value : self::AREA_OTHER;
    }

    public static function taskStatus(mixed $value): string
    {
        return in_array($value, self::TASK_STATUSES, true) ? (string) $value : self::TASK_OPEN;
    }

    /** Date AAAA-MM-JJ valide, ou null. */
    public static function date(mixed $value): ?string
    {
        $value = is_string($value) ? substr(trim($value), 0, 10) : '';
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }

    /** Date limite de qualification : $days jours après $from ; null si aucun délai n'est réglé. */
    public static function qualifyBy(string $from, int $days): ?string
    {
        $from = self::date($from);

        return $from === null || $days <= 0
            ? null : (new \DateTimeImmutable($from))->modify('+' . $days . ' days')->format('Y-m-d');
    }

    /** @return array{color: string, icon: string} */
    public static function statusStyle(string $status): array
    {
        return match ($status) {
            self::STATUS_APPLICABLE     => ['color' => 'info', 'icon' => 'ti-progress'],
            self::STATUS_NOT_APPLICABLE => ['color' => 'secondary', 'icon' => 'ti-circle-minus'],
            self::STATUS_CLOSED         => ['color' => 'success', 'icon' => 'ti-circle-check'],
            default                     => ['color' => 'warning', 'icon' => 'ti-help-circle'],
        };
    }

    /** @return array{color: string, icon: string} */
    public static function taskStatusStyle(string $status): array
    {
        return match ($status) {
            self::TASK_DONE      => ['color' => 'success', 'icon' => 'ti-circle-check'],
            self::TASK_JUSTIFIED => ['color' => 'secondary', 'icon' => 'ti-circle-minus'],
            default              => ['color' => 'warning', 'icon' => 'ti-hourglass'],
        };
    }

    /** @param array<string, mixed> $task */
    public static function taskClosed(array $task): bool
    {
        return self::taskStatus($task['status'] ?? '') !== self::TASK_OPEN;
    }

    /** @param list<array<string, mixed>> $tasks */
    public static function openTasks(array $tasks): int
    {
        return count(array_filter($tasks, static fn (array $task): bool => !self::taskClosed($task)));
    }

    /** Une action écartée demande une justification. */
    public static function taskError(string $status, string $justification): string
    {
        return $status === self::TASK_JUSTIFIED && trim($justification) === '' ? self::ERROR_JUSTIFICATION : '';
    }

    /**
     * Décision d'applicabilité : impact obligatoire si applicable, motif sinon ; une évolution close se
     * rouvre d'abord ; une évolution qui a des actions ouvertes ne devient pas « non applicable ».
     *
     * @param list<array<string, mixed>> $tasks
     */
    public static function qualifyError(
        string $status,
        bool $applicable,
        string $impact,
        string $reason,
        array $tasks
    ): string {
        if ($status === self::STATUS_CLOSED) {
            return self::ERROR_CLOSED;
        }
        if ($applicable) {
            return trim($impact) === '' ? self::ERROR_IMPACT : '';
        }
        if (trim($reason) === '') {
            return self::ERROR_REASON;
        }

        return self::openTasks($tasks) > 0 ? self::ERROR_TASKS_OPEN : '';
    }

    /** L'analyse d'impact ou le motif d'une décision prise ne s'efface pas. */
    public static function textError(string $status, string $impact, string $reason): string
    {
        return match ($status) {
            self::STATUS_APPLICABLE, self::STATUS_CLOSED => trim($impact) === '' ? self::ERROR_IMPACT : '',
            self::STATUS_NOT_APPLICABLE                  => trim($reason) === '' ? self::ERROR_REASON : '',
            default                                      => '',
        };
    }

    /**
     * Clôture : évolution applicable, sans action ouverte ; sans aucune action, un commentaire dit
     * pourquoi rien n'était à faire.
     *
     * @param list<array<string, mixed>> $tasks
     */
    public static function closeError(string $status, array $tasks, string $comment): string
    {
        if ($status !== self::STATUS_APPLICABLE) {
            return self::ERROR_NOT_APPLICABLE_YET;
        }
        if (self::openTasks($tasks) > 0) {
            return self::ERROR_TASKS_OPEN;
        }

        return $tasks === [] && trim($comment) === '' ? self::ERROR_CLOSING_COMMENT : '';
    }

    /** Évolution encore à qualifier après sa date limite. */
    public static function isOverdue(mixed $qualifyBy, string $status, string $today): bool
    {
        $qualifyBy = self::date($qualifyBy);

        return $status === self::STATUS_TO_QUALIFY && $qualifyBy !== null && $qualifyBy < $today;
    }

    /**
     * Qualifiée dans le délai ? null : pas encore qualifiée et délai non dépassé, ou sans délai.
     *
     * @param array<string, mixed> $row
     */
    public static function onTime(array $row, string $today): ?bool
    {
        $limit = self::date($row['date_qualify_by'] ?? null);
        if ($limit === null) {
            return null;
        }
        $qualified = self::date($row['date_qualification'] ?? null);
        if ($qualified !== null && self::status($row['status'] ?? '') !== self::STATUS_TO_QUALIFY) {
            return $qualified <= $limit;
        }

        return $limit < $today ? false : null;
    }

    /**
     * Synthèse des évolutions enregistrées entre $start et $end ; les éléments en attente (à qualifier,
     * en retard, applicables, actions ouvertes) sont comptés quelle que soit leur date.
     *
     * @param list<array<string, mixed>> $changes
     * @param array<int, list<array<string, mixed>>> $tasks par identifiant d'évolution
     * @return array{total: int, qualified: int, applicable: int, not_applicable: int, on_time_rate: int|null,
     *     to_qualify: int, overdue: int, in_progress: int, open_tasks: int, late_tasks: int}
     */
    public static function summarize(array $changes, array $tasks, string $start, string $end): array
    {
        $summary = [
            'total' => 0, 'qualified' => 0, 'applicable' => 0, 'not_applicable' => 0, 'on_time_rate' => null,
            'to_qualify' => 0, 'overdue' => 0, 'in_progress' => 0, 'open_tasks' => 0, 'late_tasks' => 0,
        ];
        $measured = 0;
        $onTime = 0;
        foreach ($changes as $row) {
            $status = self::status($row['status'] ?? '');
            $summary['to_qualify'] += $status === self::STATUS_TO_QUALIFY ? 1 : 0;
            $summary['overdue'] += self::isOverdue($row['date_qualify_by'] ?? null, $status, $end) ? 1 : 0;
            $summary['in_progress'] += $status === self::STATUS_APPLICABLE ? 1 : 0;
            if ($status === self::STATUS_APPLICABLE) {
                foreach ($tasks[(int) ($row['id'] ?? 0)] ?? [] as $task) {
                    if (self::taskClosed($task)) {
                        continue;
                    }
                    $summary['open_tasks']++;
                    $due = self::date($task['date_due'] ?? null);
                    $summary['late_tasks'] += $due !== null && $due < $end ? 1 : 0;
                }
            }
            $created = self::date($row['date_creation'] ?? null);
            if ($created === null || $created < $start || $created > $end) {
                continue;
            }
            $summary['total']++;
            $summary['qualified'] += $status !== self::STATUS_TO_QUALIFY ? 1 : 0;
            $summary['not_applicable'] += $status === self::STATUS_NOT_APPLICABLE ? 1 : 0;
            $summary['applicable'] += in_array($status, [self::STATUS_APPLICABLE, self::STATUS_CLOSED], true) ? 1 : 0;
            $inTime = self::onTime($row, $end);
            if ($inTime !== null) {
                $measured++;
                $onTime += $inTime ? 1 : 0;
            }
        }
        $summary['on_time_rate'] = $measured > 0 ? intdiv(100 * $onTime, $measured) : null;

        return $summary;
    }

    /**
     * Référentiels enregistrés (JSON) ou reçus d'un formulaire, limités aux clés connues.
     *
     * @param list<string> $known
     * @return list<string>
     */
    public static function frameworks(mixed $value, array $known): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        $keys = array_map('strval', array_filter(is_array($value) ? $value : [], 'is_scalar'));

        return array_values(array_unique(array_intersect($keys, $known)));
    }

    /**
     * Identifiants reçus d'une liste à choix multiple : entiers positifs, sans doublon.
     *
     * @return list<int>
     */
    public static function ids(mixed $value): array
    {
        $ids = array_map('intval', array_filter(is_array($value) ? $value : [$value], 'is_numeric'));

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }
}
