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

use Dropdown;
use GlpiPlugin\Grcmanager\Services\Export\Csv;
use Html;
use GlpiPlugin\Grcmanager\Services\Training\QuestionStatsRules;
use GlpiPlugin\Grcmanager\Services\Training\QuizRules;
use GlpiPlugin\Grcmanager\Services\Training\ResultsPrivacy;

/**
 * Issue #1384 : statistiques par question de la banque d'une formation (page « Statistiques par
 * question », ouverte depuis l'onglet « Banque de questions »).
 *
 * Portée : la formation principale et ses sessions (cycles compris) des entités de la session.
 * Filtres : période d'envoi, entité, session ou cycle. Seuls des taux agrégés sont produits : ni
 * nom, ni réponse d'une personne (les résultats nominatifs restent sur l'onglet des participants).
 */
final class TrainingQuestionStats
{
    /**
     * Formation principale et sessions visibles : la portée des statistiques.
     *
     * @return array<int, array{id: int, title: string, date: string, entities_id: int}>
     */
    public static function scope(int $bankId): array
    {
        global $DB;

        if ($bankId <= 0) {
            return [];
        }
        $table = Training::getTable();
        $where = ['OR' => ['id' => $bankId, 'plugin_grcmanager_trainings_id' => $bankId]];
        if ((new Training())->maybeDeleted()) {
            $where['is_deleted'] = 0;
        }
        $scope = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'title', 'date_delivered', 'entities_id'],
                'FROM'   => $table,
                'WHERE'  => array_merge($where, EntityPerimeter::criteria($table)),
                'ORDER'  => ['date_delivered', 'id'],
            ]) as $row
        ) {
            $scope[(int) $row['id']] = [
                'id'          => (int) $row['id'],
                'title'       => (string) $row['title'],
                'date'        => $row['date_delivered'] ? Html::convDate((string) $row['date_delivered']) : '',
                'entities_id' => (int) $row['entities_id'],
            ];
        }

        return $scope;
    }

    /**
     * Filtres de la page, contrôlés : dates valables, entité et session prises dans la portée.
     *
     * @param array<string, mixed> $input
     * @param array<int, array{id: int, title: string, date: string, entities_id: int}> $scope
     * @return array{date_from: string, date_to: string, entities_id: int, sessions_id: int}
     */
    public static function filters(array $input, array $scope): array
    {
        $entityId = (int) ($input['entities_id'] ?? -1);
        $sessionId = (int) ($input['sessions_id'] ?? 0);

        return [
            'date_from'   => QuestionStatsRules::filterDate($input['date_from'] ?? ''),
            'date_to'     => QuestionStatsRules::filterDate($input['date_to'] ?? ''),
            'entities_id' => in_array($entityId, array_column($scope, 'entities_id'), true) ? $entityId : -1,
            'sessions_id' => isset($scope[$sessionId]) ? $sessionId : 0,
        ];
    }

    /**
     * Tentatives envoyées de la portée, filtrées : seulement les questions tirées et les réponses.
     *
     * @param array<int, array{id: int, title: string, date: string, entities_id: int}> $scope
     * @param array{date_from: string, date_to: string, entities_id: int, sessions_id: int} $filters
     * @return list<array{questions: mixed, answers: mixed, participations_id: int}>
     */
    public static function attempts(array $scope, array $filters): array
    {
        global $DB;

        $trainingIds = [];
        foreach ($scope as $id => $training) {
            if ($filters['sessions_id'] > 0 && $id !== $filters['sessions_id']) {
                continue;
            }
            if ($filters['entities_id'] >= 0 && $training['entities_id'] !== $filters['entities_id']) {
                continue;
            }
            $trainingIds[] = $id;
        }
        if ($trainingIds === []) {
            return [];
        }
        $where = [
            'a.status'                             => TrainingAttempt::STATUS_SUBMITTED,
            'links.plugin_grcmanager_trainings_id' => $trainingIds,
        ];
        if ($filters['date_from'] !== '') {
            $where[] = ['a.date_submit' => ['>=', $filters['date_from'] . ' 00:00:00']];
        }
        if ($filters['date_to'] !== '') {
            $where[] = ['a.date_submit' => ['<=', $filters['date_to'] . ' 23:59:59']];
        }
        $attempts = [];
        foreach (
            $DB->request([
                'SELECT'     => ['a.questions', 'a.answers', 'a.participations_id'],
                'FROM'       => TrainingAttempt::TABLE . ' AS a',
                'INNER JOIN' => [
                    TrainingQuiz::TABLE . ' AS links' => ['FKEY' => ['a' => 'participations_id', 'links' => 'id']],
                ],
                'WHERE'      => $where,
            ]) as $row
        ) {
            $attempts[] = [
                'questions'         => $row['questions'],
                'answers'           => $row['answers'],
                'participations_id' => (int) $row['participations_id'],
            ];
        }

        return $attempts;
    }

    /**
     * Statistiques des questions de la banque (inactives comprises), dans l'ordre de la banque.
     *
     * Issue #1426 : sous le seuil minimal de répondants (personnes distinctes ayant envoyé un quiz),
     * toutes les statistiques sont masquées ; au-dessus, une question posée à moins de personnes
     * que le seuil l'est aussi.
     *
     * @param array{date_from: string, date_to: string, entities_id: int, sessions_id: int} $filters
     * @param ?int $minRespondents seuil, celui de la configuration si null
     * @return array{questions: list<array<string, mixed>>, attempts: int, respondents: int,
     *     masked: bool, min_respondents: int, never_asked: int, weak: ?int}
     */
    public static function report(int $bankId, array $filters, ?int $minRespondents = null): array
    {
        $minRespondents ??= TrainingResultsPrivacy::minRespondents();
        $questions = TrainingQuestion::questions($bankId);
        $attempts = self::attempts(self::scope($bankId), $filters);
        $respondents = count(array_unique(array_column($attempts, 'participations_id')));
        $masked = ResultsPrivacy::isMasked($respondents, $minRespondents);
        $byId = [];
        foreach ($questions as $question) {
            $byId[$question['id']] = $question;
        }
        $stats = QuestionStatsRules::compute($byId, $attempts);
        $rows = [];
        $never = 0;
        $weak = 0;
        foreach ($questions as $question) {
            $stat = $stats[$question['id']];
            $wrong = [];
            foreach ($stat['wrong'] as $entry) {
                $wrong[] = [
                    'text'    => $question['choices'][$entry['index']] ?? '',
                    'count'   => $entry['count'],
                    'percent' => QuizRules::percent($entry['count'], $stat['asked']),
                ];
            }
            $row = $question + [
                'asked'      => $stat['asked'],
                'right'      => $stat['right'],
                'unanswered' => $stat['unanswered'],
                'rate'       => $stat['rate'],
                'level'      => $stat['level'],
                'wrong'      => $wrong,
                'masked'     => false,
            ];
            if ($masked || ResultsPrivacy::isMasked($stat['asked'], $minRespondents)) {
                $row = ResultsPrivacy::maskQuestion($row);
            }
            $never += $stat['asked'] === 0 ? 1 : 0;
            $weak += $row['level'] === QuestionStatsRules::LEVEL_WEAK ? 1 : 0;
            $rows[] = $row;
        }

        return [
            'questions'       => $rows,
            'attempts'        => count($attempts),
            'respondents'     => $respondents,
            'masked'          => $masked,
            'min_respondents' => $minRespondents,
            'never_asked'     => $never,
            'weak'            => $masked ? null : $weak,
        ];
    }

    /**
     * Lignes de l'export CSV (en-tête compris), cellules neutralisées contre les formules.
     *
     * @param array{questions: list<array<string, mixed>>, attempts: int, never_asked: int, weak: ?int} $report
     * @return list<list<string>>
     */
    public static function csvRows(array $report): array
    {
        $lines = [[
            __('Theme', 'grcmanager'),
            __('Question', 'grcmanager'),
            __('Status'),
            __('Right answers', 'grcmanager'),
            __('Times asked', 'grcmanager'),
            __('Answered right', 'grcmanager'),
            __('No answer', 'grcmanager'),
            __('Success rate (percent)', 'grcmanager'),
            __('Most chosen wrong answers', 'grcmanager'),
        ]];
        foreach ($report['questions'] as $row) {
            $right = [];
            foreach ($row['correct_choices'] as $index) {
                $right[] = $row['choices'][$index] ?? '';
            }
            $wrong = [];
            foreach ($row['wrong'] as $entry) {
                $wrong[] = sprintf('%s (%d)', $entry['text'], $entry['count']);
            }
            $lines[] = Csv::neutralizeRow([
                $row['theme'],
                $row['question'],
                $row['is_active'] ? __('Active') : __('Inactive'),
                implode(' | ', $right),
                (string) $row['asked'],
                // Issue #1426 : statistique masquée sous le seuil minimal de répondants.
                $row['masked'] ? TrainingResultsPrivacy::maskedMessage() : (string) $row['right'],
                $row['masked'] ? '' : (string) $row['unanswered'],
                $row['masked'] ? TrainingResultsPrivacy::maskedMessage()
                    : ($row['rate'] === null ? '' : (string) $row['rate']),
                implode(' | ', $wrong),
            ]);
        }

        return $lines;
    }

    /**
     * Entités de la portée, pour le filtre.
     *
     * @param array<int, array{id: int, title: string, date: string, entities_id: int}> $scope
     * @return array<int, string>
     */
    public static function entityOptions(array $scope): array
    {
        $options = [];
        foreach (array_unique(array_column($scope, 'entities_id')) as $entityId) {
            $options[(int) $entityId] = Dropdown::getDropdownName('glpi_entities', (int) $entityId);
        }
        asort($options);

        return $options;
    }
}
