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

use GlpiPlugin\Grcmanager\Install\TrainingProgrammeTables;
use GlpiPlugin\Grcmanager\Services\Training\QuizRules;

/**
 * Issue #883 : tentatives de quiz des participants.
 *
 * Le tirage (graine et questions) est enregistré au début de la tentative : recharger la page
 * redonne les mêmes questions, dans le même ordre. À l'envoi, la note est calculée sur les
 * questions de la personne et reportée sur sa participation (statut réalisé, date, note et
 * résultat), comme si le formateur l'avait saisie. Une tentative échouée peut être reprise : un
 * nouveau tirage est fait. Seule la personne elle-même démarre et envoie ses tentatives.
 */
final class TrainingAttempt
{
    public const TABLE = TrainingProgrammeTables::ATTEMPTS;

    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_SUBMITTED = 'submitted';

    public const ERROR_NOT_YOURS = 'not_yours';
    public const ERROR_NO_QUIZ = 'no_quiz';
    public const ERROR_ALREADY_PASSED = 'already_passed';
    public const ERROR_NOT_IN_PROGRESS = 'not_in_progress';

    /**
     * Participation de la personne, avec la formation et la banque qui s'y appliquent.
     *
     * @return array{id: int, users_id: int, trainings_id: int, bank_id: int}|null
     */
    public static function participation(int $participationId): ?array
    {
        $participation = TrainingQuiz::getParticipation($participationId);
        if ($participation === null) {
            return null;
        }

        return [
            'id'           => $participation['id'],
            'users_id'     => $participation['users_id'],
            'trainings_id' => $participation['trainings_id'],
            'bank_id'      => TrainingQuestion::bankTrainingId($participation['trainings_id']),
        ];
    }

    /**
     * Dernière tentative d'une participation.
     *
     * @return array<string, mixed>|null
     */
    public static function latest(int $participationId): ?array
    {
        global $DB;

        $row = $DB->request([
            'FROM'  => self::TABLE,
            'WHERE' => ['participations_id' => $participationId],
            'ORDER' => 'id DESC',
            'LIMIT' => 1,
        ])->current();

        return $row === null ? null : $row;
    }

    /**
     * Démarre une tentative (ou reprend celle en cours). Renvoie l'identifiant de la tentative, ou
     * un code d'erreur.
     *
     * @return array{id: int, error: ?string}
     */
    public static function start(int $participationId, int $usersId, ?int $seed = null): array
    {
        global $DB;

        $participation = self::participation($participationId);
        if ($participation === null || $usersId <= 0 || $participation['users_id'] !== $usersId) {
            return ['id' => 0, 'error' => self::ERROR_NOT_YOURS];
        }
        $latest = self::latest($participationId);
        if ($latest !== null && $latest['status'] === self::STATUS_IN_PROGRESS) {
            return ['id' => (int) $latest['id'], 'error' => null];
        }
        if ($latest !== null && $latest['result'] === QuizRules::RESULT_PASSED) {
            return ['id' => 0, 'error' => self::ERROR_ALREADY_PASSED];
        }
        // Programme par cycles : le quiz se passe sur la session du cycle.
        if (TrainingCycle::hasCycles($participation['trainings_id'])) {
            return ['id' => 0, 'error' => self::ERROR_NO_QUIZ];
        }
        $settings = TrainingCycle::settings($participation['bank_id']);
        $seed ??= QuizRules::newSeed();
        $drawn = QuizRules::draw(
            TrainingQuestion::activeThemes($participation['bank_id']),
            $settings['questions_per_attempt'],
            $settings['draw_by_theme'],
            $seed
        );
        if ($drawn === []) {
            return ['id' => 0, 'error' => self::ERROR_NO_QUIZ];
        }
        $DB->insert(self::TABLE, [
            'participations_id' => $participationId,
            'users_id'          => $usersId,
            'seed'              => $seed,
            'questions'         => json_encode($drawn),
            'answers'           => '{}',
            'question_count'    => count($drawn),
            'status'            => self::STATUS_IN_PROGRESS,
            'date_start'        => date('Y-m-d H:i:s'),
        ]);

        return ['id' => (int) $DB->insertId(), 'error' => null];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function get(int $attemptId): ?array
    {
        global $DB;

        $row = $DB->request(['FROM' => self::TABLE, 'WHERE' => ['id' => $attemptId], 'LIMIT' => 1])->current();

        return $row === null ? null : $row;
    }

    /**
     * @param array<string, mixed> $attempt
     * @return list<int>
     */
    public static function drawnIds(array $attempt): array
    {
        $ids = json_decode((string) ($attempt['questions'] ?? '[]'), true);

        return is_array($ids) ? array_values(array_map('intval', $ids)) : [];
    }

    /**
     * Questions d'une tentative, dans l'ordre du tirage, réponses dans l'ordre propre à la
     * tentative (la bonne réponse n'est jamais transmise à l'écran).
     *
     * @param array<string, mixed> $attempt
     * @return list<array{id: int, theme: string, question: string, multiple: bool,
     *     choices: list<array{index: int, text: string}>}>
     */
    public static function questionsFor(array $attempt): array
    {
        $questions = TrainingQuestion::byIds(self::drawnIds($attempt));
        $shown = [];
        foreach (self::drawnIds($attempt) as $id) {
            if (!isset($questions[$id])) {
                continue;
            }
            $choices = [];
            foreach (QuizRules::choiceOrder(count($questions[$id]['choices']), (int) $attempt['seed'], $id) as $index) {
                $choices[] = ['index' => $index, 'text' => $questions[$id]['choices'][$index]];
            }
            $shown[] = [
                'id'       => $id,
                'theme'    => $questions[$id]['theme'],
                'question' => $questions[$id]['question'],
                // Issue #1384 : plusieurs bonnes réponses = cases à cocher (le nombre n'est pas dit).
                'multiple' => $questions[$id]['multiple'],
                'choices'  => $choices,
            ];
        }

        return $shown;
    }

    /**
     * Envoie les réponses : note calculée sur les questions de la tentative, reportée sur la
     * participation.
     *
     * @param array<int|string, mixed> $answers identifiant de question => index de la réponse choisie
     *     (liste d'index pour une question à plusieurs bonnes réponses, issue #1384)
     * @return array{error: ?string, correct: int, total: int, result: string}
     */
    public static function submit(int $attemptId, int $usersId, array $answers): array
    {
        global $DB;

        $attempt = self::get($attemptId);
        if ($attempt === null || $usersId <= 0 || (int) $attempt['users_id'] !== $usersId) {
            return ['error' => self::ERROR_NOT_YOURS, 'correct' => 0, 'total' => 0, 'result' => ''];
        }
        if ($attempt['status'] !== self::STATUS_IN_PROGRESS) {
            return ['error' => self::ERROR_NOT_IN_PROGRESS, 'correct' => 0, 'total' => 0, 'result' => ''];
        }
        $participation = self::participation((int) $attempt['participations_id']);
        if ($participation === null || $participation['users_id'] !== $usersId) {
            return ['error' => self::ERROR_NOT_YOURS, 'correct' => 0, 'total' => 0, 'result' => ''];
        }

        $questions = TrainingQuestion::byIds(self::drawnIds($attempt));
        $correct = [];
        $kept = [];
        foreach (self::drawnIds($attempt) as $id) {
            if (isset($questions[$id])) {
                $correct[$id] = $questions[$id]['correct_choices'];
                $given = QuizRules::givenIndexes($answers[$id] ?? ($answers[(string) $id] ?? null));
                if ($questions[$id]['multiple']) {
                    $kept[$id] = $given;
                } else {
                    $kept[$id] = count($given) === 1 ? $given[0] : null;
                }
            }
        }
        $total = count($correct);
        $good = QuizRules::grade($correct, $kept);

        $training = new Training();
        $training->getFromDB($participation['trainings_id']);
        $threshold = QuizRules::threshold((int) ($training->fields['pass_threshold'] ?? 0));
        $result = QuizRules::result($good, $total, $threshold);

        $DB->update(self::TABLE, [
            'answers'        => json_encode($kept),
            'correct_count'  => $good,
            'question_count' => $total,
            'status'         => self::STATUS_SUBMITTED,
            'result'         => $result,
            'date_submit'    => date('Y-m-d H:i:s'),
        ], ['id' => $attemptId]);

        $DB->update(TrainingQuiz::TABLE, [
            'completion_status' => 'completed',
            'completion_date'   => date('Y-m-d'),
            'assessment_result' => $result,
            'score'             => QuizRules::scaledScore($good, $total, (int) ($training->fields['max_score'] ?? 0)),
        ], ['id' => $participation['id']]);

        return ['error' => null, 'correct' => $good, 'total' => $total, 'result' => $result];
    }

    public static function countSubmitted(int $bankId): int
    {
        global $DB;

        if ($bankId <= 0) {
            return 0;
        }
        $trainingIds = [$bankId];
        foreach (Training::getSessions($bankId) as $session) {
            $trainingIds[] = $session['id'];
        }

        return (int) $DB->request([
            'COUNT'      => 'cpt',
            'FROM'       => self::TABLE . ' AS a',
            'INNER JOIN' => [
                TrainingQuiz::TABLE . ' AS links' => ['FKEY' => ['a' => 'participations_id', 'links' => 'id']],
            ],
            'WHERE'      => [
                'a.status'                             => self::STATUS_SUBMITTED,
                'links.plugin_grcmanager_trainings_id' => $trainingIds,
            ],
        ])->current()['cpt'];
    }

    /** Une participation supprimée emporte ses tentatives. */
    public static function purgeFor(int $participationId): void
    {
        global $DB;

        $DB->delete(self::TABLE, ['participations_id' => $participationId]);
    }

    public static function errorMessage(string $code): string
    {
        return match ($code) {
            self::ERROR_NO_QUIZ => __('This training has no quiz to take.', 'grcmanager'),
            self::ERROR_ALREADY_PASSED => __('You have already passed this quiz.', 'grcmanager'),
            self::ERROR_NOT_IN_PROGRESS => __('These answers have already been sent.', 'grcmanager'),
            default => __('This quiz is not yours.', 'grcmanager'),
        };
    }

    /** Issue #1956 : un quiz en ligne se passe-t-il sur cette formation ? */
    public static function hasQuiz(int $trainingId): bool
    {
        return TrainingQuestion::countActive(TrainingQuestion::bankTrainingId($trainingId)) > 0
            && !TrainingCycle::hasCycles($trainingId);
    }

    /**
     * Colonne « Quiz en ligne » et questions de la tentative en cours, pour « Mes formations ».
     *
     * @return array{state: string, participation_id: int, attempt_id: int, label: string,
     *     questions: list<array{id: int, theme: string, question: string,
     *     choices: list<array{index: int, text: string}>}>}
     */
    public static function myQuizState(int $participationId, int $trainingId): array
    {
        $state = [
            'state' => 'none', 'participation_id' => $participationId, 'attempt_id' => 0, 'label' => '',
            'questions' => [],
        ];
        if (!self::hasQuiz($trainingId)) {
            return $state;
        }
        $latest = self::latest($participationId);
        if ($latest === null) {
            $state['state'] = 'to_start';

            return $state;
        }
        if ($latest['status'] === self::STATUS_IN_PROGRESS) {
            $state['state'] = 'in_progress';
            $state['attempt_id'] = (int) $latest['id'];
            $state['questions'] = self::questionsFor($latest);

            return $state;
        }
        $state['state'] = $latest['result'] === QuizRules::RESULT_PASSED ? 'passed' : 'failed';
        $state['label'] = sprintf(
            '%d/%d (%d %%)',
            (int) $latest['correct_count'],
            (int) $latest['question_count'],
            QuizRules::percent((int) $latest['correct_count'], (int) $latest['question_count'])
        );

        return $state;
    }
}
