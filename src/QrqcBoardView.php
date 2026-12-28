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

use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\QrqcTables;
use GlpiPlugin\Grcmanager\Services\Hse\QrqcRules as Rules;
use GlpiPlugin\Grcmanager\Services\Hse\WorkIncidentRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Html;
use Session;
use Toolbox;

/**
 * Issue #1832 : page d'un tableau QRQC d'équipe (front/qrqcboard.view.php), semaine par semaine.
 *
 * - Sécurité (vert) : croix du mois alimentée par le registre des accidents, incidents et
 *   presque-accidents (WorkIncident) du lieu ou de l'unité de travail du tableau, jours sans
 *   accident, déclaration rapide d'un événement dans ce registre (sans nom), jour sûr validé en un clic ;
 * - Objectifs de la semaine (bleu) : trois au plus, à faire, en cours ou atteint, reliés au besoin à un
 *   objectif du système de management ;
 * - Performance (jaune) : valeur de l'indicateur du tableau par jour ouvré, histogramme avec la cible ;
 * - Actions (gris) : non-conformités suivies par le tableau (problème, action corrective, responsable,
 *   échéance, quatre étapes jusqu'à l'efficacité vérifiée), retards signalés ;
 * - lot 2 : État d'esprit (violet) : vote anonyme en cinq visages (ni compte, ni heure enregistrés),
 *   moyenne comparée à la semaine précédente ; animation (chronomètre par zone, réunion clôturée avec
 *   sa durée, son animateur et le nombre de présents) ; compte rendu de la semaine (report()).
 *
 * Lecture : droit de lecture sur le tableau (rubrique, ISO 45001, entité). Écritures : droit de
 * modification du tableau, plus celui de l'objet réutilisé (création d'un événement, d'une
 * non-conformité, modification d'une non-conformité) ; jeton CSRF vérifié par GLPI.
 */
final class QrqcBoardView
{
    /** Envois reconnus par handle(). */
    private const ACTIONS = [
        'validate_day', 'declare_event', 'add_goal', 'goal_status', 'delete_goal', 'save_values', 'link_action',
        'add_action', 'action_status', 'unlink_action', 'vote_mood', 'close_meeting',
    ];

    public static function today(): string
    {
        return CalibrationPlan::today();
    }

    private static function now(): string
    {
        return (string) (Session::getCurrentTime() ?: date('Y-m-d H:i:s'));
    }

    // ------------------------------------------------------------------
    // Affichage
    // ------------------------------------------------------------------

    public static function show(QrqcBoard $board, mixed $week): void
    {
        TemplateRenderer::getInstance()->display(
            '@grcmanager/qrqc_board.html.twig',
            self::data($board, Rules::week($week, self::today()))
        );
    }

    /** @return array<string, mixed> */
    public static function data(QrqcBoard $board, string $week): array
    {
        $id = (int) $board->getID();
        $today = self::today();
        $groupId = (int) $board->fields['groups_id'];

        return [
            'board'        => [
                'id'       => $id,
                'name'     => (string) $board->fields['name'],
                'team'     => $groupId > 0 ? Dropdown::getDropdownName('glpi_groups', $groupId) : '',
                'settings' => QrqcBoard::getFormURLWithID($id),
            ],
            'week'         => $week,
            'week_number'  => (int) substr($week, -2),
            'week_year'    => (int) substr($week, 0, 4),
            'week_start'   => Html::convDate(Rules::monday($week)),
            'week_end'     => Html::convDate(Rules::days($week)[6]),
            'previous_url' => QrqcBoard::boardUrl($id, Rules::shift($week, -1)),
            'next_url'     => QrqcBoard::boardUrl($id, Rules::shift($week, 1)),
            'current_url'  => QrqcBoard::boardUrl($id),
            'is_current'   => $week === Rules::week(null, $today),
            'action'       => QrqcBoard::boardUrl($id, $week),
            'can_edit'     => (bool) $board->can($id, UPDATE),
            'safety'       => self::safety($board, $week, $today),
            'goals'        => self::goals($board, $week),
            'performance'  => self::performance($board, $week, $today),
            'actions'      => self::actions($board, $today),
            'mood'         => self::mood($board, $week),
            'meetings'     => self::meetings($board, $week),
            'zones'        => self::zones($board),
            'report_url'   => QrqcBoard::reportUrl($id, $week),
        ];
    }

    /**
     * Zones du chronomètre : clé, nom et durée en secondes.
     *
     * @return list<array{key: string, label: string, seconds: int}>
     */
    public static function zones(QrqcBoard $board): array
    {
        $minutes = Rules::zoneMinutes($board->fields['zone_minutes'] ?? null);
        $zones = [];
        foreach (Rules::ZONES as $index => $key) {
            $zones[] = ['key' => $key, 'label' => QrqcBoard::zoneLabels()[$key], 'seconds' => $minutes[$index] * 60];
        }

        return $zones;
    }

    /**
     * Notes d'état d'esprit d'une semaine.
     *
     * @return list<int>
     */
    public static function moodScores(int $boardId, string $week): array
    {
        global $DB;

        $scores = [];
        foreach (
            $DB->request([
                'SELECT' => ['score'],
                'FROM'   => QrqcTables::MOODS,
                'WHERE'  => [QrqcTables::BOARD_FK => $boardId, 'week' => $week],
            ]) as $row
        ) {
            $score = Rules::mood($row['score']);
            if ($score > 0) {
                $scores[] = $score;
            }
        }

        return $scores;
    }

    /** @return array<int, string> note => nom du visage */
    public static function moodLabels(): array
    {
        return [
            1 => __('Very bad', 'grcmanager'),
            2 => __('Bad', 'grcmanager'),
            3 => __('So-so', 'grcmanager'),
            4 => __('Good', 'grcmanager'),
            5 => __('Very good', 'grcmanager'),
        ];
    }

    /** @return array<string, mixed> */
    private static function mood(QrqcBoard $board, string $week): array
    {
        $scores = self::moodScores((int) $board->getID(), $week);
        $average = Rules::moodAverage($scores);
        $previous = Rules::moodAverage(self::moodScores((int) $board->getID(), Rules::shift($week, -1)));
        $faces = [];
        foreach (self::moodLabels() as $score => $label) {
            $faces[] = [
                'score' => $score,
                'label' => $label,
                'style' => Rules::moodStyle((int) $score),
                'count' => count(array_filter($scores, static fn (int $value): bool => $value === (int) $score)),
            ];
        }

        return [
            'faces'         => $faces,
            'votes'         => count($scores),
            'average'       => $average,
            'previous'      => $previous,
            // Nombres écrits selon la langue de la session (3,5 en français).
            'average_text'  => $average === null ? '' : Html::formatNumber($average, false, 1),
            'previous_text' => $previous === null ? '' : Html::formatNumber($previous, false, 1),
            'trend'         => Rules::moodTrend($average, $previous),
            'style'         => $average === null ? null : Rules::moodStyle((int) round($average)),
            'can_vote'      => $week === Rules::week(null, self::today()),
        ];
    }

    /**
     * Réunions clôturées de la semaine : date, durée, animateur, présents.
     *
     * @return list<array<string, mixed>>
     */
    public static function meetings(QrqcBoard $board, string $week): array
    {
        global $DB;

        $meetings = [];
        foreach (
            $DB->request([
                'FROM'  => QrqcTables::MEETINGS,
                'WHERE' => [QrqcTables::BOARD_FK => (int) $board->getID(), 'week' => $week],
                'ORDER' => ['meeting_date ASC', 'id ASC'],
            ]) as $row
        ) {
            $meetings[] = [
                'date'      => Html::convDateTime((string) $row['meeting_date']),
                'duration'  => (int) $row['duration_minutes'],
                'attendees' => (int) $row['attendees'],
                'leader'    => (int) $row['users_id'] > 0 ? getUserName((int) $row['users_id']) : '',
                'comment'   => (string) ($row['comment'] ?? ''),
            ];
        }

        return $meetings;
    }

    /**
     * Critère des événements du registre rattachés au tableau : son lieu ou son unité de travail.
     *
     * @return array<string, mixed>
     */
    private static function scope(QrqcBoard $board): array
    {
        $or = [];
        if ((int) $board->fields['locations_id'] > 0) {
            $or[] = ['locations_id' => (int) $board->fields['locations_id']];
        }
        if (trim((string) $board->fields['work_unit']) !== '') {
            $or[] = ['work_unit' => trim((string) $board->fields['work_unit'])];
        }

        return $or === [] ? ['id' => 0] : ['OR' => $or];
    }

    /**
     * Événements du registre lisibles, rattachés au tableau, entre deux dates.
     *
     * @return list<array<string, mixed>>
     */
    public static function events(QrqcBoard $board, string $from, string $to): array
    {
        global $DB;

        if (!WorkIncident::canView()) {
            return [];
        }
        $table = WorkIncident::getTable();
        $rows = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'event_type', 'event_date', 'status'],
                'FROM'   => $table,
                'WHERE'  => array_merge(
                    [['event_date' => ['>=', $from]], ['event_date' => ['<=', $to]], self::scope($board)],
                    EntityPerimeter::criteria($table)
                ),
                'ORDER'  => ['event_date DESC', 'id DESC'],
            ]) as $row
        ) {
            $rows[] = $row;
        }

        return $rows;
    }

    /** Date du dernier accident rattaché au tableau, null s'il n'y en a aucun. */
    public static function lastAccident(QrqcBoard $board, string $today): ?string
    {
        global $DB;

        if (!WorkIncident::canView()) {
            return null;
        }
        $table = WorkIncident::getTable();
        $row = $DB->request([
            'SELECT' => ['event_date'],
            'FROM'   => $table,
            'WHERE'  => array_merge(
                [
                    ['event_type' => WorkIncidentRules::ACCIDENT_TYPES],
                    ['event_date' => ['<=', $today]],
                    self::scope($board),
                ],
                EntityPerimeter::criteria($table)
            ),
            'ORDER'  => ['event_date DESC'],
            'LIMIT'  => 1,
        ])->current();

        return $row === null ? null : WorkIncidentRules::date($row['event_date']);
    }

    /**
     * Lignes des jours du tableau entre deux dates : jour => jour sûr validé, valeur de l'indicateur.
     *
     * @return array<string, array{is_safe: bool, perf_value: float|null}>
     */
    public static function dayRows(int $boardId, string $from, string $to): array
    {
        global $DB;

        $days = [];
        foreach (
            $DB->request([
                'SELECT' => ['day', 'is_safe', 'perf_value'],
                'FROM'   => QrqcTables::DAYS,
                'WHERE'  => [QrqcTables::BOARD_FK => $boardId, ['day' => ['>=', $from]], ['day' => ['<=', $to]]],
            ]) as $row
        ) {
            $days[(string) $row['day']] = [
                'is_safe'    => (bool) $row['is_safe'],
                'perf_value' => Rules::number($row['perf_value']),
            ];
        }

        return $days;
    }

    /** @return array<string, mixed> */
    private static function safety(QrqcBoard $board, string $week, string $today): array
    {
        $days = Rules::monthDays(Rules::month($week));
        $first = $days[0];
        $last = $days[count($days) - 1];
        $events = self::events($board, $first, $last);
        $typesByDay = [];
        foreach ($events as $event) {
            $typesByDay[(string) $event['event_date']][] = (string) $event['event_type'];
        }
        $validated = self::dayRows((int) $board->getID(), $first, $last);
        $labels = self::stateLabels();
        $weekDays = Rules::days($week);
        $cells = [];
        foreach ($days as $index => $day) {
            $state = Rules::dayState($day, $today, $typesByDay[$day] ?? [], $validated[$day]['is_safe'] ?? false);
            $cells[] = Rules::crossCell($index + 1) + [
                'day'     => $index + 1,
                'date'    => $day,
                'state'   => $state,
                'style'   => Rules::stateStyle($state),
                'label'   => sprintf(__('%1$s: %2$s', 'grcmanager'), Html::convDate($day), $labels[$state]),
                'in_week' => in_array($day, $weekDays, true),
            ];
        }
        $lastAccident = self::lastAccident($board, $today);
        $typeLabels = WorkIncident::typeLabels();
        $list = [];
        foreach ($events as $event) {
            $type = WorkIncidentRules::type($event['event_type']);
            $list[] = [
                'name'  => (string) $event['name'],
                'date'  => Html::convDate((string) $event['event_date']),
                'type'  => $typeLabels[$type],
                'style' => WorkIncidentRules::typeStyle($type),
                'url'   => WorkIncident::getFormURLWithID((int) $event['id']),
            ];
        }
        $legend = [];
        foreach ([Rules::STATE_SAFE, Rules::STATE_ALERT, Rules::STATE_ACCIDENT, Rules::STATE_TO_VALIDATE] as $state) {
            $legend[] = ['label' => $labels[$state], 'style' => Rules::stateStyle($state)];
        }

        return [
            'month'          => self::monthLabel(Rules::month($week)),
            'cells'          => $cells,
            'legend'         => $legend,
            'days_without'   => Rules::daysWithoutAccident($lastAccident, $today),
            'last_accident'  => $lastAccident === null ? '' : Html::convDate($lastAccident),
            'events'         => $list,
            'can_read'       => WorkIncident::canView(),
            'can_declare'    => WorkIncident::canCreate(),
            'register_url'   => WorkIncident::getSearchURL(),
            'accident_types' => array_intersect_key($typeLabels, array_flip(WorkIncidentRules::ACCIDENT_TYPES)),
            'near_miss'      => WorkIncidentRules::TYPE_NEAR_MISS,
            'dangerous'      => WorkIncidentRules::TYPE_DANGEROUS_SITUATION,
            'today'          => $today,
        ];
    }

    /** Mois de la croix en toutes lettres, dans la langue de la session (« décembre 2026 »). */
    public static function monthLabel(string $month): string
    {
        [$year, $number] = explode('-', $month);
        $names = Toolbox::getMonthsOfYearArray();

        return sprintf('%s %s', $names[(int) $number] ?? $number, $year);
    }

    /** Jour de la semaine et numéro du jour, dans la langue de la session (« Lundi 21 »). */
    public static function dayLabel(string $day): string
    {
        $time = strtotime($day);
        $names = Toolbox::getDaysOfWeekArray();

        return $time === false ? $day : sprintf('%s %d', $names[(int) date('w', $time)] ?? '', (int) date('j', $time));
    }

    /** @return array<string, string> */
    public static function stateLabels(): array
    {
        return [
            Rules::STATE_ACCIDENT    => __('Accident', 'grcmanager'),
            Rules::STATE_ALERT       => __('Alert: incident, near miss or dangerous situation', 'grcmanager'),
            Rules::STATE_SAFE        => __('Safe day', 'grcmanager'),
            Rules::STATE_TO_VALIDATE => __('Day to validate', 'grcmanager'),
            Rules::STATE_FUTURE      => __('Day to come', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function goalLabels(): array
    {
        return [
            Rules::GOAL_TODO  => __('To do', 'grcmanager'),
            Rules::GOAL_DOING => __('In progress', 'grcmanager'),
            Rules::GOAL_DONE  => __('Achieved', 'grcmanager'),
        ];
    }

    /**
     * Objectifs de la semaine du tableau.
     *
     * @return list<array<string, mixed>>
     */
    public static function weekGoals(int $boardId, string $week): array
    {
        global $DB;

        $goals = [];
        foreach (
            $DB->request([
                'FROM'  => QrqcTables::GOALS,
                'WHERE' => [QrqcTables::BOARD_FK => $boardId, 'week' => $week],
                'ORDER' => ['id ASC'],
                'LIMIT' => Rules::MAX_GOALS,
            ]) as $row
        ) {
            $goals[] = $row;
        }

        return $goals;
    }

    /** @return array<string, mixed> */
    private static function goals(QrqcBoard $board, string $week): array
    {
        $labels = self::goalLabels();
        $rows = [];
        foreach (self::weekGoals((int) $board->getID(), $week) as $goal) {
            $status = Rules::goalStatus($goal['status']);
            $rows[] = [
                'id'        => (int) $goal['id'],
                'name'      => (string) $goal['name'],
                'status'    => $status,
                'label'     => $labels[$status],
                'style'     => Rules::goalStyle($status),
                'objective' => EnvironmentalIndicator::linkedObjective((int) $goal[QrqcBoard::OBJECTIVE_FK]),
            ];
        }
        $statuses = [];
        foreach (Rules::GOAL_STATUSES as $status) {
            $statuses[] = ['key' => $status, 'label' => $labels[$status], 'style' => Rules::goalStyle($status)];
        }

        return [
            'rows'           => $rows,
            'statuses'       => $statuses,
            'can_add'        => count($rows) < Rules::MAX_GOALS,
            'max'            => Rules::MAX_GOALS,
            'objectives'     => EnvironmentalIndicator::objectiveChoices(),
            'can_objectives' => (bool) Objective::canView(),
            'objective_fk'   => QrqcBoard::OBJECTIVE_FK,
        ];
    }

    /** @return array<string, mixed> */
    private static function performance(QrqcBoard $board, string $week, string $today): array
    {
        $days = Rules::days($week, Rules::WORKING_DAYS);
        $rows = self::dayRows((int) $board->getID(), $days[0], $days[count($days) - 1]);
        $values = [];
        foreach ($days as $day) {
            $values[$day] = $rows[$day]['perf_value'] ?? null;
        }
        $target = Rules::number($board->fields['perf_target']);
        $direction = Rules::direction($board->fields['perf_direction']);
        $chart = Rules::chart($values, $target, $direction);
        $bars = [];
        foreach ($chart['bars'] as $day => $bar) {
            $bars[] = $bar + ['date' => $day, 'label' => self::dayLabel($day), 'editable' => $day <= $today];
        }

        return [
            'configured' => trim((string) $board->fields['perf_name']) !== '',
            'name'       => (string) $board->fields['perf_name'],
            'unit'       => (string) $board->fields['perf_unit'],
            'target'     => $target,
            'direction'  => QrqcBoard::directionLabels()[$direction],
            'bars'       => $bars,
            'target_pct' => $chart['target'],
            'objective'  => EnvironmentalIndicator::linkedObjective((int) $board->fields[QrqcBoard::OBJECTIVE_FK]),
        ];
    }

    /**
     * Non-conformités suivies par le tableau et lisibles par la session.
     *
     * @return list<array<string, mixed>>
     */
    public static function linkedNonconformities(int $boardId): array
    {
        global $DB;

        if (!Nonconformity::canView()) {
            return [];
        }
        $ids = [];
        foreach (
            $DB->request([
                'SELECT' => ['nonconformities_id'],
                'FROM'   => QrqcTables::ACTIONS,
                'WHERE'  => [QrqcTables::BOARD_FK => $boardId],
            ]) as $row
        ) {
            $ids[] = (int) $row['nonconformities_id'];
        }
        if ($ids === []) {
            return [];
        }
        $table = Nonconformity::getTable();
        $rows = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'title', 'corrective_action', 'users_id', 'due_date', 'status'],
                'FROM'   => $table,
                'WHERE'  => array_merge([['id' => $ids]], ItemStandard::perimeter(Nonconformity::class, $table)),
                'ORDER'  => ['due_date ASC', 'id ASC'],
            ]) as $row
        ) {
            $rows[] = $row;
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private static function actions(QrqcBoard $board, string $today): array
    {
        $statuses = Nonconformity::getStatuses();
        $rows = [];
        $linked = [];
        foreach (self::linkedNonconformities((int) $board->getID()) as $nc) {
            $id = (int) $nc['id'];
            $linked[] = $id;
            $step = Rules::actionStep($nc['status']);
            $rows[] = [
                'id'         => $id,
                'problem'    => (string) $nc['title'],
                'action'     => trim((string) $nc['corrective_action']),
                'owner'      => (int) $nc['users_id'] > 0 ? getUserName((int) $nc['users_id']) : '',
                'due'        => $nc['due_date'] === null ? '' : Html::convDate((string) $nc['due_date']),
                'status'     => (string) $nc['status'],
                'step'       => $step,
                'label'      => $statuses[(string) $nc['status']] ?? '',
                'style'      => Rules::actionStyle($step),
                'overdue'    => Rules::isOverdue($nc['status'], $nc['due_date'], $today),
                'url'        => Nonconformity::getFormURLWithID($id),
                'can_update' => (bool) (new Nonconformity())->can($id, UPDATE),
            ];
        }
        $canRead = (bool) Nonconformity::canView();
        $choices = $canRead ? NonconformingOutput::nonconformityChoices() : [];
        foreach ($linked as $id) {
            unset($choices[$id]);
        }

        return [
            'can_read'   => $canRead,
            'can_create' => (bool) Nonconformity::canCreate(),
            'rows'       => $rows,
            'open'       => count(array_filter($rows, static fn (array $row): bool => $row['step'] <= 2)),
            'overdue'    => count(array_filter($rows, static fn (array $row): bool => $row['overdue'])),
            'statuses'   => $statuses,
            'choices'    => $choices,
            'steps'      => count(Rules::ACTION_STEPS),
        ];
    }

    // ------------------------------------------------------------------
    // Saisie
    // ------------------------------------------------------------------

    /**
     * Traite un envoi du tableau et renvoie l'adresse où revenir. Le tableau doit être lisible
     * (vérifié par la page) ; chaque écriture exige le droit de modification du tableau, et celui de
     * l'objet réutilisé.
     *
     * @param array<string, mixed> $post
     */
    public static function handle(QrqcBoard $board, array $post): string
    {
        $week = Rules::week($post['week'] ?? null, self::today());
        $back = QrqcBoard::boardUrl((int) $board->getID(), $week);
        $action = '';
        foreach (self::ACTIONS as $candidate) {
            if (isset($post[$candidate])) {
                $action = $candidate;
                break;
            }
        }
        if ($action === '') {
            return $back;
        }
        if (!$board->can((int) $board->getID(), UPDATE)) {
            self::message(__('You cannot change this board.', 'grcmanager'), ERROR);

            return $back;
        }
        $nonconformityId = (int) ($post['nonconformities_id'] ?? 0);
        $done = match ($action) {
            'validate_day'  => self::validateDay($board, $post),
            'declare_event' => self::declareEvent($board, $post),
            'add_goal'      => self::addGoal($board, $week, $post),
            'goal_status'   => self::setGoalStatus($board, $post),
            'delete_goal'   => self::deleteGoal($board, $post),
            'save_values'   => self::saveValues($board, $week, $post),
            'link_action'   => self::linkAction($board, $nonconformityId),
            'add_action'    => self::addAction($board, $post),
            'action_status' => self::setActionStatus($board, $post),
            'vote_mood'     => self::voteMood($board, $week, $post),
            'close_meeting' => self::closeMeeting($board, $week, $post),
            default         => self::unlinkAction($board, $nonconformityId),
        };
        if ($done) {
            self::message(__('Board updated.', 'grcmanager'));
        }

        return $back;
    }

    private static function message(string $text, int $type = INFO): void
    {
        Session::addMessageAfterRedirect(htmlescape($text), false, $type);
    }

    /** @param array<string, mixed> $post */
    private static function validateDay(QrqcBoard $board, array $post): bool
    {
        global $DB;

        $day = WorkIncidentRules::date($post['day'] ?? null);
        if ($day === null || $day > self::today()) {
            self::message(__('Only a past day or today can be validated.', 'grcmanager'), ERROR);

            return false;
        }

        return (bool) $DB->updateOrInsert(QrqcTables::DAYS, [
            'is_safe'  => empty($post['is_safe']) ? 0 : 1,
            'users_id' => (int) Session::getLoginUserID(),
            'date_mod' => self::now(),
        ], [QrqcTables::BOARD_FK => (int) $board->getID(), 'day' => $day]);
    }

    /**
     * Déclaration rapide d'un événement dans le registre des accidents, incidents et
     * presque-accidents : type, objet, date et faits ; lieu, unité de travail et entité du tableau.
     * Aucun nom. Les règles du registre s'appliquent (date passée, lieu lisible).
     *
     * @param array<string, mixed> $post
     */
    private static function declareEvent(QrqcBoard $board, array $post): bool
    {
        $input = [
            'name'         => trim((string) ($post['name'] ?? '')),
            'event_type'   => WorkIncidentRules::type($post['event_type'] ?? ''),
            'event_date'   => $post['event_date'] ?? self::today(),
            'description'  => trim((string) ($post['description'] ?? '')),
            'entities_id'  => (int) $board->fields['entities_id'],
            'locations_id' => (int) $board->fields['locations_id'],
            'work_unit'    => (string) $board->fields['work_unit'],
            'status'       => WorkIncidentRules::STATUS_REPORTED,
        ];
        $event = new WorkIncident();
        if (!WorkIncident::canCreate() || !$event->can(-1, CREATE, $input)) {
            self::message(__('You cannot record an event in the register.', 'grcmanager'), ERROR);

            return false;
        }
        if ((int) $event->add($input) <= 0) {
            return false;
        }
        self::message(__(
            'Event recorded in the register of accidents and incidents: complete its analysis there.',
            'grcmanager'
        ));

        return false;
    }

    /** @param array<string, mixed> $post */
    private static function addGoal(QrqcBoard $board, string $week, array $post): bool
    {
        global $DB;

        $name = mb_substr(trim((string) ($post['name'] ?? '')), 0, 255);
        if ($name === '') {
            self::message(__('Describe the objective in a few words.', 'grcmanager'), ERROR);

            return false;
        }
        if (count(self::weekGoals((int) $board->getID(), $week)) >= Rules::MAX_GOALS) {
            self::message(sprintf(__('%d objectives at most per week.', 'grcmanager'), Rules::MAX_GOALS), ERROR);

            return false;
        }

        return (bool) $DB->insert(QrqcTables::GOALS, [
            QrqcTables::BOARD_FK    => (int) $board->getID(),
            'week'                  => $week,
            'name'                  => $name,
            'status'                => Rules::GOAL_TODO,
            QrqcBoard::OBJECTIVE_FK => FormPreset::readableId(
                Objective::class,
                (int) ($post[QrqcBoard::OBJECTIVE_FK] ?? 0)
            ),
            'users_id'              => (int) Session::getLoginUserID(),
            'date_mod'              => self::now(),
        ]);
    }

    /** @param array<string, mixed> $post */
    private static function setGoalStatus(QrqcBoard $board, array $post): bool
    {
        global $DB;

        return (bool) $DB->update(QrqcTables::GOALS, [
            'status'   => Rules::goalStatus($post['status'] ?? ''),
            'users_id' => (int) Session::getLoginUserID(),
            'date_mod' => self::now(),
        ], ['id' => (int) ($post['goal'] ?? 0), QrqcTables::BOARD_FK => (int) $board->getID()]);
    }

    /** @param array<string, mixed> $post */
    private static function deleteGoal(QrqcBoard $board, array $post): bool
    {
        global $DB;

        return (bool) $DB->delete(
            QrqcTables::GOALS,
            ['id' => (int) ($post['goal'] ?? 0), QrqcTables::BOARD_FK => (int) $board->getID()]
        );
    }

    /**
     * Valeurs de l'indicateur des jours ouvrés de la semaine (jours à venir exclus) ; une valeur vide
     * efface celle du jour.
     *
     * @param array<string, mixed> $post
     */
    private static function saveValues(QrqcBoard $board, string $week, array $post): bool
    {
        global $DB;

        $values = is_array($post['values'] ?? null) ? $post['values'] : [];
        foreach (Rules::days($week, Rules::WORKING_DAYS) as $day) {
            if (!array_key_exists($day, $values) || $day > self::today()) {
                continue;
            }
            $DB->updateOrInsert(QrqcTables::DAYS, [
                'perf_value' => Rules::number($values[$day]),
                'users_id'   => (int) Session::getLoginUserID(),
                'date_mod'   => self::now(),
            ], [QrqcTables::BOARD_FK => (int) $board->getID(), 'day' => $day]);
        }

        return true;
    }

    /** Suivre sur le tableau une non-conformité lisible, une seule fois. */
    private static function linkAction(QrqcBoard $board, int $nonconformityId): bool
    {
        global $DB;

        if (FormPreset::readableId(Nonconformity::class, $nonconformityId) === 0) {
            self::message(__('Choose a nonconformity you can view.', 'grcmanager'), ERROR);

            return false;
        }
        $where = [QrqcTables::BOARD_FK => (int) $board->getID(), 'nonconformities_id' => $nonconformityId];
        if (countElementsInTable(QrqcTables::ACTIONS, $where) > 0) {
            return false;
        }

        return (bool) $DB->insert(QrqcTables::ACTIONS, $where + [
            'users_id'      => (int) Session::getLoginUserID(),
            'date_creation' => self::now(),
        ]);
    }

    /**
     * Nouvelle action décidée en réunion : une non-conformité (problème, action corrective,
     * responsable, échéance) dans l'entité du tableau, rattachée à ISO 45001, suivie par le tableau.
     *
     * @param array<string, mixed> $post
     */
    private static function addAction(QrqcBoard $board, array $post): bool
    {
        $title = mb_substr(trim((string) ($post['title'] ?? '')), 0, 255);
        if ($title === '') {
            self::message(__('Describe the problem in a few words.', 'grcmanager'), ERROR);

            return false;
        }
        $input = [
            'title'             => $title,
            'description'       => sprintf(
                __('Raised at the QRQC meeting of the team %s.', 'grcmanager'),
                (string) $board->fields['name']
            ),
            'corrective_action' => trim((string) ($post['corrective_action'] ?? '')),
            'users_id'          => max(0, (int) ($post['users_id'] ?? 0)),
            'due_date'          => WorkIncidentRules::date($post['due_date'] ?? null),
            'entities_id'       => (int) $board->fields['entities_id'],
            'severity'          => 'minor',
            'finding_type'      => 'nonconformity',
        ];
        $nc = new Nonconformity();
        $nc->channelRestricted = true;
        if (!Nonconformity::canCreate() || !$nc->can(-1, CREATE, $input)) {
            self::message(__('You cannot create a nonconformity.', 'grcmanager'), ERROR);

            return false;
        }
        $id = (int) $nc->add($input);
        if ($id <= 0) {
            return false;
        }
        ItemStandard::set(Nonconformity::class, $id, [StandardRules::ISO45001]);

        return self::linkAction($board, $id);
    }

    /**
     * Étape d'une action suivie : statut de la non-conformité, avec ses propres règles (une
     * non-conformité ne se ferme pas sans action corrective).
     *
     * @param array<string, mixed> $post
     */
    private static function setActionStatus(QrqcBoard $board, array $post): bool
    {
        $id = (int) ($post['nonconformities_id'] ?? 0);
        $status = (string) ($post['status'] ?? '');
        $linked = countElementsInTable(
            QrqcTables::ACTIONS,
            [QrqcTables::BOARD_FK => (int) $board->getID(), 'nonconformities_id' => $id]
        ) > 0;
        $nc = new Nonconformity();
        if (!$linked || !array_key_exists($status, Nonconformity::getStatuses()) || !$nc->can($id, UPDATE)) {
            self::message(__('You cannot change this action.', 'grcmanager'), ERROR);

            return false;
        }

        return (bool) $nc->update(['id' => $id, 'status' => $status]);
    }

    /**
     * Vote anonyme de la semaine en cours : seule la note est gardée, sans compte ni heure. Plusieurs
     * personnes votent depuis le même écran d'atelier.
     *
     * @param array<string, mixed> $post
     */
    private static function voteMood(QrqcBoard $board, string $week, array $post): bool
    {
        global $DB;

        $score = Rules::mood($post['score'] ?? null);
        if ($score === 0 || $week !== Rules::week(null, self::today())) {
            self::message(__('Only the current week can receive votes.', 'grcmanager'), ERROR);

            return false;
        }
        $DB->insert(
            QrqcTables::MOODS,
            [QrqcTables::BOARD_FK => (int) $board->getID(), 'week' => $week, 'score' => $score]
        );
        self::message(__('Thank you, your vote is recorded without your name.', 'grcmanager'));

        return false;
    }

    /**
     * Réunion clôturée (semaine en cours) : date et heure, durée, animateur (la session), présents.
     *
     * @param array<string, mixed> $post
     */
    private static function closeMeeting(QrqcBoard $board, string $week, array $post): bool
    {
        global $DB;

        if ($week !== Rules::week(null, self::today())) {
            self::message(__('Only a meeting of the current week can be closed.', 'grcmanager'), ERROR);

            return false;
        }

        return (bool) $DB->insert(QrqcTables::MEETINGS, [
            QrqcTables::BOARD_FK => (int) $board->getID(),
            'week'               => $week,
            'meeting_date'       => self::now(),
            'duration_minutes'   => Rules::bounded($post['duration_minutes'] ?? 0, Rules::MAX_MEETING_MINUTES),
            'attendees'          => Rules::bounded($post['attendees'] ?? 0, Rules::MAX_ATTENDEES),
            'users_id'           => (int) Session::getLoginUserID(),
            'comment'            => trim((string) ($post['comment'] ?? '')),
        ]);
    }

    // ------------------------------------------------------------------
    // Compte rendu
    // ------------------------------------------------------------------

    /**
     * Compte rendu de la semaine (page autonome, imprimable ou enregistrable en PDF par le navigateur,
     * téléchargeable en HTML) : réunions, sécurité, objectifs, performance, actions, état d'esprit.
     * Aucune ressource extérieure.
     */
    public static function report(QrqcBoard $board, mixed $week): void
    {
        $week = Rules::week($week, self::today());
        $data = self::data($board, $week);
        $weekDays = Rules::days($week);
        $data['week_cells'] = [];
        foreach ($data['safety']['cells'] as $cell) {
            if (in_array($cell['date'], $weekDays, true)) {
                $data['week_cells'][] = $cell + ['day_label' => self::dayLabel($cell['date'])];
            }
        }
        $data['states'] = self::stateLabels();
        $data['generated'] = Html::convDateTime(self::now());
        $data['board_url'] = QrqcBoard::boardUrl((int) $board->getID(), $week);
        $data['lang'] = substr((string) ($_SESSION['glpilanguage'] ?? 'en_GB'), 0, 2);
        TemplateRenderer::getInstance()->display('@grcmanager/qrqc_report.html.twig', $data);
    }

    /** Le tableau ne suit plus la non-conformité ; elle reste dans son registre. */
    private static function unlinkAction(QrqcBoard $board, int $nonconformityId): bool
    {
        global $DB;

        return (bool) $DB->delete(
            QrqcTables::ACTIONS,
            [QrqcTables::BOARD_FK => (int) $board->getID(), 'nonconformities_id' => $nonconformityId]
        );
    }
}
