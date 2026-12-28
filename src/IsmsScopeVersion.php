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

namespace GlpiPlugin\Grcmanager;

use CommonDBTM;
use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\IsmsScopeTables as Tables;
use GlpiPlugin\Grcmanager\Services\Control\SoaApprovalLogic as Approval;
use GlpiPlugin\Grcmanager\Services\Responsibility\MatrixVersionRules as Review;
use GlpiPlugin\Grcmanager\Services\Scope\IsmsScopeRules as Rules;
use Html;
use Session;

/**
 * Issue #1863 : versions du périmètre du SMSI approuvées par la direction (exigences 4.3 et 7.5),
 * sur le modèle des versions de la matrice des responsabilités (#1415) et de la SoA (#112).
 *
 * Une révision fige le périmètre de l'entité active (déclaration et éléments, avec les noms) :
 * auteur, motif, changements depuis la dernière version approuvée, empreinte SHA-256 et prochaine
 * revue. Elle est soumise aux approbateurs choisis ; l'auteur ne peut pas s'approuver lui-même. Un
 * refus suffit à refuser la version, l'accord de tous l'approuve. Une nouvelle révision rend
 * obsolète celle qui attendait encore. Les approbateurs (souvent sans droit sur le plugin)
 * répondent depuis la page du périmètre, annoncée dans « Mon espace GRC ».
 */
class IsmsScopeVersion extends CommonDBTM
{
    public static function getTable($classname = null)
    {
        return Tables::VERSIONS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Approved version of the ISMS scope', 'Approved versions of the ISMS scope', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-signature';
    }

    public static function canView(): bool
    {
        return IsmsScope::canView();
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
                'WHERE' => ['status' => $status, 'entities_id' => $entityId ?? IsmsScope::activeEntity()],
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
                'FROM'  => Tables::APPROVERS,
                'WHERE' => ['plugin_grcmanager_ismsscopeversions_id' => $versionId],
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
                    Tables::APPROVERS . ' AS approvers' => [
                        'FKEY' => ['approvers' => 'plugin_grcmanager_ismsscopeversions_id', 'versions' => 'id'],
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
     * Fige le périmètre de l'entité active et le soumet aux approbateurs.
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
            Session::addMessageAfterRedirect(
                __('Give the reason for this revision of the scope.', 'grcmanager'),
                false,
                ERROR
            );

            return 0;
        }
        $snapshot = IsmsScope::currentSnapshot();
        if (Rules::missing($snapshot) !== []) {
            Session::addMessageAfterRedirect(
                __(
                    'Write the scope statement and add at least one included element before asking for approval.',
                    'grcmanager'
                ),
                false,
                ERROR
            );

            return 0;
        }

        $entityId = IsmsScope::activeEntity();
        $approved = self::latest(Approval::VERSION_APPROVED, $entityId);
        $changes = $approved !== null
            ? Rules::changes(self::decode($approved, 'snapshot'), $snapshot) + ['since' => (int) $approved['version']]
            : ['since' => 0];
        $now = date('Y-m-d H:i:s');
        $last = (int) ($DB->request([
            'SELECT' => ['MAX' => 'version AS v'],
            'FROM'   => self::getTable(),
            'WHERE'  => ['entities_id' => $entityId],
        ])->current()['v'] ?? 0);

        // Une version encore en attente devient obsolète : elle ne décrit plus le périmètre à approuver.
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
            'fingerprint'      => Rules::fingerprint($snapshot),
            'snapshot'         => (string) json_encode($snapshot, JSON_UNESCAPED_UNICODE),
            'changes'          => (string) json_encode($changes, JSON_UNESCAPED_UNICODE),
            'reason'           => $reason,
            'comment'          => trim($comment),
            'users_id'         => $requesterId,
            'date_next_review' => Rules::chosenReviewDate($nextReview, date('Y-m-d'), IsmsScope::reviewMonths()),
            'date_creation'    => $now,
            'date_mod'         => $now,
        ]);
        $id = (int) $DB->insertId();
        if ($id <= 0) {
            return 0;
        }
        foreach ($approverIds as $approverId) {
            $DB->insert(Tables::APPROVERS, [
                'plugin_grcmanager_ismsscopeversions_id' => $id,
                'users_id'                               => $approverId,
                'status'                                 => Approval::ANSWER_PENDING,
                'date_creation'                          => $now,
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
        $DB->update(Tables::APPROVERS, [
            'status'        => $approve ? Approval::ANSWER_APPROVED : Approval::ANSWER_REJECTED,
            'comment'       => trim($comment),
            'date_answered' => $now,
        ], [
            'plugin_grcmanager_ismsscopeversions_id' => $versionId,
            'users_id'                               => $usersId,
            'status'                                 => Approval::ANSWER_PENDING,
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
     * État du périmètre de l'entité active : version approuvée, changements depuis, version en
     * attente, échéance de revue, ce qui manque et revue proposée.
     *
     * @return array<string, mixed>
     */
    public static function status(?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $approved = self::latest(Approval::VERSION_APPROVED);
        $pending = self::latest(Approval::VERSION_PENDING);
        $snapshot = IsmsScope::currentSnapshot();
        $state = Approval::currentState(
            $approved !== null ? (string) $approved['fingerprint'] : null,
            Rules::fingerprint($snapshot)
        );
        $changes = Rules::changes($approved !== null ? self::decode($approved, 'snapshot') : null, $snapshot);
        $nextReview = $approved !== null ? ($approved['date_next_review'] ?? null) : null;
        $reviewState = Review::reviewState($nextReview !== null ? (string) $nextReview : null, $today);

        return [
            'state'        => $state,
            'approved'     => $approved === null ? null : [
                'id'        => (int) $approved['id'],
                'version'   => (int) $approved['version'],
                'date'      => (string) Html::convDateTime($approved['date_answered'] ?? null),
                'approvers' => array_column(array_filter(
                    self::getApprovers((int) $approved['id']),
                    static fn (array $a): bool => $a['status'] === Approval::ANSWER_APPROVED
                ), 'name'),
                'pdf_url'   => IsmsScope::getPageURL() . '?pdf=' . (int) $approved['id'],
            ],
            'pending'      => $pending === null ? null : ['version' => (int) $pending['version']],
            'change_count' => $approved !== null ? Rules::changeCount($changes) : 0,
            'changes_rows' => $approved !== null ? self::changeRows($changes) : [],
            'next_review'  => $nextReview !== null ? (string) Html::convDate((string) $nextReview) : '',
            'review_state' => $reviewState,
            'missing'      => Rules::missing($snapshot),
            'counts'       => [
                'included'  => Rules::count($snapshot, Rules::KIND_INCLUDED),
                'excluded'  => Rules::count($snapshot, Rules::KIND_EXCLUDED),
                'interface' => Rules::count($snapshot, Rules::KIND_INTERFACE),
            ],
            'url'          => IsmsScope::getPageURL(),
        ];
    }

    /**
     * Historique des révisions de l'entité active, la plus récente d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public static function history(): array
    {
        global $DB;

        $statuses = SoaVersion::getStatuses();
        $history = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => ['entities_id' => IsmsScope::activeEntity()],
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
                'change_count' => Rules::changeCount($changes),
                'since'        => (int) ($changes['since'] ?? 0),
                'approvers'    => self::getApprovers((int) $row['id']),
                'pdf_url'      => IsmsScope::getPageURL() . '?pdf=' . (int) $row['id'],
            ];
        }

        return $history;
    }

    /**
     * Changements à afficher : une ligne par texte modifié ou élément ajouté ou retiré.
     *
     * @param array<string, mixed> $changes
     * @return list<array{change: string, kind: string, label: string}>
     */
    public static function changeRows(array $changes): array
    {
        $texts = IsmsScope::getTextLabels();
        $kinds = IsmsScope::getKinds();
        $rows = [];
        foreach ((array) ($changes['texts'] ?? []) as $field) {
            $rows[] = ['change' => 'text', 'kind' => '', 'label' => $texts[(string) $field] ?? (string) $field];
        }
        foreach (['added' => 'added', 'removed' => 'removed'] as $key => $change) {
            foreach ((array) ($changes[$key] ?? []) as $item) {
                $item = (array) $item;
                $rows[] = [
                    'change' => $change,
                    'kind'   => $kinds[(string) ($item['kind'] ?? '')] ?? (string) ($item['kind'] ?? ''),
                    'label'  => self::itemLabel($item),
                ];
            }
        }

        return $rows;
    }

    /**
     * Nom lisible d'un élément figé : objet GLPI et précision, ou texte libre.
     *
     * @param array<string, mixed> $item
     */
    public static function itemLabel(array $item): string
    {
        $name = trim((string) ($item['name'] ?? ''));
        $label = trim((string) ($item['label'] ?? ''));
        if ($name !== '' && $label !== '') {
            return $name . ' (' . $label . ')';
        }

        return $name !== '' ? $name : $label;
    }

    /**
     * Revues du périmètre à mener par $usersId : auteur de la dernière version approuvée d'une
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
     * La version est-elle lisible : lecteur du périmètre dans l'entité de la version, ou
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
     * PDF d'une version figée, rendu à partir de sa copie : il ne change pas quand le périmètre
     * évolue.
     *
     * @param array<string, mixed> $row
     */
    public static function renderPdf(array $row): string
    {
        $statuses = SoaVersion::getStatuses();

        return self::renderDocument(
            self::decode($row, 'snapshot'),
            (int) $row['entities_id'],
            sprintf(__('ISMS scope, version %d', 'grcmanager'), (int) $row['version']),
            sprintf(__('Frozen on %s', 'grcmanager'), Html::convDateTime((string) $row['date_creation'])),
            [
                'number'      => (int) $row['version'],
                'status'      => $statuses[$row['status']] ?? (string) $row['status'],
                'author'      => (string) getUserName((int) $row['users_id']),
                'reason'      => (string) ($row['reason'] ?? ''),
                'next_review' => (string) Html::convDate($row['date_next_review']),
                'fingerprint' => (string) $row['fingerprint'],
                'approvers'   => self::getApprovers((int) $row['id']),
                'changes'     => self::changeRows(self::decode($row, 'changes')),
            ]
        );
    }

    /**
     * PDF du brouillon actuel (non approuvé), pour relecture avant la demande d'approbation.
     */
    public static function renderDraftPdf(): string
    {
        return self::renderDocument(
            IsmsScope::currentSnapshot(),
            IsmsScope::activeEntity(),
            __('ISMS scope (draft, not approved)', 'grcmanager'),
            sprintf(__('Generated on %s', 'grcmanager'), Html::convDateTime(date('Y-m-d H:i:s'))),
            null
        );
    }

    /**
     * @param array<string, mixed> $snapshot
     * @param array<string, mixed>|null $version
     */
    private static function renderDocument(
        array $snapshot,
        int $entityId,
        string $title,
        string $generated,
        ?array $version
    ): string {
        $texts = [];
        foreach (IsmsScope::getTextLabels() as $field => $label) {
            $texts[] = ['label' => $label, 'text' => (string) ($snapshot[$field] ?? '')];
        }

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/isms_scope.html.twig', [
            'report_title'       => $title,
            'generated_at_label' => $generated,
            'perimeter'          => Dropdown::getDropdownName(Entity::getTable(), $entityId),
            'texts'              => $texts,
            'groups'             => IsmsScope::groupedItems($snapshot),
            'kinds'              => IsmsScope::getKinds(),
            'version'            => $version,
        ]);
    }
}
