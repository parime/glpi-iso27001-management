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

namespace GlpiPlugin\Grcmanager\Traits;

use GlpiPlugin\Grcmanager\MySpace;
use GlpiPlugin\Grcmanager\Services\Approval\FrozenContentRules;
use GlpiPlugin\Grcmanager\Services\Control\SoaApprovalLogic as Approval;
use GlpiPlugin\Grcmanager\Services\Responsibility\MatrixVersionRules as Review;
use GlpiPlugin\Grcmanager\SoaVersion;
use Html;
use Session;

/**
 * Versions figées d'un contenu de l'entité active, approuvées par la direction : matrice des
 * responsabilités (#1415) et périmètre du SMSI (#1863).
 *
 * Une révision garde l'auteur, le motif, les changements depuis la dernière version approuvée,
 * l'empreinte et la prochaine revue. L'auteur ne peut pas s'approuver lui-même ; un refus suffit à
 * refuser la version, l'accord de tous l'approuve ; une nouvelle révision rend obsolète celle qui
 * attendait encore.
 *
 * La classe qui l'utilise étend CommonDBTM et déclare getTable() et canView() ; ses tables sont
 * créées par ApprovedVersionSchema.
 */
trait ApprovedVersionTrait
{
    /** @return class-string<FrozenContentRules> règles du contenu figé */
    abstract protected static function versionRules(): string;

    /**
     * Contenu actuel de l'entité active, à figer.
     *
     * @return array<string, mixed>
     */
    abstract public static function currentSnapshot(): array;

    abstract public static function getPageURL(bool $full = true): string;

    /** Fréquence de revue, en mois. */
    abstract protected static function reviewMonths(): int;

    abstract protected static function missingReasonMessage(): string;

    /**
     * Message si le contenu ne peut pas encore être soumis, null sinon.
     *
     * @param array<string, mixed> $snapshot
     */
    abstract protected static function snapshotError(array $snapshot): ?string;

    /**
     * Changements à afficher, une ligne par changement.
     *
     * @param array<string, mixed> $changes
     * @return list<array<string, mixed>>
     */
    abstract public static function changeRows(array $changes): array;

    private static function approversTable(): string
    {
        return self::getTable() . '_users';
    }

    private static function versionKey(): string
    {
        return getForeignKeyFieldForTable(self::getTable());
    }

    // Versions créées seulement par requestApproval() et jamais supprimées : c'est l'historique.
    public static function canCreate(): bool
    {
        return false;
    }

    public static function canUpdate(): bool
    {
        return false;
    }

    public static function canDelete(): bool
    {
        return false;
    }

    public static function canPurge(): bool
    {
        return false;
    }

    /**
     * Dernière version au statut donné pour l'entité donnée (par défaut l'entité active).
     *
     * @return array<string, mixed>|null
     */
    public static function latest(string $status, ?int $entityId = null): ?array
    {
        global $DB;

        if (!$DB->tableExists(self::getTable())) {
            return null;
        }
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => ['status' => $status, 'entities_id' => $entityId ?? (int) Session::getActiveEntity()],
                'ORDER' => 'version DESC',
                'LIMIT' => 1,
            ]) as $row
        ) {
            return $row;
        }

        return null;
    }

    /**
     * Colonne JSON d'une version (snapshot ou changes), tableau vide si illisible.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function decode(array $row, string $column): array
    {
        $data = json_decode((string) ($row[$column] ?? ''), true);

        return is_array($data) ? $data : [];
    }

    /**
     * @return list<array{users_id: int, name: string, status: string, status_label: string,
     *     date_answered: string, comment: string}>
     */
    public static function getApprovers(int $versionId): array
    {
        global $DB;

        $answers = SoaVersion::getAnswerLabels();
        $approvers = [];
        foreach (
            $DB->request([
                'FROM'  => self::approversTable(),
                'WHERE' => [self::versionKey() => $versionId],
                'ORDER' => 'id ASC',
            ]) as $row
        ) {
            $status = (string) $row['status'];
            $approvers[] = [
                'users_id'      => (int) $row['users_id'],
                'name'          => (string) getUserName((int) $row['users_id']),
                'status'        => $status,
                'status_label'  => $answers[$status] ?? $status,
                'date_answered' => (string) Html::convDateTime($row['date_answered']),
                'comment'       => (string) ($row['comment'] ?? ''),
            ];
        }

        return $approvers;
    }

    /**
     * Versions en attente pour lesquelles $usersId n'a pas encore répondu (toutes entités : c'est
     * à lui qu'on les a soumises).
     *
     * @return list<array<string, mixed>>
     */
    public static function pendingForUser(int $usersId): array
    {
        global $DB;

        if ($usersId <= 0 || !$DB->tableExists(self::getTable())) {
            return [];
        }
        $versions = [];
        foreach (
            $DB->request([
                'SELECT'     => ['versions.*'],
                'FROM'       => self::getTable() . ' AS versions',
                'INNER JOIN' => [
                    self::approversTable() . ' AS approvers' => [
                        'FKEY' => ['approvers' => self::versionKey(), 'versions' => 'id'],
                    ],
                ],
                'WHERE'      => [
                    'versions.status'    => Approval::VERSION_PENDING,
                    'approvers.users_id' => $usersId,
                    'approvers.status'   => Approval::ANSWER_PENDING,
                ],
                'ORDER'      => 'versions.id DESC',
            ]) as $row
        ) {
            $versions[] = $row;
        }

        return $versions;
    }

    /**
     * Fige le contenu de l'entité active et le soumet aux approbateurs.
     *
     * @param list<int> $approverIds
     * @return int ID de la nouvelle version, 0 en cas de refus (message ajouté)
     */
    public static function requestApproval(array $approverIds, string $reason, string $comment, mixed $nextReview): int
    {
        global $DB;

        $requesterId = (int) Session::getLoginUserID();
        $approverIds = array_values(array_unique(array_filter(
            array_map('intval', $approverIds),
            static fn (int $id): bool => $id > 0
        )));
        // Séparation des tâches : l'auteur de la révision ne l'approuve pas lui-même.
        if (in_array($requesterId, $approverIds, true)) {
            $approverIds = array_values(array_diff($approverIds, [$requesterId]));
            Session::addMessageAfterRedirect(
                __('You cannot approve your own request: you have been removed from the approvers.', 'grcmanager'),
                false,
                WARNING
            );
        }
        if ($approverIds === []) {
            Session::addMessageAfterRedirect(__('Choose at least one approver.', 'grcmanager'), false, ERROR);

            return 0;
        }
        $reason = trim($reason);
        if ($reason === '') {
            Session::addMessageAfterRedirect(self::missingReasonMessage(), false, ERROR);

            return 0;
        }
        $rules = self::versionRules();
        $snapshot = self::currentSnapshot();
        $error = self::snapshotError($snapshot);
        if ($error !== null) {
            Session::addMessageAfterRedirect($error, false, ERROR);

            return 0;
        }

        $entityId = (int) Session::getActiveEntity();
        $approved = self::latest(Approval::VERSION_APPROVED, $entityId);
        $changes = $approved !== null
            ? $rules::changes(self::decode($approved, 'snapshot'), $snapshot) + ['since' => (int) $approved['version']]
            : ['since' => 0];
        $now = date('Y-m-d H:i:s');
        $last = (int) ($DB->request([
            'SELECT' => ['MAX' => 'version AS v'],
            'FROM'   => self::getTable(),
            'WHERE'  => ['entities_id' => $entityId],
        ])->current()['v'] ?? 0);

        // Une version encore en attente devient obsolète : elle ne décrit plus le contenu à approuver.
        $DB->update(
            self::getTable(),
            ['status' => Approval::VERSION_OBSOLETE, 'date_mod' => $now],
            ['status' => Approval::VERSION_PENDING, 'entities_id' => $entityId]
        );
        $DB->insert(self::getTable(), [
            'entities_id'      => $entityId,
            'is_recursive'     => 1,
            'version'          => $last + 1,
            'status'           => Approval::VERSION_PENDING,
            'fingerprint'      => $rules::fingerprint($snapshot),
            'snapshot'         => (string) json_encode($snapshot, JSON_UNESCAPED_UNICODE),
            'changes'          => (string) json_encode($changes, JSON_UNESCAPED_UNICODE),
            'reason'           => $reason,
            'comment'          => trim($comment),
            'users_id'         => $requesterId,
            'date_next_review' => $rules::chosenReviewDate($nextReview, date('Y-m-d'), self::reviewMonths()),
            'date_creation'    => $now,
            'date_mod'         => $now,
        ]);
        $id = (int) $DB->insertId();
        if ($id <= 0) {
            return 0;
        }
        foreach ($approverIds as $approverId) {
            $DB->insert(self::approversTable(), [
                self::versionKey() => $id,
                'users_id'         => $approverId,
                'status'           => Approval::ANSWER_PENDING,
                'date_creation'    => $now,
            ]);
        }

        return $id;
    }

    /**
     * Réponse d'un approbateur désigné, seulement tant que la version est en attente.
     */
    public static function answer(int $versionId, int $usersId, bool $approve, string $comment): bool
    {
        global $DB;

        $version = new self();
        if (
            $usersId <= 0
            || !$version->getFromDB($versionId)
            || (string) $version->fields['status'] !== Approval::VERSION_PENDING
        ) {
            return false;
        }
        $now = date('Y-m-d H:i:s');
        $DB->update(self::approversTable(), [
            'status'        => $approve ? Approval::ANSWER_APPROVED : Approval::ANSWER_REJECTED,
            'comment'       => trim($comment),
            'date_answered' => $now,
        ], [
            self::versionKey() => $versionId,
            'users_id'         => $usersId,
            'status'           => Approval::ANSWER_PENDING,
        ]);
        if ($DB->affectedRows() === 0) {
            return false;
        }
        $status = Approval::versionStatus(array_column(self::getApprovers($versionId), 'status'));
        if ($status !== Approval::VERSION_PENDING) {
            $DB->update(
                self::getTable(),
                ['status' => $status, 'date_answered' => $now, 'date_mod' => $now],
                ['id' => $versionId]
            );
        }

        return true;
    }

    /**
     * Historique des révisions de l'entité active, la plus récente d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public static function history(): array
    {
        global $DB;

        $rules = self::versionRules();
        $statuses = SoaVersion::getStatuses();
        $history = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => ['entities_id' => (int) Session::getActiveEntity()],
                'ORDER' => 'version DESC',
            ]) as $row
        ) {
            $changes = self::decode($row, 'changes');
            $history[] = [
                'id'           => (int) $row['id'],
                'version'      => (int) $row['version'],
                'status'       => (string) $row['status'],
                'status_label' => $statuses[$row['status']] ?? (string) $row['status'],
                'date'         => (string) Html::convDateTime($row['date_creation']),
                'author'       => (string) getUserName((int) $row['users_id']),
                'reason'       => (string) ($row['reason'] ?? ''),
                'comment'      => (string) ($row['comment'] ?? ''),
                'answered_at'  => (string) Html::convDateTime($row['date_answered']),
                'next_review'  => (string) Html::convDate($row['date_next_review']),
                'fingerprint'  => (string) $row['fingerprint'],
                'changes'      => self::changeRows($changes),
                'change_count' => $rules::changeCount($changes),
                'since'        => (int) ($changes['since'] ?? 0),
                'approvers'    => self::getApprovers((int) $row['id']),
                'pdf_url'      => self::getPageURL() . '?pdf=' . (int) $row['id'],
            ];
        }

        return $history;
    }

    /**
     * Revues à mener par $usersId : auteur de la dernière version approuvée d'une
     * entité, aucune révision en attente, échéance proche ou dépassée.
     *
     * @return list<array{id: int, version: int, entities_id: int, date_next_review: string}>
     */
    public static function reviewsDueFor(int $usersId, string $today): array
    {
        global $DB;

        if ($usersId <= 0 || !$DB->tableExists(self::getTable())) {
            return [];
        }
        $latest = $pendingEntities = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'version', 'entities_id', 'status', 'users_id', 'date_next_review'],
                'FROM'   => self::getTable(),
                'WHERE'  => ['status' => [Approval::VERSION_APPROVED, Approval::VERSION_PENDING]],
                'ORDER'  => 'version DESC',
            ]) as $row
        ) {
            $entityId = (int) $row['entities_id'];
            if ($row['status'] === Approval::VERSION_PENDING) {
                $pendingEntities[$entityId] = true;
                continue;
            }
            $latest[$entityId] ??= $row;
        }
        $due = [];
        foreach ($latest as $entityId => $row) {
            $state = Review::reviewState((string) ($row['date_next_review'] ?? ''), $today);
            if (
                (int) $row['users_id'] === $usersId
                && !isset($pendingEntities[$entityId])
                && in_array($state, [Review::REVIEW_OVERDUE, Review::REVIEW_SOON], true)
            ) {
                $due[] = [
                    'id'               => (int) $row['id'],
                    'version'          => (int) $row['version'],
                    'entities_id'      => $entityId,
                    'date_next_review' => (string) $row['date_next_review'],
                ];
            }
        }

        return $due;
    }

    /**
     * La version est-elle lisible : lecteur du contenu dans l'entité de la version, ou
     * approbateur désigné de cette version encore en attente.
     *
     * @param array<string, mixed> $row
     */
    public static function canReadVersion(array $row, int $usersId): bool
    {
        if (self::canView() && Session::haveAccessToEntity((int) $row['entities_id'])) {
            return true;
        }

        return in_array(
            (int) $row['id'],
            array_map(static fn (array $r): int => (int) $r['id'], self::pendingForUser($usersId)),
            true
        );
    }

    /**
     * Demande d'approbation envoyée par le formulaire de la page (droit vérifié par la page).
     *
     * @param array<string, mixed> $post
     */
    public static function requestFromPost(array $post): void
    {
        $id = self::requestApproval(
            array_values(array_map('intval', (array) ($post['approvers'] ?? []))),
            (string) ($post['reason'] ?? ''),
            (string) ($post['comment'] ?? ''),
            $post['date_next_review'] ?? null
        );
        if ($id > 0) {
            Session::addMessageAfterRedirect(__('Version frozen and sent to the approvers.', 'grcmanager'));
        }
    }

    /**
     * Réponse d'un approbateur envoyée par le formulaire de la page : motif exigé pour un refus.
     *
     * @param array<string, mixed> $post
     */
    public static function answerFromPost(array $post, int $usersId): void
    {
        $approve = ($post['decision'] ?? '') === 'approve';
        $comment = trim((string) ($post['comment'] ?? ''));
        if (!$approve && $comment === '') {
            Session::addMessageAfterRedirect(
                __('Please give the reason for the rejection.', 'grcmanager'),
                false,
                ERROR
            );
        } elseif (self::answer((int) ($post['versions_id'] ?? 0), $usersId, $approve, $comment)) {
            MySpace::forgetCount();
            Session::addMessageAfterRedirect($approve
                ? __('Approval recorded.', 'grcmanager')
                : __('Rejection recorded.', 'grcmanager'));
        } else {
            Session::addMessageAfterRedirect(
                __('This version is not awaiting your answer.', 'grcmanager'),
                false,
                ERROR
            );
        }
    }

    /**
     * État du contenu actuel : version approuvée, changements depuis, version en attente et
     * échéance de revue.
     *
     * @param array<string, mixed> $snapshot
     * @return array<string, mixed>
     */
    private static function versionStatus(array $snapshot, string $today): array
    {
        $rules = self::versionRules();
        $approved = self::latest(Approval::VERSION_APPROVED);
        $pending = self::latest(Approval::VERSION_PENDING);
        $changes = $rules::changes($approved !== null ? self::decode($approved, 'snapshot') : null, $snapshot);
        $nextReview = $approved !== null ? ($approved['date_next_review'] ?? null) : null;

        return [
            'state'        => Approval::currentState(
                $approved !== null ? (string) $approved['fingerprint'] : null,
                $rules::fingerprint($snapshot)
            ),
            'approved'     => $approved === null ? null : [
                'id'        => (int) $approved['id'],
                'version'   => (int) $approved['version'],
                'date'      => (string) Html::convDateTime($approved['date_answered'] ?? null),
                'approvers' => array_column(array_filter(
                    self::getApprovers((int) $approved['id']),
                    static fn (array $a): bool => $a['status'] === Approval::ANSWER_APPROVED
                ), 'name'),
                'pdf_url'   => self::getPageURL() . '?pdf=' . (int) $approved['id'],
            ],
            'pending'      => $pending === null ? null : ['version' => (int) $pending['version']],
            'changes'      => $changes,
            'change_count' => $rules::changeCount($changes),
            'changes_rows' => $approved !== null ? self::changeRows($changes) : [],
            'next_review'  => $nextReview !== null ? (string) Html::convDate((string) $nextReview) : '',
            'review_state' => Review::reviewState($nextReview !== null ? (string) $nextReview : null, $today),
            'url'          => self::getPageURL(),
        ];
    }

    /**
     * Version figée telle que le PDF la présente.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function pdfVersion(array $row): array
    {
        return [
            'number'      => (int) $row['version'],
            'status'      => SoaVersion::getStatuses()[$row['status']] ?? (string) $row['status'],
            'author'      => (string) getUserName((int) $row['users_id']),
            'reason'      => (string) ($row['reason'] ?? ''),
            'next_review' => (string) Html::convDate($row['date_next_review']),
            'fingerprint' => (string) $row['fingerprint'],
            'approvers'   => self::getApprovers((int) $row['id']),
            'changes'     => self::changeRows(self::decode($row, 'changes')),
        ];
    }
}
