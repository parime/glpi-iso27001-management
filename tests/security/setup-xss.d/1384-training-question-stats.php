<?php

/**
 * Issue #1384 : formation piégée avec une question à plusieurs bonnes réponses dont une réponse
 * fausse piégée, choisie dans un quiz envoyé : la page « Statistiques par question » affiche le
 * titre, la question et la réponse fausse la plus choisie. Fragment inclus par
 * tests/security/setup.php xss.
 */

$out['training_stats'] = $insert('trainings', ['title' => $canary, 'description' => $canary]);
$statsQuestion = $insert('trainingquestions', [
    'plugin_grcmanager_trainings_id' => $out['training_stats'], 'theme' => $canary, 'question' => $canary,
    'choices' => json_encode(['Bonne reponse', $canary, 'Autre bonne reponse']), 'correct_choice' => 0,
    'correct_choices' => json_encode([0, 2]), 'is_active' => 1,
]);
$statsParticipation = $insert('trainings_users', [
    'plugin_grcmanager_trainings_id' => $out['training_stats'], 'users_id' => 2, 'completion_status' => 'completed',
    'assessment_result' => 'failed',
]);
$insert('trainingattempts', [
    'participations_id' => $statsParticipation, 'users_id' => 2, 'seed' => 1384,
    'questions' => json_encode([$statsQuestion]), 'answers' => json_encode([(string) $statsQuestion => [1]]),
    'correct_count' => 0, 'question_count' => 1, 'status' => 'submitted', 'result' => 'failed',
    'date_start' => date('Y-m-d H:i:s'), 'date_submit' => date('Y-m-d H:i:s'),
]);
