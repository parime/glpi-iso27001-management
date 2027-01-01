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

namespace GlpiPlugin\Grcmanager;

use CommonGLPI;
use Config;
use CronTask;
use GlpiPlugin\Grcmanager\Install\TrainingProgrammeTables;
use GlpiPlugin\Grcmanager\Services\Training\CycleRules;
use GlpiPlugin\Grcmanager\Services\Training\QuizRules;
use NotificationEvent;

/**
 * Issue #883 : programme de formation unique ou répété par cycle, et relances.
 *
 * Le programme est la formation principale : ses participants sont appelés à chaque cycle. Ouvrir
 * un cycle crée une session de la formation (titre « … - cycle N »), avec ces participants « en
 * attente » et une échéance : c'est la nouvelle obligation de chacun. Les sessions des cycles
 * précédents restent, avec leurs résultats : l'historique sert de preuve (clauses 7.2 et 7.3,
 * mesure A.6.3).
 *
 * Le premier cycle est ouvert à la main depuis l'onglet « Sessions » du programme. La tâche
 * automatique « trainingcycle », désactivée à l'installation, ouvre les cycles suivants d'un
 * programme répété à leur date et relance les participants qui n'ont pas fait le dernier cycle
 * (délai et nombre de relances du programme, ou réglages par défaut de l'onglet « Personnes et
 * politiques » de la configuration).
 */
class TrainingCycle extends CommonGLPI
{
    public const TABLE = TrainingProgrammeTables::CYCLES;
    public const CRON_NAME = 'trainingcycle';
    public const REMINDER_EVENT = 'training_cycle_reminder';

    public const CONFIG_CONTEXT = 'plugin:grcmanager';
    public const DEFAULT_DELAY_KEY = 'training_reminder_delay_days';
    public const DEFAULT_COUNT_KEY = 'training_reminder_count';

    public static function getTypeName($nb = 0)
    {
        return __('Training cycle', 'grcmanager');
    }

    /**
     * Réglages d'un programme (valeurs par défaut s'il n'en a pas).
     *
     * @return array{questions_per_attempt: int, draw_by_theme: bool, cycle_months: int,
     *     cycle_due_days: int, reminder_delay_days: int, reminder_count: int}
     */
    public static function settings(int $trainingId): array
    {
        global $DB;

        return self::settingsOf($trainingId > 0 ? $DB->request([
            'FROM'  => TrainingProgrammeTables::PROGRAMMES,
            'WHERE' => ['plugin_grcmanager_trainings_id' => $trainingId],
            'LIMIT' => 1,
        ])->current() : null);
    }

    /**
     * @param array<string, mixed>|null $row ligne des réglages d'un programme
     * @return array{questions_per_attempt: int, draw_by_theme: bool, cycle_months: int, cycle_due_days: int,
     *     reminder_delay_days: int, reminder_count: int}
     */
    private static function settingsOf(?array $row): array
    {
        return [
            'questions_per_attempt' => QuizRules::questionCount($row['questions_per_attempt'] ?? null),
            'draw_by_theme'         => !empty($row['draw_by_theme']),
            'cycle_months'          => CycleRules::cycleMonths($row['cycle_months'] ?? 0),
            'cycle_due_days'        => CycleRules::dueDays($row['cycle_due_days'] ?? null),
            'reminder_delay_days'   => (int) ($row['reminder_delay_days'] ?? CycleRules::USE_DEFAULT),
            'reminder_count'        => (int) ($row['reminder_count'] ?? CycleRules::USE_DEFAULT),
        ];
    }

    /**
     * Enregistre une partie des réglages d'un programme (crée la ligne au besoin).
     *
     * @param array<string, int> $fields
     */
    public static function saveSettings(int $trainingId, array $fields): void
    {
        global $DB;

        if ($trainingId <= 0 || $fields === []) {
            return;
        }
        $fields['date_mod'] = date('Y-m-d H:i:s');
        $where = ['plugin_grcmanager_trainings_id' => $trainingId];
        if (countElementsInTable(TrainingProgrammeTables::PROGRAMMES, $where) > 0) {
            $DB->update(TrainingProgrammeTables::PROGRAMMES, $fields, $where);
        } else {
            $DB->insert(TrainingProgrammeTables::PROGRAMMES, $fields + $where);
        }
    }

    /**
     * Réglages du cycle et des relances envoyés depuis l'onglet « Sessions ».
     *
     * @param array<string, mixed> $input
     */
    public static function saveCycleSettings(int $trainingId, array $input): void
    {
        self::saveSettings($trainingId, [
            'cycle_months'        => CycleRules::cycleMonths($input['cycle_months'] ?? 0),
            'cycle_due_days'      => CycleRules::dueDays($input['cycle_due_days'] ?? null),
            'reminder_delay_days' => CycleRules::overrideValue(
                $input['reminder_delay_days'] ?? null,
                static fn (mixed $v): int => CycleRules::reminderDelay($v)
            ),
            'reminder_count'      => CycleRules::overrideValue(
                $input['reminder_count'] ?? null,
                static fn (mixed $v): int => CycleRules::reminderCount($v)
            ),
        ]);
    }

    /**
     * Relances par défaut (réglages du plugin).
     *
     * @return array{delay: int, count: int}
     */
    public static function defaultReminders(): array
    {
        $values = Config::getConfigurationValues(
            self::CONFIG_CONTEXT,
            [self::DEFAULT_DELAY_KEY, self::DEFAULT_COUNT_KEY]
        );

        return [
            'delay' => CycleRules::reminderDelay($values[self::DEFAULT_DELAY_KEY] ?? null),
            'count' => CycleRules::reminderCount($values[self::DEFAULT_COUNT_KEY] ?? null),
        ];
    }

    /** @param array<string, mixed> $input */
    public static function saveDefaultReminders(array $input): void
    {
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [
            self::DEFAULT_DELAY_KEY => CycleRules::reminderDelay($input['training_reminder_delay_days'] ?? null),
            self::DEFAULT_COUNT_KEY => CycleRules::reminderCount($input['training_reminder_count'] ?? null),
        ]);
    }

    /**
     * Relances appliquées à un programme.
     *
     * @return array{delay: int, count: int}
     */
    public static function effectiveReminders(int $trainingId): array
    {
        $settings = self::settings($trainingId);
        $defaults = self::defaultReminders();

        return [
            'delay' => CycleRules::effective($settings['reminder_delay_days'], $defaults['delay']),
            'count' => CycleRules::effective($settings['reminder_count'], $defaults['count']),
        ];
    }

    /**
     * Cycles d'un programme, du plus récent au plus ancien.
     *
     * @return list<array<string, mixed>>
     */
    public static function cycles(int $programmeId): array
    {
        global $DB;

        $cycles = [];
        foreach (
            $DB->request([
                'FROM'  => self::TABLE,
                'WHERE' => ['plugin_grcmanager_trainings_id' => $programmeId],
                'ORDER' => 'cycle_number DESC',
            ]) as $row
        ) {
            $cycles[] = $row;
        }

        return $cycles;
    }

    /**
     * Le programme a-t-il des cycles ? Ses participants passent alors le quiz sur la session de
     * chaque cycle, pas sur la fiche du programme.
     */
    public static function hasCycles(int $programmeId): bool
    {
        return $programmeId > 0
            && countElementsInTable(self::TABLE, ['plugin_grcmanager_trainings_id' => $programmeId]) > 0;
    }

    /**
     * Issue #1956 : programme répété, ou qui a déjà des cycles. Ce qui est à faire est alors la
     * session de chaque cycle, pas la fiche du programme.
     */
    public static function runsByCycle(int $programmeId): bool
    {
        return self::hasCycles($programmeId) || self::settings($programmeId)['cycle_months'] > 0;
    }

    /** @return array<string, mixed>|null */
    public static function forSession(int $sessionId): ?array
    {
        global $DB;

        if ($sessionId <= 0) {
            return null;
        }
        $row = $DB->request(['FROM' => self::TABLE, 'WHERE' => ['sessions_id' => $sessionId], 'LIMIT' => 1])->current();

        return $row === null ? null : $row;
    }

    /** Début du prochain cycle d'un programme, null si c'est un programme unique déjà lancé. */
    public static function nextStart(int $programmeId, ?string $today = null): ?string
    {
        $cycles = self::cycles($programmeId);
        $last = $cycles[0]['date_start'] ?? null;

        return CycleRules::nextStart(
            $last !== null ? (string) $last : null,
            self::settings($programmeId)['cycle_months'],
            $today ?? date('Y-m-d')
        );
    }

    /**
     * Ouvre un cycle : session de la formation avec les participants du programme, en attente, et
     * l'échéance du cycle. Renvoie l'identifiant de la session, 0 si le programme n'existe pas.
     */
    public static function open(int $programmeId, int $usersId, ?string $start = null): int
    {
        global $DB;

        $programme = new Training();
        if (
            $programmeId <= 0 || !$programme->getFromDB($programmeId)
            || (int) $programme->fields['plugin_grcmanager_trainings_id'] > 0
        ) {
            return 0;
        }
        $start ??= date('Y-m-d');
        $cycles = self::cycles($programmeId);
        $number = (int) ($cycles[0]['cycle_number'] ?? 0) + 1;
        $settings = self::settings($programmeId);

        $session = new Training();
        $copied = [];
        foreach (
            [
                'format', 'target_audience', 'is_mandatory', 'renewal_period_months', 'max_score', 'pass_threshold',
                'description', 'users_id_trainer', 'location', 'entities_id', 'is_recursive',
            ] as $field
        ) {
            if (array_key_exists($field, $programme->fields)) {
                $copied[$field] = $programme->fields[$field];
            }
        }
        // Issue #1956 : le message d'inscription donne l'échéance, enregistrée plus bas.
        $session->holdEnrolmentNotice();
        $sessionId = (int) $session->add($copied + [
            'title'                          => sprintf(
                __('%1$s - cycle %2$d', 'grcmanager'),
                $programme->fields['title'],
                $number
            ),
            'plugin_grcmanager_trainings_id' => $programmeId,
            'date_delivered'                 => null,
            'participants'                   => Training::getParticipantIds($programmeId),
        ]);
        if ($sessionId <= 0) {
            return 0;
        }
        $DB->insert(self::TABLE, [
            'plugin_grcmanager_trainings_id' => $programmeId,
            'sessions_id'                    => $sessionId,
            'cycle_number'                   => $number,
            'date_start'                     => $start,
            'date_due'                       => CycleRules::dueDate($start, $settings['cycle_due_days']),
            'reminders_sent'                 => 0,
            'users_id'                       => $usersId,
            'date_creation'                  => date('Y-m-d H:i:s'),
        ]);
        $session->notifyNewParticipants();

        return $sessionId;
    }

    /**
     * Parmi des sessions, celles dont un inscrit n'a pas terminé (même lecture que pendingUserIds(), en une
     * requête).
     *
     * @param array<int|string> $sessionIds
     * @return array<int, true>
     */
    private static function sessionsWithPending(array $sessionIds): array
    {
        global $DB;

        $links = Training::PARTICIPANTS_TABLE;
        $pending = [];
        foreach (
            $sessionIds === [] ? [] : $DB->request([
                'SELECT'     => ["$links.plugin_grcmanager_trainings_id"],
                'DISTINCT'   => true,
                'FROM'       => $links,
                'INNER JOIN' => ['glpi_users' => ['ON' => [$links => 'users_id', 'glpi_users' => 'id']]],
                'WHERE'      => [
                    "$links.plugin_grcmanager_trainings_id" => array_values($sessionIds),
                    "$links.completion_status"              => 'pending',
                ],
            ]) as $row
        ) {
            $pending[(int) $row['plugin_grcmanager_trainings_id']] = true;
        }

        return $pending;
    }

    /**
     * Participants de la session d'un cycle qui n'ont pas encore fait leur formation.
     *
     * @return list<int>
     */
    public static function pendingUserIds(int $sessionId): array
    {
        $ids = [];
        foreach (Training::getParticipants($sessionId) as $participant) {
            if ($participant['completion_status'] === 'pending') {
                $ids[] = $participant['users_id'];
            }
        }

        return $ids;
    }

    /**
     * Historique des cycles pour l'onglet « Sessions » du programme.
     *
     * @return list<array<string, mixed>>
     */
    public static function history(int $programmeId): array
    {
        $rows = [];
        foreach (self::cycles($programmeId) as $cycle) {
            $session = new Training();
            $exists = $session->getFromDB((int) $cycle['sessions_id']);
            $participants = $exists ? Training::getParticipants($session->getID()) : [];
            $done = count(array_filter(
                $participants,
                static fn (array $p): bool => $p['completion_status'] !== 'pending'
            ));
            $rows[] = [
                'number'       => (int) $cycle['cycle_number'],
                'start'        => \Html::convDate($cycle['date_start']),
                'due'          => \Html::convDate($cycle['date_due']),
                'is_late'      => $cycle['date_due'] !== null && $cycle['date_due'] < date('Y-m-d')
                    && $done < count($participants),
                'title'        => $exists ? (string) $session->fields['title'] : '',
                'url'          => $exists ? Training::getFormURLWithID($session->getID()) : '',
                'done'         => $done,
                'total'        => count($participants),
                // Issue #1426 : taux masqué sous le seuil minimal de répondants.
                'rate'         => TrainingResultsPrivacy::rate(array_column($participants, 'assessment_result')),
                'reminders'    => (int) $cycle['reminders_sent'],
                'by_task'      => (int) $cycle['users_id'] === 0,
            ];
        }

        return $rows;
    }

    /**
     * Données du programme pour l'onglet « Sessions ».
     *
     * @return array<string, mixed>
     */
    public static function tabData(Training $programme): array
    {
        global $CFG_GLPI;

        $id = $programme->getID();
        $settings = self::settings($id);
        $defaults = self::defaultReminders();
        $cron = new CronTask();
        $cronActive = $cron->getFromDBbyName(self::class, self::CRON_NAME)
            && (int) $cron->fields['state'] !== CronTask::STATE_DISABLE;

        return [
            'training_id'      => $id,
            'settings'         => $settings,
            'defaults'         => $defaults,
            'reminders'        => self::effectiveReminders($id),
            'history'          => self::history($id),
            'next_start'       => ($next = self::nextStart($id)) !== null ? \Html::convDate($next) : '',
            'roster_count'     => count(Training::getParticipantIds($id)),
            'cron_active'      => $cronActive,
            'task_label'       => self::cronInfo(self::CRON_NAME)['description'] ?? '',
            'can_edit'         => $programme->can($id, UPDATE) && Training::canCreate(),
            'action'           => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/trainingcycle.form.php',
            'max_cycle_months' => CycleRules::MAX_CYCLE_MONTHS,
            'max_due_days'     => CycleRules::MAX_DUE_DAYS,
            'max_delay'        => CycleRules::MAX_REMINDER_DELAY,
            'max_count'        => CycleRules::MAX_REMINDER_COUNT,
        ];
    }

    /** Une session supprimée définitivement garde sa ligne d'historique, un programme emporte tout. */
    public static function purgeProgramme(int $trainingId): void
    {
        global $DB;

        $DB->delete(self::TABLE, ['plugin_grcmanager_trainings_id' => $trainingId]);
        $DB->delete(TrainingProgrammeTables::PROGRAMMES, ['plugin_grcmanager_trainings_id' => $trainingId]);
    }

    /** @param string $name */
    public static function cronInfo($name): array
    {
        return $name === self::CRON_NAME
            ? ['description' => __(
                'Training programmes: opens the next cycles and reminds the participants who have not done them',
                'grcmanager'
            )]
            : [];
    }

    /**
     * Tâche « trainingcycle » (désactivée à l'installation) : ouvre le cycle suivant des programmes
     * répétés arrivés à échéance, puis relance les participants du dernier cycle de chaque programme
     * qui ne l'ont pas fait.
     */
    public static function cronTrainingcycle(CronTask $task): int
    {
        $result = self::runDaily(date('Y-m-d'));
        $task->addVolume($result['opened'] + $result['reminded']);
        $task->log(sprintf(
            __('%1$d cycle(s) opened, %2$d reminder(s) sent.', 'grcmanager'),
            $result['opened'],
            $result['reminded']
        ));

        return $result['opened'] + $result['reminded'] > 0 ? 1 : 0;
    }

    /**
     * @param list<int>|null $only programmes à traiter (tous si null)
     * @return array{opened: int, reminded: int}
     */
    public static function runDaily(string $today, ?array $only = null): array
    {
        global $DB;

        $opened = 0;
        $reminded = 0;
        $programmes = [];
        foreach (
            $DB->request([
                'FROM'  => TrainingProgrammeTables::PROGRAMMES,
                'WHERE' => ['cycle_months' => ['>', 0]],
            ]) as $row
        ) {
            if ($only === null || in_array((int) $row['plugin_grcmanager_trainings_id'], $only, true)) {
                $programmes[(int) $row['plugin_grcmanager_trainings_id']] = $row;
            }
        }
        // Issue #2042 : cycles de tous les programmes lus ensemble.
        $cycles = LinkedItems::rowsBy(
            self::TABLE,
            'plugin_grcmanager_trainings_id',
            array_keys($programmes),
            [],
            ['cycle_number DESC']
        );
        foreach ($programmes as $programmeId => $row) {
            $last = $cycles[$programmeId][0]['date_start'] ?? null;
            $months = self::settingsOf($row)['cycle_months'];
            if (CycleRules::isNextCycleDue($last !== null ? (string) $last : null, $months, $today)) {
                $start = (string) CycleRules::nextStart((string) $last, $months, $today);
                if (self::open($programmeId, 0, $start) > 0) {
                    $opened++;
                }
            }
        }

        // Relances : dernier cycle de chaque programme qui en a un.
        $latest = [];
        foreach ($DB->request(['FROM' => self::TABLE, 'ORDER' => 'cycle_number ASC']) as $row) {
            if ($only === null || in_array((int) $row['plugin_grcmanager_trainings_id'], $only, true)) {
                $latest[(int) $row['plugin_grcmanager_trainings_id']] = $row;
            }
        }
        // Issue #2042 : réglages, sessions et inscrits en attente lus ensemble.
        $defaults = self::defaultReminders();
        $settings = LinkedItems::rowsBy(
            TrainingProgrammeTables::PROGRAMMES,
            'plugin_grcmanager_trainings_id',
            array_keys($latest)
        );
        $latest = array_filter(
            $latest,
            static function (array $cycle) use ($defaults, $settings, $today): bool {
                $own = self::settingsOf($settings[(int) $cycle['plugin_grcmanager_trainings_id']][0] ?? null);

                return CycleRules::isReminderDue(
                    (string) $cycle['date_start'],
                    CycleRules::effective($own['reminder_delay_days'], $defaults['delay']),
                    CycleRules::effective($own['reminder_count'], $defaults['count']),
                    (int) $cycle['reminders_sent'],
                    $today
                );
            }
        );
        $pending = self::sessionsWithPending(array_column($latest, 'sessions_id'));
        $sessions = (new LinkedItems())->load(Training::class, array_keys($pending));
        foreach ($latest as $cycle) {
            $sessionId = (int) $cycle['sessions_id'];
            $session = isset($pending[$sessionId]) ? $sessions->get(Training::class, $sessionId) : null;
            if ($session === null) {
                continue;
            }
            NotificationEvent::raiseEvent(self::REMINDER_EVENT, $session);
            $DB->update(self::TABLE, [
                'reminders_sent'     => (int) $cycle['reminders_sent'] + 1,
                'date_last_reminder' => $today,
            ], ['id' => (int) $cycle['id']]);
            $reminded++;
        }

        return ['opened' => $opened, 'reminded' => $reminded];
    }
}
