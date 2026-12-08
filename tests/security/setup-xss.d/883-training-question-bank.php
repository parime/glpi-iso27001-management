<?php

/**
 * Issue #883 : question, thème et réponses piégés dans la banque de la formation piégée, quiz en
 * cours de glpi sur cette formation (Mes formations) et cycle dont la session est la formation
 * piégée (historique des cycles). Fragment inclus par tests/security/setup.php xss.
 */

$xssTraining = (int) $out['training'];
$out['training_question_xss'] = $insert('trainingquestions', [
    'plugin_grcmanager_trainings_id' => $xssTraining, 'theme' => $canary, 'question' => $canary,
    'choices' => json_encode([$canary, 'Reponse securite']), 'correct_choice' => 0, 'is_active' => 1,
]);
$xssParticipation = $insert('trainings_users', [
    'plugin_grcmanager_trainings_id' => $xssTraining, 'users_id' => 2, 'completion_status' => 'pending',
    'assessment_result' => 'not_applicable',
]);
$insert('trainingattempts', [
    'participations_id' => $xssParticipation, 'users_id' => 2, 'seed' => 883,
    'questions' => json_encode([$out['training_question_xss']]), 'answers' => '{}', 'question_count' => 1,
    'status' => 'in_progress', 'date_start' => date('Y-m-d H:i:s'),
]);
$insert('trainingcycles', [
    'plugin_grcmanager_trainings_id' => $xssTraining, 'sessions_id' => $xssTraining, 'cycle_number' => 1,
    'date_start' => date('Y-m-d'), 'date_due' => date('Y-m-d'),
]);
