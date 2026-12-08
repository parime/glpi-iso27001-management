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

use GlpiPlugin\Grcmanager\Install\TrainingProgrammeTables;
use GlpiPlugin\Grcmanager\Services\Training\CycleRules;
use GlpiPlugin\Grcmanager\Services\Training\QuizRules;
use GlpiPlugin\Grcmanager\Training;
use GlpiPlugin\Grcmanager\TrainingAttempt;
use GlpiPlugin\Grcmanager\TrainingCycle;
use GlpiPlugin\Grcmanager\TrainingQuestion;
use GlpiPlugin\Grcmanager\TrainingQuiz;
use User;

/**
 * Issue #883 : banque de questions, tirage par participant, note, programmes par cycles et
 * relances, sur des données fictives. Indépendant de la langue : seuls les codes, les statuts et
 * les valeurs enregistrées sont comparés ; tirages avec des graines fixes.
 */
final class TrainingQuestionBankTest extends GrcmanagerIntegrationTestCase
{
    private function user(string $name): int
    {
        $id = (int) (new User())->add(['name' => $name . '-' . mt_rand(100000, 999999)]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /**
     * @param list<int> $participants
     */
    private function training(array $participants, array $input = []): int
    {
        $id = (int) (new Training())->add($input + [
            'title' => 'Sensibilisation fictive 883', 'participants' => $participants,
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** Banque de 6 questions sur 3 thèmes, la bonne réponse toujours la première. */
    private function bank(int $trainingId): void
    {
        foreach (['Passwords', 'Phishing', 'Physical'] as $theme) {
            foreach ([1, 2] as $n) {
                $this->assertNull(TrainingQuestion::save($trainingId, 0, [
                    'theme' => $theme, 'question' => "Question fictive $theme $n",
                    'choices' => "Bonne\nMauvaise\nAutre", 'correct' => 1,
                ]));
            }
        }
    }

    /**
     * Réponses toutes justes (ou toutes fausses) aux questions d'une tentative.
     *
     * @return array<int, int>
     */
    private function answers(int $attemptId, bool $right): array
    {
        $answers = [];
        foreach (TrainingAttempt::drawnIds((array) TrainingAttempt::get($attemptId)) as $id) {
            $answers[$id] = $right ? 0 : 1;
        }

        return $answers;
    }

    public function testInvalidQuestionsAreRefused(): void
    {
        $trainingId = $this->training([]);
        $this->assertSame(
            QuizRules::ERROR_TWO_CHOICES,
            TrainingQuestion::save($trainingId, 0, ['question' => 'Q', 'choices' => 'Seule', 'correct' => 1])
        );
        $this->assertSame(
            QuizRules::ERROR_CORRECT_CHOICE,
            TrainingQuestion::save($trainingId, 0, ['question' => 'Q', 'choices' => "A\nB", 'correct' => 5])
        );
        $this->assertSame(0, TrainingQuestion::countActive($trainingId));
    }

    public function testEachParticipantGetsTheirOwnDrawKeptOnReload(): void
    {
        $alice = $this->user('formee-a-883');
        $bob = $this->user('formee-b-883');
        $trainingId = $this->training([$alice, $bob]);
        $this->bank($trainingId);
        TrainingCycle::saveSettings($trainingId, ['questions_per_attempt' => 3, 'draw_by_theme' => 1]);

        $alicePart = TrainingQuiz::getParticipationId($trainingId, $alice);
        $bobPart = TrainingQuiz::getParticipationId($trainingId, $bob);
        $aliceAttempt = TrainingAttempt::start($alicePart, $alice, 101);
        $this->assertNull($aliceAttempt['error']);
        // Recharger (ou redémarrer) garde la même tentative et le même tirage.
        $this->assertSame($aliceAttempt['id'], TrainingAttempt::start($alicePart, $alice, 999)['id']);

        $aliceIds = TrainingAttempt::drawnIds((array) TrainingAttempt::get($aliceAttempt['id']));
        $this->assertCount(3, $aliceIds);
        $themes = array_unique(array_column(TrainingQuestion::byIds($aliceIds), 'theme'));
        $this->assertCount(3, $themes, 'Une question par theme.');

        // Graines choisies pour donner deux tirages différents ; les graines des vraies tentatives
        // sont aléatoires.
        $bobAttempt = TrainingAttempt::start($bobPart, $bob, 202);
        $bobIds = TrainingAttempt::drawnIds((array) TrainingAttempt::get($bobAttempt['id']));
        $this->assertNotSame($aliceIds, $bobIds);

        // Personne d'autre ne démarre ni n'envoie la tentative.
        $this->assertSame(TrainingAttempt::ERROR_NOT_YOURS, TrainingAttempt::start($alicePart, $bob)['error']);
        $this->assertSame(
            TrainingAttempt::ERROR_NOT_YOURS,
            TrainingAttempt::submit($aliceAttempt['id'], $bob, $this->answers($aliceAttempt['id'], true))['error']
        );
        // Les questions affichées ne disent pas la bonne réponse.
        foreach (TrainingAttempt::questionsFor((array) TrainingAttempt::get($aliceAttempt['id'])) as $q) {
            $this->assertArrayNotHasKey('correct_choice', $q);
            $this->assertCount(3, $q['choices']);
        }
    }

    public function testScoreIsComputedOnOwnQuestionsAndRecorded(): void
    {
        global $DB;

        $alice = $this->user('formee-c-883');
        $trainingId = $this->training([$alice], ['max_score' => 20, 'pass_threshold' => 70]);
        $this->bank($trainingId);
        TrainingCycle::saveSettings($trainingId, ['questions_per_attempt' => 4]);
        $participation = TrainingQuiz::getParticipationId($trainingId, $alice);

        $first = TrainingAttempt::start($participation, $alice, 7);
        $failed = TrainingAttempt::submit($first['id'], $alice, $this->answers($first['id'], false));
        $this->assertSame(['error' => null, 'correct' => 0, 'total' => 4, 'result' => 'failed'], $failed);
        $this->assertSame(
            TrainingAttempt::ERROR_NOT_IN_PROGRESS,
            TrainingAttempt::submit($first['id'], $alice, [])['error']
        );
        $row = $DB->request(['FROM' => TrainingQuiz::TABLE, 'WHERE' => ['id' => $participation]])->current();
        $this->assertSame('completed', $row['completion_status']);
        $this->assertSame('failed', $row['assessment_result']);
        $this->assertSame(0.0, (float) $row['score']);

        // Reprise : nouveau tirage, puis réussite.
        $second = TrainingAttempt::start($participation, $alice, 8);
        $this->assertNotSame($first['id'], $second['id']);
        $passed = TrainingAttempt::submit($second['id'], $alice, $this->answers($second['id'], true));
        $this->assertSame('passed', $passed['result']);
        $row = $DB->request(['FROM' => TrainingQuiz::TABLE, 'WHERE' => ['id' => $participation]])->current();
        $this->assertSame('passed', $row['assessment_result']);
        $this->assertSame(20.0, (float) $row['score']);
        $this->assertSame(
            TrainingAttempt::ERROR_ALREADY_PASSED,
            TrainingAttempt::start($participation, $alice)['error']
        );
        $this->assertSame('passed', TrainingAttempt::myQuizState($participation, $trainingId)['state']);
    }

    public function testTrainingWithoutBankKeepsItsCurrentQuiz(): void
    {
        $alice = $this->user('formee-d-883');
        $trainingId = $this->training([$alice]);
        $participation = TrainingQuiz::getParticipationId($trainingId, $alice);
        $this->assertSame('none', TrainingAttempt::myQuizState($participation, $trainingId)['state']);
        $this->assertSame(TrainingAttempt::ERROR_NO_QUIZ, TrainingAttempt::start($participation, $alice)['error']);
    }

    public function testCyclesCreateNewObligationsAndKeepHistory(): void
    {
        $alice = $this->user('formee-e-883');
        $bob = $this->user('formee-f-883');
        $programme = $this->training([$alice, $bob]);
        $this->bank($programme);
        TrainingCycle::saveCycleSettings($programme, [
            'cycle_months' => 12, 'cycle_due_days' => 30, 'reminder_delay_days' => 7, 'reminder_count' => 2,
        ]);

        $first = TrainingCycle::open($programme, 2, '2026-01-05');
        $this->assertGreaterThan(0, $first);
        $session = new Training();
        $this->assertTrue($session->getFromDB($first));
        $this->assertSame($programme, (int) $session->fields['plugin_grcmanager_trainings_id']);
        $this->assertEqualsCanonicalizing([$alice, $bob], TrainingCycle::pendingUserIds($first));
        $cycle = TrainingCycle::forSession($first);
        $this->assertSame('2026-02-04', $cycle['date_due']);
        // La session du cycle se sert de la banque du programme.
        $this->assertSame($programme, TrainingQuestion::bankTrainingId($first));
        $this->assertSame('to_start', TrainingAttempt::myQuizState(
            TrainingQuiz::getParticipationId($first, $alice),
            $first
        )['state']);

        // Alice fait sa formation : seule Bob est relancée.
        $attempt = TrainingAttempt::start(TrainingQuiz::getParticipationId($first, $alice), $alice, 5);
        TrainingAttempt::submit($attempt['id'], $alice, $this->answers($attempt['id'], true));
        $this->assertSame([$bob], TrainingCycle::pendingUserIds($first));

        // Avant le délai : rien. Après : une relance, une seule par délai, deux au plus.
        $this->assertSame(['opened' => 0, 'reminded' => 0], TrainingCycle::runDaily('2026-01-11', [$programme]));
        $this->assertSame(['opened' => 0, 'reminded' => 1], TrainingCycle::runDaily('2026-01-12', [$programme]));
        $this->assertSame(['opened' => 0, 'reminded' => 0], TrainingCycle::runDaily('2026-01-13', [$programme]));
        $this->assertSame(['opened' => 0, 'reminded' => 1], TrainingCycle::runDaily('2026-01-19', [$programme]));
        $this->assertSame(['opened' => 0, 'reminded' => 0], TrainingCycle::runDaily('2026-02-28', [$programme]));

        // Un an plus tard : nouveau cycle, nouvelle obligation pour tous, l'ancien reste.
        $this->assertSame(1, TrainingCycle::runDaily('2027-01-05', [$programme])['opened']);
        $cycles = TrainingCycle::cycles($programme);
        $this->assertCount(2, $cycles);
        $this->assertSame(2, (int) $cycles[0]['cycle_number']);
        $this->assertSame('2027-01-05', $cycles[0]['date_start']);
        $newSession = (int) $cycles[0]['sessions_id'];
        $this->assertEqualsCanonicalizing([$alice, $bob], TrainingCycle::pendingUserIds($newSession));
        $history = TrainingCycle::history($programme);
        $this->assertSame([2, 1], array_column($history, 'number'));
        $this->assertSame(1, $history[1]['done']);
        $this->assertSame(2, $history[1]['reminders']);
        $this->assertSame(
            1,
            countElementsInTable(TrainingProgrammeTables::CYCLES, ['sessions_id' => $first])
        );
    }

    public function testSingleProgrammeAndDefaultReminders(): void
    {
        $programme = $this->training([$this->user('formee-g-883')]);
        $this->assertSame(date('Y-m-d'), TrainingCycle::nextStart($programme));
        $this->assertGreaterThan(0, TrainingCycle::open($programme, 2));
        $this->assertNull(TrainingCycle::nextStart($programme), 'Programme unique deja lance.');
        $this->assertSame(0, TrainingCycle::runDaily(date('Y-m-d', strtotime('+5 years')), [$programme])['opened']);

        TrainingCycle::saveDefaultReminders(['training_reminder_delay_days' => 10, 'training_reminder_count' => 1]);
        $this->assertSame(['delay' => 10, 'count' => 1], TrainingCycle::effectiveReminders($programme));
        TrainingCycle::saveCycleSettings($programme, ['reminder_delay_days' => '', 'reminder_count' => '0']);
        $settings = TrainingCycle::settings($programme);
        $this->assertSame(CycleRules::USE_DEFAULT, $settings['reminder_delay_days']);
        $this->assertSame(['delay' => 10, 'count' => 0], TrainingCycle::effectiveReminders($programme));
    }
}
