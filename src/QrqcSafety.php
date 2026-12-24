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
use GlpiPlugin\Grcmanager\Install\QrqcBoardTables;
use GlpiPlugin\Grcmanager\Services\Hse\QrqcRules;
use GlpiPlugin\Grcmanager\Services\Hse\WorkIncidentRules;
use Html;
use Session;

/**
 * Issue #1832 (lot 1) : zone Sécurité du tableau QRQC.
 *
 * Les événements viennent du registre des accidents du travail, incidents et presque-accidents
 * (WorkIncident, #1508) : fiches liées au tableau, et fiches du lieu de l'équipe. Seuls la date et le
 * type sont lus : aucun nom, aucune description sur le tableau. Les boutons « + Accident »,
 * « + Presque-accident » et « + Situation dangereuse » créent une fiche du registre, avec ses règles et
 * sous ses droits ; la fiche se complète ensuite dans le registre. Seule la validation « jour sûr » est
 * enregistrée par le tableau.
 */
final class QrqcSafety
{
    /**
     * Critères des fiches du registre que montre le tableau, dans les entités de la session ; null si
     * le tableau n'en montre aucune.
     *
     * @return array<mixed>|null
     */
    private static function scope(QrqcBoard $board): ?array
    {
        $table = WorkIncident::getTable();
        $or = [];
        $ids = QrqcBoard::linkedIds((int) $board->getID(), WorkIncident::class);
        if ($ids !== []) {
            $or[] = ['id' => $ids];
        }
        $location = (int) ($board->fields['locations_id'] ?? 0);
        if ($location > 0) {
            $or[] = ['locations_id' => $location];
        }
        if ($or === [] || !WorkIncident::canView()) {
            return null;
        }

        return array_merge([['OR' => $or]], EntityPerimeter::criteria($table));
    }

    /**
     * Jours avec un accident et jours avec une alerte (incident, presque-accident, situation
     * dangereuse) entre $from et $to.
     *
     * @return array{accidents: array<string, true>, alerts: array<string, true>}
     */
    public static function eventDays(QrqcBoard $board, string $from, string $to): array
    {
        global $DB;

        $days = ['accidents' => [], 'alerts' => []];
        $scope = self::scope($board);
        if ($scope === null) {
            return $days;
        }
        foreach (
            $DB->request([
                'SELECT' => ['event_date', 'event_type'],
                'FROM'   => WorkIncident::getTable(),
                'WHERE'  => array_merge([['event_date' => ['>=', $from]], ['event_date' => ['<=', $to]]], $scope),
            ]) as $row
        ) {
            $key = QrqcRules::isAccident((string) $row['event_type']) ? 'accidents' : 'alerts';
            $days[$key][(string) $row['event_date']] = true;
        }

        return $days;
    }

    /** Date du dernier accident montré par le tableau, au plus tard $today. */
    public static function lastAccident(QrqcBoard $board, string $today): ?string
    {
        global $DB;

        $scope = self::scope($board);
        if ($scope === null) {
            return null;
        }
        $row = $DB->request([
            'SELECT' => ['MAX' => 'event_date AS last'],
            'FROM'   => WorkIncident::getTable(),
            'WHERE'  => array_merge([
                'event_type' => WorkIncidentRules::ACCIDENT_TYPES,
                ['event_date' => ['<=', $today]],
            ], $scope),
        ])->current();

        return QrqcRules::date($row['last'] ?? null);
    }

    /** @return array<string, true> jours validés « jour sûr » entre $from et $to */
    public static function safeDays(int $boardId, string $from, string $to): array
    {
        global $DB;

        $days = [];
        foreach (
            $DB->request([
                'SELECT' => ['day'],
                'FROM'   => QrqcBoardTables::SAFE_DAYS,
                'WHERE'  => [QrqcBoardTables::FK => $boardId, ['day' => ['>=', $from]], ['day' => ['<=', $to]]],
            ]) as $row
        ) {
            $days[(string) $row['day']] = true;
        }

        return $days;
    }

    /**
     * Données de la zone : croix du mois de la semaine, compteurs, jours sans accident, droits.
     *
     * @return array<string, mixed>
     */
    public static function data(QrqcBoard $board, string $monday, string $today): array
    {
        $month = QrqcRules::crossMonth($monday);
        $from = sprintf('%04d-%02d-01', $month['year'], $month['month']);
        $to = sprintf('%04d-%02d-%02d', $month['year'], $month['month'], $month['days']);
        $events = self::eventDays($board, $from, $to);
        $cross = QrqcRules::cross(
            $month['year'],
            $month['month'],
            $today,
            $events['accidents'],
            $events['alerts'],
            self::safeDays((int) $board->getID(), $from, $to)
        );
        $start = QrqcRules::date($board->fields['start_date'] ?? null)
            ?? QrqcRules::date(substr((string) ($board->fields['date_creation'] ?? ''), 0, 10));
        $streak = QrqcRules::daysWithoutAccident($today, self::lastAccident($board, $today), $start);
        $lastDay = strcmp($to, $today) < 0 ? $to : $today;

        return [
            'month'        => QrqcBoard::monthLabel($month['year'], $month['month']),
            'rows'         => $cross['rows'],
            'counts'       => $cross['counts'],
            'streak'       => $streak === null ? null : $streak + ['since_label' => Html::convDate($streak['since'])],
            'can_validate' => (bool) $board->can((int) $board->getID(), UPDATE),
            'can_report'   => (bool) WorkIncident::canCreate(),
            'register_url' => WorkIncident::canView() ? WorkIncident::getSearchURL() : '',
            'has_scope'    => self::scope($board) !== null || WorkIncident::canCreate(),
            'min_day'      => $from,
            'max_day'      => strcmp($from, $today) > 0 ? $from : $lastDay,
            'default_day'  => strcmp($today, $to) > 0 || strcmp($today, $from) < 0 ? $lastDay : $today,
        ];
    }

    /**
     * Valide ou retire la validation « jour sûr » d'un jour passé ou du jour même. Droit de
     * modification du tableau exigé.
     */
    public static function toggleSafeDay(QrqcBoard $board, mixed $day, string $today): void
    {
        global $DB;

        $board->check((int) $board->getID(), UPDATE);
        $day = QrqcRules::date($day);
        if ($day === null || strcmp($day, $today) > 0) {
            Session::addMessageAfterRedirect(
                htmlescape(__('Only a past day or today can be validated.', 'grcmanager')),
                false,
                ERROR
            );

            return;
        }
        $where = [QrqcBoardTables::FK => (int) $board->getID(), 'day' => $day];
        if (self::safeDays((int) $board->getID(), $day, $day) !== []) {
            $DB->delete(QrqcBoardTables::SAFE_DAYS, $where);

            return;
        }
        $DB->insert(QrqcBoardTables::SAFE_DAYS, $where + [
            'users_id'      => (int) Session::getLoginUserID(),
            'date_creation' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * « + Accident », « + Presque-accident », « + Situation dangereuse » : fiche créée dans le registre
     * (entité et lieu du tableau), sous ses droits et ses règles, puis liée au tableau. Le message
     * renvoie vers la fiche à compléter.
     *
     * @param array<string, mixed> $post
     */
    public static function report(QrqcBoard $board, array $post, string $today): void
    {
        $button = QrqcRules::eventButton($post['event'] ?? '');
        if ($button === '') {
            throw new AccessDeniedHttpException();
        }
        $type = QrqcRules::EVENT_TYPES[$button];
        $name = QrqcRules::text($post['event_name'] ?? '');
        $input = [
            'name'         => $name !== '' ? $name : sprintf(
                __('%1$s reported on the QRQC board: %2$s', 'grcmanager'),
                WorkIncident::typeLabels()[$type],
                (string) $board->fields['name']
            ),
            'event_type'   => $type,
            'event_date'   => QrqcRules::date($post['event_day'] ?? null) ?? $today,
            'entities_id'  => (int) $board->fields['entities_id'],
            'locations_id' => (int) $board->fields['locations_id'],
        ];
        $incident = new WorkIncident();
        $incident->check(-1, CREATE, $input);
        $id = (int) $incident->add($input);
        if ($id <= 0) {
            return;
        }
        QrqcBoard::link((int) $board->getID(), WorkIncident::class, $id);
        Session::addMessageAfterRedirect(sprintf(
            '%s <a href="%s">%s</a>',
            htmlescape(__('The event is recorded in the register.', 'grcmanager')),
            htmlescape(WorkIncident::getFormURLWithID($id)),
            htmlescape(__('Complete the record', 'grcmanager'))
        ));
    }
}
