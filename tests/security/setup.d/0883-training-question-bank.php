<?php

/**
 * Issue #883 : formation avec banque de questions et programme par cycles, dans l'entité A. Le
 * compte sans droit (iso-sans-droit) y participe et a un quiz en cours : il le voit dans « Mes
 * formations » de ses préférences, et personne d'autre ne peut le démarrer ni l'envoyer. Fragment
 * inclus par tests/security/setup.php (nommé pour passer avant les fragments du menu).
 */

$quizUser = new User();
$quizUser->getFromDBbyName('iso-sans-droit');
$quizUserId = (int) $quizUser->getID();
$ids['training_bank'] = $add(new \GlpiPlugin\Grcmanager\Training(), [
    'title' => 'Formation banque securite', 'entities_id' => $a, 'participants' => [$quizUserId],
]);
$bankQuestions = [
    ['Mots de passe', 'Question securite banque mots de passe', ['Longue phrase', 'Prenom', 'Date']],
    ['Hameconnage', 'Question securite banque hameconnage', ['Signaler', 'Cliquer', 'Repondre']],
    ['Hameconnage', 'Question securite banque piece jointe', ['Verifier', 'Ouvrir']],
];
foreach ($bankQuestions as [$theme, $question, $choices]) {
    $row = ['plugin_grcmanager_trainings_id' => $ids['training_bank'], 'question' => $question];
    $existing = $DB->request([
        'FROM' => 'glpi_plugin_grcmanager_trainingquestions', 'WHERE' => $row, 'LIMIT' => 1,
    ])->current();
    if (is_array($existing)) {
        $ids['training_question'] = (int) $existing['id'];
        continue;
    }
    $DB->insert('glpi_plugin_grcmanager_trainingquestions', $row + [
        'theme' => $theme, 'choices' => json_encode($choices), 'correct_choice' => 0, 'is_active' => 1,
        'date_creation' => date('Y-m-d H:i:s'),
    ]);
    $ids['training_question'] = (int) $DB->insertId();
}
\GlpiPlugin\Grcmanager\TrainingCycle::saveSettings($ids['training_bank'], [
    'questions_per_attempt' => 2, 'draw_by_theme' => 1, 'cycle_months' => 12, 'cycle_due_days' => 30,
]);
if (\GlpiPlugin\Grcmanager\TrainingCycle::cycles($ids['training_bank']) === []) {
    \GlpiPlugin\Grcmanager\TrainingCycle::open($ids['training_bank'], 2);
}
$bankCycles = \GlpiPlugin\Grcmanager\TrainingCycle::cycles($ids['training_bank']);
$ids['training_cycle_session'] = (int) ($bankCycles[0]['sessions_id'] ?? 0);
// Le quiz se passe sur la session du cycle ; graine fixe : le même tirage à chaque exécution.
$ids['training_quiz'] = \GlpiPlugin\Grcmanager\TrainingQuiz::getParticipationId(
    $ids['training_cycle_session'],
    $quizUserId
);
$ids['training_attempt'] = \GlpiPlugin\Grcmanager\TrainingAttempt::start($ids['training_quiz'], $quizUserId, 883)['id'];
