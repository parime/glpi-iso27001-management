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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\Services\Training\QuestionStatsRules;
use GlpiPlugin\Grcmanager\Services\Training\QuizRules;
use GlpiPlugin\Grcmanager\Training;
use GlpiPlugin\Grcmanager\TrainingAttempt;
use GlpiPlugin\Grcmanager\TrainingCycle;
use GlpiPlugin\Grcmanager\TrainingQuestion;
use GlpiPlugin\Grcmanager\TrainingQuestionStats;
use GlpiPlugin\Grcmanager\TrainingQuiz;
use User;

/**
 * Issue #1384 : questions à plusieurs bonnes réponses (toutes les bonnes et aucune mauvaise) et
 * statistiques par question, sur des données fictives. Indépendant de la langue : seuls les
 * nombres, codes et valeurs enregistrées sont comparés.
 */
final class TrainingQuestionStatsTest extends GrcmanagerIntegrationTestCase
{
    private function user(string $name): int
    {
        $id = (int) (new User())->add(['name' => $name . '-' . mt_rand(100000, 999999)]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** @return array<string, int> identifiants des questions par texte */
    private function questionIds(int $bankId): array
    {
        $ids = [];
        foreach (TrainingQuestion::questions($bankId) as $question) {
            $ids[$question['question']] = $question['id'];
        }

        return $ids;
    }

    public function testSeveralRightAnswersAreSavedAndGraded(): void
    {
        $alice = $this->user('formee-a-1384');
        $trainingId = (int) (new Training())->add([
            'title' => 'Sensibilisation fictive 1384', 'participants' => [$alice],
        ]);
        $this->assertGreaterThan(0, $trainingId);

        $this->assertSame(QuizRules::ERROR_CORRECT_CHOICE, TrainingQuestion::save($trainingId, 0, [
            'question' => 'Q', 'choices' => "A\nB", 'correct' => '1, 3',
        ]));
        $this->assertNull(TrainingQuestion::save($trainingId, 0, [
            'question' => 'Multiple fictive', 'choices' => "Bonne 1\nMauvaise\nBonne 2", 'correct' => '3, 1',
        ]));
        $question = TrainingQuestion::questions($trainingId)[0];
        $this->assertSame([0, 2], $question['correct_choices']);
        $this->assertTrue($question['multiple']);
        $this->assertSame(0, $question['correct_choice']);

        // Question écrite avant l'issue (colonne vide) : son unique bonne réponse.
        global $DB;
        $DB->update(
            TrainingQuestion::TABLE,
            ['correct_choices' => null, 'correct_choice' => 1],
            ['id' => $question['id']]
        );
        $legacy = TrainingQuestion::byIds([$question['id']])[$question['id']];
        $this->assertSame([1], $legacy['correct_choices']);
        $this->assertFalse($legacy['multiple']);
        $this->assertNull(TrainingQuestion::save($trainingId, $question['id'], [
            'question' => 'Multiple fictive', 'choices' => "Bonne 1\nMauvaise\nBonne 2", 'correct' => '1,3',
            'is_active' => 1,
        ]));

        TrainingCycle::saveSettings($trainingId, ['questions_per_attempt' => 1]);
        $participation = TrainingQuiz::getParticipationId($trainingId, $alice);
        $attempt = TrainingAttempt::start($participation, $alice, 1384);
        $shown = TrainingAttempt::questionsFor((array) TrainingAttempt::get($attempt['id']));
        $this->assertTrue($shown[0]['multiple']);
        $this->assertArrayNotHasKey('correct_choices', $shown[0]);

        // Une seule des deux bonnes réponses : question ratée.
        $result = TrainingAttempt::submit($attempt['id'], $alice, [$question['id'] => ['0']]);
        $this->assertSame(0, $result['correct']);
        $retry = TrainingAttempt::start($participation, $alice, 1385);
        $result = TrainingAttempt::submit($retry['id'], $alice, [$question['id'] => ['2', '0']]);
        $this->assertSame(['error' => null, 'correct' => 1, 'total' => 1, 'result' => 'passed'], $result);
    }

    public function testStatisticsPerQuestion(): void
    {
        $alice = $this->user('formee-b-1384');
        $bob = $this->user('formee-c-1384');
        $trainingId = (int) (new Training())->add([
            'title' => 'Statistiques fictives 1384', 'participants' => [$alice, $bob],
        ]);
        $this->assertNull(TrainingQuestion::save($trainingId, 0, [
            'theme' => 'Phishing', 'question' => 'Simple fictive', 'choices' => "Signaler\nCliquer", 'correct' => '1',
        ]));
        $this->assertNull(TrainingQuestion::save($trainingId, 0, [
            'question' => 'Multiple fictive', 'choices' => "Bonne 1\nMauvaise\nBonne 2", 'correct' => '1, 3',
        ]));
        $this->assertNull(TrainingQuestion::save($trainingId, 0, [
            'question' => 'Jamais posee fictive', 'choices' => "A\nB", 'correct' => '1',
        ]));
        $ids = $this->questionIds($trainingId);
        $this->assertNull(TrainingQuestion::save($trainingId, $ids['Jamais posee fictive'], [
            'question' => 'Jamais posee fictive', 'choices' => "A\nB", 'correct' => '1',
        ]));
        TrainingCycle::saveSettings($trainingId, ['questions_per_attempt' => 2]);

        $answers = [
            $alice => [$ids['Simple fictive'] => 0, $ids['Multiple fictive'] => [0, 2]],
            $bob   => [$ids['Simple fictive'] => 0, $ids['Multiple fictive'] => [0, 1]],
        ];
        foreach ($answers as $usersId => $given) {
            $attempt = TrainingAttempt::start(TrainingQuiz::getParticipationId($trainingId, $usersId), $usersId, 7);
            $this->assertNull(TrainingAttempt::submit($attempt['id'], $usersId, $given)['error']);
        }

        $scope = TrainingQuestionStats::scope($trainingId);
        $this->assertArrayHasKey($trainingId, $scope);
        $report = TrainingQuestionStats::report($trainingId, TrainingQuestionStats::filters([], $scope), 1);
        $this->assertSame(2, $report['attempts']);
        $this->assertSame(2, $report['respondents']);
        $this->assertFalse($report['masked']);
        $this->assertSame(1, $report['never_asked']);
        $rows = [];
        foreach ($report['questions'] as $row) {
            $rows[$row['question']] = $row;
        }
        $this->assertSame(100, $rows['Simple fictive']['rate']);
        $this->assertSame(50, $rows['Multiple fictive']['rate']);
        $this->assertSame('Mauvaise', $rows['Multiple fictive']['wrong'][0]['text']);
        $this->assertSame(1, $rows['Multiple fictive']['wrong'][0]['count']);
        $this->assertSame(QuestionStatsRules::LEVEL_NEVER, $rows['Jamais posee fictive']['level']);
        // Rien de nominatif dans le rapport.
        $this->assertArrayNotHasKey('users_id', $rows['Simple fictive']);

        // Période sans envoi, et filtres invalides ramenés à « tout ».
        $past = TrainingQuestionStats::filters(['date_to' => '2000-01-01'], $scope);
        $this->assertSame(0, TrainingQuestionStats::report($trainingId, $past)['attempts']);
        $odd = TrainingQuestionStats::filters(['sessions_id' => 999999, 'entities_id' => 999999], $scope);
        $this->assertSame(['date_from' => '', 'date_to' => '', 'entities_id' => -1, 'sessions_id' => 0], $odd);

        $csv = TrainingQuestionStats::csvRows($report);
        $this->assertCount(4, $csv);
        $this->assertCount(9, $csv[0]);

        // Issue #1426 : 2 répondants sous le seuil de 3 : tout est masqué, page et CSV.
        $hidden = TrainingQuestionStats::report($trainingId, TrainingQuestionStats::filters([], $scope), 3);
        $this->assertTrue($hidden['masked']);
        $this->assertNull($hidden['weak']);
        foreach ($hidden['questions'] as $row) {
            $this->assertTrue($row['masked']);
            $this->assertNull($row['rate']);
            $this->assertSame([], $row['wrong']);
        }
        $hiddenCsv = TrainingQuestionStats::csvRows($hidden);
        $this->assertSame('2', $hiddenCsv[1][4]);
        $this->assertNotSame('100', $hiddenCsv[1][7]);
        $this->assertNotSame('', $hiddenCsv[1][7]);

        // Une question jamais posée n'a rien à masquer : elle reste « jamais posée ».
        $levels = array_column(
            TrainingQuestionStats::report($trainingId, TrainingQuestionStats::filters([], $scope), 2)['questions'],
            'level',
            'question'
        );
        $this->assertSame(QuestionStatsRules::LEVEL_NEVER, $levels['Jamais posee fictive']);
        $this->assertSame(QuestionStatsRules::LEVEL_GOOD, $levels['Simple fictive']);
    }
}
