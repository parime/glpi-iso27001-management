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

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\Services\Hse\QrqcRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Html;
use Session;

/**
 * Issue #1832 (lot 1) : zone Actions du tableau QRQC.
 *
 * Les actions de l'équipe sont des non-conformités (Nonconformity) liées au tableau : problème
 * (titre), action (action corrective), responsable, échéance, et leurs quatre statuts, qui sont ceux
 * du tableau (à lancer, en cours, fait, efficacité vérifiée). Aucune table d'actions propre : la
 * non-conformité garde son historique, ses preuves, sa relance d'échéance dépassée et son rattachement
 * à ISO 45001 (exigence 10.2), et apparaît dans le stock d'écarts.
 *
 * Droits : ceux des non-conformités (rubrique « Audits et amélioration ») et leur entité, en plus du
 * tableau. Une action n'est modifiable depuis un tableau que si elle lui est liée.
 */
final class QrqcActions
{
    /** Exigence reprise dans la non-conformité créée (ISO 45001, 10.2). */
    public const CLAUSE = '10.2';

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            QrqcRules::ACTION_TODO     => __('To start', 'grcmanager'),
            QrqcRules::ACTION_DOING    => __('In progress', 'grcmanager'),
            QrqcRules::ACTION_DONE     => __('Done', 'grcmanager'),
            QrqcRules::ACTION_VERIFIED => __('Effectiveness verified', 'grcmanager'),
        ];
    }

    /**
     * Actions montrées la semaine du lundi $monday : liées au tableau, lisibles, encore ouvertes ou
     * terminées depuis ce lundi.
     *
     * @return array<string, mixed>
     */
    public static function data(QrqcBoard $board, string $monday, string $today): array
    {
        global $DB;

        $boardId = (int) $board->getID();
        $canEditBoard = (bool) $board->can($boardId, UPDATE);
        $result = [
            'allowed'    => (bool) Nonconformity::canView(),
            'can_create' => $canEditBoard && Nonconformity::canCreate(),
            'can_link'   => $canEditBoard,
            'items'      => [],
            'counts'     => array_fill_keys(QrqcRules::ACTION_STATUSES, 0),
            'overdue'    => 0,
            'labels'     => self::statusLabels(),
            'choices'    => $canEditBoard ? self::linkChoices($board) : [],
        ];
        $ids = QrqcBoard::linkedIds($boardId, Nonconformity::class);
        if (!$result['allowed'] || $ids === []) {
            return $result;
        }
        $table = Nonconformity::getTable();
        $nc = new Nonconformity();
        foreach (
            $DB->request([
                'FROM'  => $table,
                'WHERE' => array_merge(['id' => $ids], EntityPerimeter::criteria($table)),
                'ORDER' => ['due_date ASC', 'id ASC'],
            ]) as $row
        ) {
            $status = (string) $row['status'];
            if (!QrqcRules::showInWeek($status, $row['date_creation'], $row['date_closed'] ?? null, $monday)) {
                continue;
            }
            $item = self::item($row, $today, EntityPerimeter::canRow($nc, $row, UPDATE));
            $result['counts'][$item['status']]++;
            $result['overdue'] += $item['overdue'] ? 1 : 0;
            $result['items'][] = $item;
        }

        return $result;
    }

    /**
     * Ligne d'une action : problème, action, responsable, échéance, état et état suivant, retard.
     *
     * @param array<string, mixed> $row ligne de la table des non-conformités
     * @return array<string, mixed>
     */
    private static function item(array $row, string $today, bool $canUpdate): array
    {
        $labels = self::statusLabels();
        $status = QrqcRules::actionStatus($row['status'] ?? '') ?: QrqcRules::ACTION_TODO;
        $next = QrqcRules::nextActionStatus($status);
        $owner = (int) ($row['users_id'] ?? 0);
        $due = QrqcRules::date($row['due_date'] ?? null);

        return [
            'id'         => (int) $row['id'],
            'problem'    => (string) $row['title'],
            'action'     => (string) $row['corrective_action'],
            'owner'      => $owner > 0 ? (string) getUserName($owner) : '',
            'due'        => $due !== null ? Html::convDate($due) : '',
            'status'     => $status,
            'label'      => $labels[$status],
            'quarters'   => QrqcRules::actionQuarters($status),
            'overdue'    => QrqcRules::isOverdue($status, $due, $today),
            'next'       => $next,
            'next_label' => $labels[$next] ?? '',
            'can_update' => $canUpdate,
            'url'        => Nonconformity::getFormURLWithID((int) $row['id']),
        ];
    }

    /**
     * Nouvelle action : non-conformité créée dans l'entité et au lieu du tableau, rattachée à
     * ISO 45001 (10.2), puis liée au tableau. Droit de modification du tableau et de création des
     * non-conformités exigés.
     *
     * @param array<string, mixed> $post
     */
    public static function create(QrqcBoard $board, array $post): void
    {
        $board->check((int) $board->getID(), UPDATE);
        $problem = QrqcRules::text($post['problem'] ?? '');
        $action = QrqcRules::text($post['corrective_action'] ?? '', 2000);
        if ($problem === '' || $action === '') {
            Session::addMessageAfterRedirect(
                htmlescape(__('Give the problem and the action.', 'grcmanager')),
                false,
                ERROR
            );

            return;
        }
        $input = [
            'title'                 => $problem,
            'corrective_action'     => $action,
            'description'           => sprintf(
                __('Action decided at the QRQC board: %s', 'grcmanager'),
                (string) $board->fields['name']
            ),
            'users_id'              => max(0, (int) ($post['users_id'] ?? 0)),
            'due_date'              => QrqcRules::date($post['due_date'] ?? null),
            'status'                => QrqcRules::ACTION_TODO,
            'severity'              => 'minor',
            'finding_type'          => 'nonconformity',
            'requirement_reference' => self::CLAUSE,
            'entities_id'           => (int) $board->fields['entities_id'],
            'locations_id'          => (int) $board->fields['locations_id'],
        ];
        $nc = new Nonconformity();
        $nc->check(-1, CREATE, $input);
        $id = (int) $nc->add($input);
        if ($id <= 0) {
            return;
        }
        ItemStandard::set(Nonconformity::class, $id, [StandardRules::ISO45001]);
        QrqcBoard::link((int) $board->getID(), Nonconformity::class, $id);
    }

    /**
     * Action liée au tableau, et modifiable (droit et entité de la non-conformité) ; refus sinon.
     *
     * @param array<string, mixed> $post
     */
    private static function linkedAction(QrqcBoard $board, array $post, int $right): Nonconformity
    {
        $id = (int) ($post['nonconformities_id'] ?? 0);
        if (!QrqcBoard::isLinked((int) $board->getID(), Nonconformity::class, $id)) {
            throw new AccessDeniedHttpException();
        }
        $nc = new Nonconformity();
        $nc->check($id, $right);

        return $nc;
    }

    /**
     * Fait avancer une action liée au tableau vers l'état demandé (un des quatre). Les règles des
     * non-conformités s'appliquent (action corrective exigée pour « fait », date de vérification).
     *
     * @param array<string, mixed> $post
     */
    public static function changeStatus(QrqcBoard $board, array $post): void
    {
        $board->check((int) $board->getID(), READ);
        $status = QrqcRules::actionStatus($post['action_status'] ?? '');
        if ($status === '') {
            throw new AccessDeniedHttpException();
        }
        $nc = self::linkedAction($board, $post, UPDATE);
        $nc->update(['id' => (int) $nc->getID(), 'status' => $status]);
    }

    /**
     * Suit au tableau une non-conformité existante, lisible par la session. Droit de modification du
     * tableau exigé.
     *
     * @param array<string, mixed> $post
     */
    public static function linkExisting(QrqcBoard $board, array $post): void
    {
        $board->check((int) $board->getID(), UPDATE);
        $id = FormPreset::readableId(Nonconformity::class, (int) ($post['nonconformities_id'] ?? 0));
        if ($id === 0) {
            Session::addMessageAfterRedirect(
                htmlescape(__('Choose a nonconformity you can view.', 'grcmanager')),
                false,
                ERROR
            );

            return;
        }
        QrqcBoard::link((int) $board->getID(), Nonconformity::class, $id);
    }

    /**
     * Retire une action du tableau ; la non-conformité reste au registre. Droit de modification du
     * tableau exigé, et l'action doit lui être liée.
     *
     * @param array<string, mixed> $post
     */
    public static function unlinkAction(QrqcBoard $board, array $post): void
    {
        $board->check((int) $board->getID(), UPDATE);
        $id = (int) ($post['nonconformities_id'] ?? 0);
        if (!QrqcBoard::isLinked((int) $board->getID(), Nonconformity::class, $id)) {
            throw new AccessDeniedHttpException();
        }
        QrqcBoard::unlink((int) $board->getID(), Nonconformity::class, $id);
    }

    /**
     * Non-conformités lisibles, ouvertes, que l'on peut suivre au tableau (200 au plus, sans celles
     * déjà liées), pour la liste « Suivre une action existante ».
     *
     * @return array<int, string>
     */
    public static function linkChoices(QrqcBoard $board): array
    {
        global $DB;

        $choices = [];
        if (!Nonconformity::canView()) {
            return $choices;
        }
        $table = Nonconformity::getTable();
        $linked = QrqcBoard::linkedIds((int) $board->getID(), Nonconformity::class);
        $where = array_merge(
            ['status' => [QrqcRules::ACTION_TODO, QrqcRules::ACTION_DOING]],
            EntityPerimeter::criteria($table)
        );
        if ($linked !== []) {
            $where[] = ['NOT' => ['id' => $linked]];
        }
        $query = [
            'SELECT' => ['id', 'title'], 'FROM' => $table, 'WHERE' => $where, 'ORDER' => ['id DESC'], 'LIMIT' => 200,
        ];
        foreach ($DB->request($query) as $row) {
            $choices[(int) $row['id']] = sprintf('%s (%d)', (string) $row['title'], (int) $row['id']);
        }

        return $choices;
    }
}
