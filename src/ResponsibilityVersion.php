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
use GlpiPlugin\Grcmanager\Install\ResponsibilityVersionTables as Tables;
use GlpiPlugin\Grcmanager\Services\Control\SoaApprovalLogic as Approval;
use GlpiPlugin\Grcmanager\Services\Responsibility\MatrixVersionRules as Rules;
use Html;
use Session;

/**
 * Issue #1415 : versions de la matrice des responsabilités approuvées par la direction (clauses 5.3,
 * 7.5 et 9.3), sur le modèle des versions de la SoA (#112).
 *
 * - Une révision fige la matrice de l'entité active (activités et affectations, avec les noms) dans
 *   une ligne : auteur, date, motif, changements depuis la dernière version approuvée et date de la
 *   prochaine revue (un an par défaut). Elle est soumise aux approbateurs choisis ; l'auteur ne peut
 *   pas s'approuver lui-même. Un refus suffit à refuser la version, l'accord de tous l'approuve. Une
 *   nouvelle révision rend obsolète celle qui attendait encore.
 * - Les approbateurs (souvent sans droit sur le plugin) répondent depuis la page d'approbation,
 *   annoncée dans « Mon espace GRC ».
 * - La matrice montre son état : version approuvée, modifiée depuis, revue dépassée ou proche, et
 *   propose une revue quand des alertes d'organisation apparaissent. Rien n'est modifié
 *   automatiquement.
 */
class ResponsibilityVersion extends CommonDBTM
{
    /** Clé de la page dans la rubrique « Organisation du SMSI » (page sans classe de menu propre). */
    public const MENU_KEY = 'responsibilityapproval';

    public static function getTable($classname = null)
    {
        return Tables::VERSIONS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n(
            'Approved version of the responsibility matrix',
            'Approved versions of the responsibility matrix',
            $nb,
            'grcmanager'
        );
    }

    public static function getIcon()
    {
        return 'ti ti-signature';
    }

    public static function canView(): bool
    {
        return (bool) ResponsibilityActivity::canView();
    }

    // Versions créées seulement par requestApproval() et jamais supprimées : c'est l'historique des
    // révisions que l'auditeur consulte.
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

    /** Lire les versions : droit de lire la matrice. Demander une approbation : droit de la modifier. */
    public static function canRequest(): bool
    {
        return (bool) Session::haveRight(ResponsibilityActivity::$rightname, UPDATE);
    }

    /**
     * Onglet replié de la rubrique « Organisation du SMSI » qui regroupe la matrice et son
     * approbation (barre de 7 onglets au plus).
     */
    public static function tabGroup(): string
    {
        return __('Responsibilities', 'grcmanager');
    }

    public static function getPageURL(bool $full = true): string
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/responsibilityapproval.php';
    }

    /** @return array<string, string> */
    public static function getStatuses(): array
    {
        return SoaVersion::getStatuses();
    }

    // ---------------------------------------------------------------------------------------------
    // Matrice actuelle et versions
    // ---------------------------------------------------------------------------------------------

    /**
     * Copie de la matrice des entités de la session : activités (ordre d'affichage) et affectations,
     * avec les noms des personnes et des groupes.
     *
     * @return array{activities: list<array<string, mixed>>}
     */
    public static function currentSnapshot(): array
    {
        $activities = ResponsibilityActivity::visibleActivities();
        $assignments = ResponsibilityActivity::assignmentsFor(
            array_map(static fn (array $a): int => (int) $a['id'], $activities)
        );
        $labels = ResponsibilityActivity::principalLabels(array_merge([], ...array_values($assignments)));
        $rows = [];
        foreach ($activities as $activity) {
            $id = (int) $activity['id'];
            $rows[] = [
                'id'          => $id,
                'label'       => ResponsibilityActivity::label($activity),
                'sensitive'   => !empty($activity['is_sensitive']),
                'assignments' => array_map(static fn (array $row): array => [
                    'itemtype' => $row['itemtype'],
                    'items_id' => $row['items_id'],
                    'name'     => $labels[$row['itemtype'] . ':' . $row['items_id']] ?? '',
                    'role'     => $row['role'],
                ], $assignments[$id] ?? []),
            ];
        }

        return ['activities' => $rows];
    }

    /**
     * Dernière version au statut donné, pour l'entité donnée (par défaut l'entité active).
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
     * @return list<array{users_id: int, name: string, status: string, date_answered: mixed, comment: string}>
     */
    public static function getApprovers(int $versionId): array
    {
        global $DB;

        $approvers = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::APPROVERS,
                'WHERE' => ['plugin_grcmanager_responsibilityversions_id' => $versionId],
                'ORDER' => 'id ASC',
            ]) as $row
        ) {
            $approvers[] = [
                'users_id'      => (int) $row['users_id'],
                'name'          => (string) getUserName((int) $row['users_id']),
                'status'        => (string) $row['status'],
                'date_answered' => $row['date_answered'],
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
                        'FKEY' => ['approvers' => 'plugin_grcmanager_responsibilityversions_id', 'versions' => 'id'],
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
     * Fige la matrice actuelle de l'entité active et la soumet aux approbateurs.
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
                __('Give the reason for this revision of the matrix.', 'grcmanager'),
                false,
                ERROR
            );

            return 0;
        }
        $snapshot = self::currentSnapshot();
        $fingerprint = Rules::fingerprint($snapshot);
        if ($fingerprint === '') {
            Session::addMessageAfterRedirect(
                __('The matrix has no activity yet: there is nothing to approve.', 'grcmanager'),
                false,
                ERROR
            );

            return 0;
        }

        $entityId = (int) Session::getActiveEntity();
        $approved = self::latest(Approval::VERSION_APPROVED, $entityId);
        // Première version : rien à comparer, la copie figée suffit.
        $changes = $approved !== null
            ? Rules::changes(self::decode($approved, 'snapshot'), $snapshot) + ['since' => (int) $approved['version']]
            : ['since' => 0];
        $now = date('Y-m-d H:i:s');
        $last = (int) ($DB->request([
            'SELECT' => ['MAX' => 'version AS v'],
            'FROM'   => self::getTable(),
            'WHERE'  => ['entities_id' => $entityId],
        ])->current()['v'] ?? 0);

        // Une version encore en attente devient obsolète : elle ne décrit plus la matrice à approuver.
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
            'fingerprint'      => $fingerprint,
            'snapshot'         => (string) json_encode($snapshot, JSON_UNESCAPED_UNICODE),
            'changes'          => (string) json_encode($changes, JSON_UNESCAPED_UNICODE),
            'reason'           => $reason,
            'comment'          => trim($comment),
            'users_id'         => $requesterId,
            'date_next_review' => Rules::chosenReviewDate($nextReview, date('Y-m-d')),
            'date_creation'    => $now,
            'date_mod'         => $now,
        ]);
        $id = (int) $DB->insertId();
        if ($id <= 0) {
            return 0;
        }
        foreach ($approverIds as $approverId) {
            $DB->insert(Tables::APPROVERS, [
                'plugin_grcmanager_responsibilityversions_id' => $id,
                'users_id'                                    => $approverId,
                'status'                                      => Approval::ANSWER_PENDING,
                'date_creation'                               => $now,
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
            'plugin_grcmanager_responsibilityversions_id' => $versionId,
            'users_id'                                    => $usersId,
            'status'                                      => Approval::ANSWER_PENDING,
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

    // ---------------------------------------------------------------------------------------------
    // État de la matrice (page de la matrice, page d'approbation, revue de direction)
    // ---------------------------------------------------------------------------------------------

    /**
     * État de la matrice de l'entité active : dernière version approuvée, changements depuis,
     * version en attente, échéance de revue, alertes d'organisation et revue proposée.
     *
     * @param array<string, mixed>|null $matrix ResponsibilityActivity::matrix() déjà calculée
     * @return array<string, mixed>
     */
    public static function status(?string $today = null, ?array $matrix = null): array
    {
        $today ??= date('Y-m-d');
        $approved = self::latest(Approval::VERSION_APPROVED);
        $pending = self::latest(Approval::VERSION_PENDING);
        $snapshot = self::currentSnapshot();
        $state = Approval::currentState(
            $approved !== null ? (string) $approved['fingerprint'] : null,
            Rules::fingerprint($snapshot)
        );
        $changes = Rules::changes($approved !== null ? self::decode($approved, 'snapshot') : null, $snapshot);
        $nextReview = $approved !== null ? ($approved['date_next_review'] ?? null) : null;
        $reviewState = Rules::reviewState($nextReview !== null ? (string) $nextReview : null, $today);
        $matrix ??= ResponsibilityActivity::matrix();
        $organisation = Rules::organisationAlertCount($matrix['alerts']);

        return [
            'state'               => $state,
            'approved'            => $approved === null ? null : [
                'version'   => (int) $approved['version'],
                'date'      => (string) Html::convDateTime($approved['date_answered'] ?? null),
                'approvers' => array_column(array_filter(
                    self::getApprovers((int) $approved['id']),
                    static fn (array $a): bool => $a['status'] === Approval::ANSWER_APPROVED
                ), 'name'),
            ],
            'pending'             => $pending === null ? null : ['version' => (int) $pending['version']],
            'changes'             => $changes,
            'change_count'        => Rules::changeCount($changes),
            'changes_rows'        => $approved !== null ? self::changeRows($changes) : [],
            'next_review'         => $nextReview !== null ? (string) Html::convDate((string) $nextReview) : '',
            'review_state'        => $reviewState,
            'organisation_alerts' => $organisation,
            'counts'              => $matrix['counts'],
            'has_activities'      => $matrix['counts']['activities'] > 0,
            'proposed'            => $matrix['counts']['activities'] > 0
                && Rules::reviewProposed($state, $reviewState, $organisation),
            'url'                 => self::getPageURL(),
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

        $statuses = self::getStatuses();
        $answers = SoaVersion::getAnswerLabels();
        $history = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => ['entities_id' => (int) Session::getActiveEntity()],
                'ORDER' => 'version DESC',
            ]) as $row
        ) {
            $approvers = self::getApprovers((int) $row['id']);
            foreach ($approvers as &$approver) {
                $approver['status_label'] = $answers[$approver['status']] ?? $approver['status'];
                $approver['date_answered'] = (string) Html::convDateTime($approver['date_answered']);
            }
            unset($approver);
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
                // Version de référence des changements (0 : première version, rien à comparer).
                'since'        => (int) ($changes['since'] ?? 0),
                'approvers'    => $approvers,
                'pdf_url'      => self::getPageURL() . '?pdf=' . (int) $row['id'],
            ];
        }

        return $history;
    }

    /**
     * Changements à afficher, une ligne par activité ou affectation ajoutée ou retirée.
     *
     * @param array<string, mixed> $changes
     * @return list<array{added: bool, activity: string, name: string, itemtype: string, role: string}>
     */
    public static function changeRows(array $changes): array
    {
        $roles = ResponsibilityActivity::getRoles();
        $rows = [];
        foreach (['activities_added' => true, 'activities_removed' => false] as $key => $added) {
            foreach ((array) ($changes[$key] ?? []) as $label) {
                $rows[] = [
                    'added' => $added, 'activity' => (string) $label, 'name' => '', 'itemtype' => '', 'role' => '',
                ];
            }
        }
        foreach (['added' => true, 'removed' => false] as $key => $added) {
            foreach ((array) ($changes[$key] ?? []) as $row) {
                $row = (array) $row;
                $rows[] = [
                    'added'    => $added,
                    'activity' => (string) ($row['activity'] ?? ''),
                    'name'     => (string) ($row['name'] ?? ''),
                    'itemtype' => (string) ($row['itemtype'] ?? ''),
                    'role'     => $roles[(string) ($row['role'] ?? '')] ?? (string) ($row['role'] ?? ''),
                ];
            }
        }

        return $rows;
    }

    /**
     * Revues de la matrice à mener par $usersId : il est l'auteur de la dernière version approuvée
     * d'une entité, aucune révision n'attend, et l'échéance est proche ou dépassée.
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
            $state = Rules::reviewState((string) ($row['date_next_review'] ?? ''), $today);
            if (
                (int) $row['users_id'] === $usersId
                && !isset($pendingEntities[$entityId])
                && in_array($state, [Rules::REVIEW_OVERDUE, Rules::REVIEW_SOON], true)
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
     * Synthèse pour le dossier de la revue de direction (9.3) : null sans droit sur la matrice.
     *
     * @return array<string, mixed>|null
     */
    public static function managementReviewSummary(): ?array
    {
        if (!ResponsibilityActivity::canView()) {
            return null;
        }
        $status = self::status();
        $ack = ResponsibilityAcknowledgement::tracking();

        return [
            'state'               => $status['state'],
            'approved'            => $status['approved'],
            'change_count'        => $status['change_count'],
            'next_review'         => $status['next_review'],
            'review_state'        => $status['review_state'],
            'activities'          => $status['counts']['activities'],
            'high'                => $status['counts']['high'],
            'medium'              => $status['counts']['medium'],
            'organisation_alerts' => $status['organisation_alerts'],
            'ack_rate'            => $ack['rate'],
            'ack_level'           => $ack['level'],
            'ack_pending'         => $ack['pending'],
        ];
    }

    /**
     * PDF d'une version figée (activités, affectations, approbateurs, empreinte), rendu à partir de
     * sa copie : il ne change pas quand la matrice évolue.
     *
     * @param array<string, mixed> $row
     */
    public static function renderPdf(array $row): string
    {
        $statuses = self::getStatuses();
        $answers = SoaVersion::getAnswerLabels();
        $roles = ResponsibilityActivity::getRoles();
        $activities = [];
        foreach ((array) (self::decode($row, 'snapshot')['activities'] ?? []) as $activity) {
            $byRole = [];
            foreach ((array) ($activity['assignments'] ?? []) as $assignment) {
                $byRole[(string) ($assignment['role'] ?? '')][] = (string) ($assignment['name'] ?? '');
            }
            $activities[] = [
                'label'     => (string) ($activity['label'] ?? ''),
                'sensitive' => !empty($activity['sensitive']),
                'by_role'   => $byRole,
            ];
        }
        $approvers = self::getApprovers((int) $row['id']);
        foreach ($approvers as &$approver) {
            $approver['status_label'] = $answers[$approver['status']] ?? $approver['status'];
            $approver['date_answered'] = (string) Html::convDateTime($approver['date_answered']);
        }
        unset($approver);

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/responsibility_version.html.twig', [
            'report_title'       => sprintf(
                SystemWording::pick(
                    __('ISMS responsibility matrix - version %d', 'grcmanager'),
                    __('Responsibility matrix of the management system - version %d', 'grcmanager')
                ),
                (int) $row['version']
            ),
            'generated_at_label' => sprintf(
                __('Frozen on %s', 'grcmanager'),
                Html::convDateTime((string) $row['date_creation'])
            ),
            'perimeter'          => Dropdown::getDropdownName(Entity::getTable(), (int) $row['entities_id']),
            'version'            => [
                'number'      => (int) $row['version'],
                'status'      => $statuses[$row['status']] ?? (string) $row['status'],
                'author'      => (string) getUserName((int) $row['users_id']),
                'reason'      => (string) ($row['reason'] ?? ''),
                'next_review' => (string) Html::convDate($row['date_next_review']),
                'fingerprint' => (string) $row['fingerprint'],
            ],
            'roles'              => $roles,
            'activities'         => $activities,
            'approvers'          => $approvers,
            'changes'            => self::changeRows(self::decode($row, 'changes')),
        ]);
    }

    /**
     * La version est-elle lisible par l'utilisateur : lecteur de la matrice dans l'entité de la
     * version, ou approbateur désigné de cette version encore en attente.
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
}
