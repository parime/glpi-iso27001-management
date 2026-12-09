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
use Html;
use GlpiPlugin\Grcmanager\Install\ResponsibilityAcknowledgementTables as Tables;
use GlpiPlugin\Grcmanager\Services\Responsibility\AcknowledgementRules as Rules;
use GlpiPlugin\Grcmanager\Services\Responsibility\ResponsibilityRules;
use Notification;
use NotificationEvent;

/**
 * Issue #1414 : prise de connaissance, par chaque personne affectée, de ses responsabilités dans
 * la matrice (#612). La clause 5.3 demande des responsabilités attribuées et communiquées.
 *
 * - Chaque utilisateur affecté (directement ou comme membre d'un groupe) voit dans « Mon espace
 *   GRC » la liste de ses activités et de ses rôles, et confirme en avoir pris connaissance. Il ne
 *   voit et ne confirme que ses propres affectations, sans aucun droit sur le plugin, et ne modifie
 *   rien de la matrice.
 * - Une ligne par confirmation : qui, quand, empreinte et copie (JSON) des affectations confirmées.
 *   La copie est une « version » des affectations de la personne, réutilisable par l'historique des
 *   révisions (#1415). Une affectation ajoutée, retirée ou un rôle changé donne une autre empreinte,
 *   donc une nouvelle prise de connaissance.
 * - Matrice et PDF : taux de prise de connaissance et personnes en attente, sur les activités des
 *   entités de la session. Relance facultative par la notification « Responsabilités à confirmer »,
 *   créée désactivée.
 */
class ResponsibilityAcknowledgement extends CommonDBTM
{
    public const REMINDER_EVENT = 'responsibility_acknowledgement_reminder';

    /** Ancre du bloc « Mes responsabilités » dans « Mon espace GRC ». */
    public const ANCHOR = 'grc-my-responsibilities';

    public static function getTable($classname = null)
    {
        return Tables::ACKNOWLEDGEMENTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n(
            'Acknowledgement of responsibilities',
            'Acknowledgements of responsibilities',
            $nb,
            'grcmanager'
        );
    }

    public static function getIcon()
    {
        return 'ti ti-user-check';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '')
            . '/plugins/grcmanager/front/responsibilityacknowledgement.form.php';
    }

    /** Bloc « Mes responsabilités » de « Mon espace GRC ». */
    public static function getMineURL(): string
    {
        return MySpace::getSearchURL() . '#' . self::ANCHOR;
    }

    // ---------------------------------------------------------------------------------------------
    // Affectations d'une ou de plusieurs personnes
    // ---------------------------------------------------------------------------------------------

    /**
     * Affectations de chaque personne, directes et par ses groupes, toutes entités confondues :
     * ce sont les siennes.
     *
     * @param list<int> $userIds
     * @return array<int, list<array{activities_id: int, role: string, groups_id: int}>>
     */
    public static function assignmentsOfUsers(array $userIds): array
    {
        global $DB;

        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        $result = array_fill_keys($userIds, []);
        if ($userIds === [] || !$DB->tableExists(ResponsibilityActivity::ASSIGNMENTS_TABLE)) {
            return $result;
        }
        $groupsOf = $membersOf = [];
        foreach (
            $DB->request([
                'SELECT' => ['groups_id', 'users_id'],
                'FROM'   => 'glpi_groups_users',
                'WHERE'  => ['users_id' => $userIds],
            ]) as $row
        ) {
            $groupsOf[(int) $row['users_id']][] = (int) $row['groups_id'];
            $membersOf[(int) $row['groups_id']][] = (int) $row['users_id'];
        }
        $where = [['itemtype' => 'User', 'items_id' => $userIds]];
        if ($membersOf !== []) {
            $where[] = ['itemtype' => 'Group', 'items_id' => array_keys($membersOf)];
        }
        foreach (
            $DB->request([
                'FROM'  => ResponsibilityActivity::ASSIGNMENTS_TABLE,
                'WHERE' => ['OR' => $where],
                'ORDER' => 'id',
            ]) as $row
        ) {
            $entry = [
                'activities_id' => (int) $row[ResponsibilityActivity::FK],
                'role'          => (string) $row['role'],
                'groups_id'     => 0,
            ];
            if ($row['itemtype'] === 'User') {
                $result[(int) $row['items_id']][] = $entry;
                continue;
            }
            foreach ($membersOf[(int) $row['items_id']] ?? [] as $usersId) {
                $result[$usersId][] = ['groups_id' => (int) $row['items_id']] + $entry;
            }
        }

        return $result;
    }

    /**
     * Dernière confirmation de chaque personne.
     *
     * @param list<int> $userIds
     * @return array<int, array<string, mixed>>
     */
    public static function lastAcknowledgements(array $userIds): array
    {
        global $DB;

        $last = [];
        if ($userIds === [] || !$DB->tableExists(self::getTable())) {
            return $last;
        }
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => ['users_id' => array_values($userIds)],
                'ORDER' => 'id DESC',
            ]) as $row
        ) {
            $last[(int) $row['users_id']] ??= $row;
        }

        return $last;
    }

    /**
     * Activités citées, par id.
     *
     * @param list<int> $activityIds
     * @return array<int, array<string, mixed>>
     */
    private static function activities(array $activityIds): array
    {
        global $DB;

        $activities = [];
        if ($activityIds === []) {
            return $activities;
        }
        foreach (
            $DB->request([
                'FROM'  => ResponsibilityActivity::getTable(),
                'WHERE' => ['id' => array_values(array_unique($activityIds))],
                'ORDER' => ['ranking', 'id'],
            ]) as $row
        ) {
            $activities[(int) $row['id']] = $row;
        }

        return $activities;
    }

    /**
     * Version actuelle des affectations d'une personne : une ligne par activité avec ses rôles et
     * les groupes par lesquels elle les tient, empreinte et couples « activité:rôle ».
     *
     * @return array{fingerprint: string, pairs: list<string>, rows: list<array<string, mixed>>}
     */
    public static function currentVersion(int $usersId): array
    {
        $assignments = self::assignmentsOfUsers([$usersId])[$usersId] ?? [];
        $activities = self::activities(array_column($assignments, 'activities_id'));
        $assignments = array_values(array_filter(
            $assignments,
            static fn (array $a): bool => isset($activities[$a['activities_id']])
        ));
        $groupNames = ResponsibilityActivity::principalLabels(array_map(
            static fn (int $id): array => ['itemtype' => 'Group', 'items_id' => $id],
            array_values(array_unique(array_filter(array_column($assignments, 'groups_id'))))
        ));
        $roleOrder = array_flip(ResponsibilityRules::ROLES);
        $rows = [];
        foreach ($activities as $id => $activity) {
            $roles = $groups = [];
            $direct = false;
            foreach ($assignments as $a) {
                if ($a['activities_id'] !== $id) {
                    continue;
                }
                $roles[$a['role']] = $a['role'];
                if ($a['groups_id'] > 0) {
                    $groups[$a['groups_id']] = $groupNames['Group:' . $a['groups_id']] ?? '';
                } else {
                    $direct = true;
                }
            }
            usort($roles, static fn (string $x, string $y): int => ($roleOrder[$x] ?? 9) <=> ($roleOrder[$y] ?? 9));
            $rows[] = [
                'activities_id' => $id,
                'entities_id'   => (int) $activity['entities_id'],
                'label'         => ResponsibilityActivity::label($activity),
                'name'          => (string) $activity['name'],
                'default_key'   => (string) $activity['default_key'],
                'roles'         => array_values($roles),
                'groups'        => array_values(array_filter($groups)),
                'direct'        => $direct,
            ];
        }

        return [
            'fingerprint' => Rules::fingerprint($assignments),
            'pairs'       => Rules::pairs($assignments),
            'rows'        => $rows,
        ];
    }

    // ---------------------------------------------------------------------------------------------
    // Confirmation par la personne
    // ---------------------------------------------------------------------------------------------

    /**
     * Confirmation par la personne elle-même de la version qu'elle a eue sous les yeux. Si ses
     * affectations ont changé entre l'affichage et l'envoi, rien n'est enregistré.
     *
     * @return string message d'erreur, chaîne vide si la confirmation est enregistrée (ou l'était)
     */
    public static function acknowledge(int $usersId, string $fingerprint): string
    {
        global $DB;

        if ($usersId <= 0) {
            return __('You have no responsibility to acknowledge.', 'grcmanager');
        }
        $version = self::currentVersion($usersId);
        if ($version['fingerprint'] === '') {
            return __('You have no responsibility to acknowledge.', 'grcmanager');
        }
        if (!hash_equals($version['fingerprint'], $fingerprint)) {
            return __(
                'Your responsibilities have changed since this page was displayed: read them again, then confirm.',
                'grcmanager'
            );
        }
        $last = self::lastAcknowledgements([$usersId])[$usersId] ?? null;
        if (Rules::status($version['fingerprint'], $last['fingerprint'] ?? null) === Rules::STATUS_ACKNOWLEDGED) {
            return '';
        }
        $now = date('Y-m-d H:i:s');
        $DB->insert(self::getTable(), [
            'users_id'          => $usersId,
            'fingerprint'       => $version['fingerprint'],
            'assignments'       => (string) json_encode([
                'pairs'      => $version['pairs'],
                'activities' => $version['rows'],
            ], JSON_UNESCAPED_UNICODE),
            'activities_count'  => count($version['rows']),
            'date_acknowledged' => $now,
            'date_creation'     => $now,
        ]);

        return '';
    }

    /**
     * Bloc « Mes responsabilités » de « Mon espace GRC » : null si la personne n'est affectée à
     * aucune activité.
     *
     * @return array<string, mixed>|null
     */
    public static function mySummary(int $usersId): ?array
    {
        if ($usersId <= 0) {
            return null;
        }
        $version = self::currentVersion($usersId);
        if ($version['rows'] === []) {
            return null;
        }
        $last = self::lastAcknowledgements([$usersId])[$usersId] ?? null;
        $status = Rules::status($version['fingerprint'], $last['fingerprint'] ?? null);
        $before = [];
        if ($last !== null) {
            $snapshot = json_decode((string) $last['assignments'], true);
            $before = is_array($snapshot) ? array_map('strval', (array) ($snapshot['pairs'] ?? [])) : [];
        }
        $added = $status === Rules::STATUS_CHANGED ? Rules::diff($before, $version['pairs'])['added'] : [];
        $roles = ResponsibilityActivity::getRoles();
        $styles = ResponsibilityActivity::roleStyles();
        $rows = [];
        foreach ($version['rows'] as $row) {
            $badges = [];
            $isNew = false;
            foreach ($row['roles'] as $role) {
                $badges[] = ['label' => $roles[$role] ?? $role] + ($styles[$role] ?? []);
                $isNew = $isNew || in_array($row['activities_id'] . ':' . $role, $added, true);
            }
            $rows[] = [
                'label'  => $row['label'],
                'roles'  => $badges,
                'groups' => $row['groups'],
                'direct' => $row['direct'],
                'is_new' => $isNew,
            ];
        }

        return [
            'status'       => $status,
            'fingerprint'  => $version['fingerprint'],
            'rows'         => $rows,
            'last_date'    => $last !== null ? (string) Html::convDateTime((string) $last['date_acknowledged']) : '',
            'action'       => self::getFormURL(),
        ];
    }

    // ---------------------------------------------------------------------------------------------
    // Suivi dans la matrice et le PDF
    // ---------------------------------------------------------------------------------------------

    /**
     * Personnes concernées par les activités des entités de la session : utilisateurs actifs
     * affectés directement ou membres actifs d'un groupe affecté, avec leur état. En attente
     * d'abord, puis par nom.
     *
     * @return array{people: list<array<string, mixed>>, total: int, acknowledged: int, pending: int,
     *     rate: ?int, level: string}
     */
    public static function tracking(): array
    {
        $activities = ResponsibilityActivity::visibleActivities();
        $assignments = ResponsibilityActivity::assignmentsFor(
            array_map(static fn (array $a): int => (int) $a['id'], $activities)
        );
        $userIds = $groupIds = [];
        foreach (array_merge([], ...array_values($assignments)) as $row) {
            if ($row['itemtype'] === 'Group') {
                $groupIds[$row['items_id']] = $row['items_id'];
            } else {
                $userIds[$row['items_id']] = $row['items_id'];
            }
        }
        foreach (ResponsibilityActivity::activeMembers(array_values($groupIds)) as $members) {
            foreach ($members as $usersId) {
                $userIds[$usersId] = $usersId;
            }
        }
        $userIds = array_keys(ResponsibilityActivity::activeUsers(array_values($userIds)));
        $all = self::assignmentsOfUsers($userIds);
        $last = self::lastAcknowledgements($userIds);

        $people = [];
        $acknowledged = 0;
        foreach ($userIds as $usersId) {
            $status = Rules::status(Rules::fingerprint($all[$usersId] ?? []), $last[$usersId]['fingerprint'] ?? null);
            if ($status === Rules::STATUS_ACKNOWLEDGED) {
                $acknowledged++;
            }
            $people[] = [
                'users_id'   => $usersId,
                'name'       => (string) getUserName($usersId),
                'status'     => $status,
                'activities' => count(array_unique(array_column($all[$usersId] ?? [], 'activities_id'))),
                'date'       => isset($last[$usersId])
                    ? (string) Html::convDateTime((string) $last[$usersId]['date_acknowledged'])
                    : '',
            ];
        }
        usort($people, static fn (array $a, array $b): int => [
            $a['status'] === Rules::STATUS_ACKNOWLEDGED, $a['name'],
        ] <=> [$b['status'] === Rules::STATUS_ACKNOWLEDGED, $b['name']]);
        $rate = Rules::rate($acknowledged, count($people));

        return [
            'people'       => $people,
            'total'        => count($people),
            'acknowledged' => $acknowledged,
            'pending'      => count($people) - $acknowledged,
            'rate'         => $rate,
            'level'        => Rules::level($rate),
        ];
    }

    /** Notification de relance active (elle est créée désactivée), et notifications de GLPI actives. */
    public static function canRemind(): bool
    {
        global $CFG_GLPI;

        $notification = new Notification();

        return !empty($CFG_GLPI['use_notifications'])
            && $notification->getFromDBByCrit(['itemtype' => self::class, 'event' => self::REMINDER_EVENT])
            && (int) $notification->fields['is_active'] === 1;
    }

    /** Lien vers la notification de relance, pour qui peut la modifier (chaîne vide sinon). */
    public static function notificationUrl(): string
    {
        $notification = new Notification();
        if (
            !Notification::canUpdate()
            || !$notification->getFromDBByCrit(['itemtype' => self::class, 'event' => self::REMINDER_EVENT])
        ) {
            return '';
        }

        return Notification::getFormURLWithID($notification->getID());
    }

    /**
     * Relance des personnes en attente des entités de la session.
     *
     * @return int nombre de personnes relancées, -1 si la notification est désactivée
     */
    public static function sendReminders(): int
    {
        if (!self::canRemind()) {
            return -1;
        }
        $pending = array_column(array_filter(
            self::tracking()['people'],
            static fn (array $p): bool => $p['status'] !== Rules::STATUS_ACKNOWLEDGED
        ), 'users_id');
        if ($pending === []) {
            return 0;
        }
        $item = new self();
        $item->fields = ['id' => 0, 'entities_id' => 0, 'users_id' => 0];
        NotificationEvent::raiseEvent(self::REMINDER_EVENT, $item, [
            'entities_id' => 0,
            'users'       => array_values($pending),
        ]);

        return count($pending);
    }
}
