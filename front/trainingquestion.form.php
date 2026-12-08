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

use GlpiPlugin\Grcmanager\Services\Training\QuizRules;
use GlpiPlugin\Grcmanager\Training;
use GlpiPlugin\Grcmanager\TrainingCycle;
use GlpiPlugin\Grcmanager\TrainingQuestion;

/**
 * Issue #883 : banque de questions d'une formation (onglet « Banque de questions ») : ajouter,
 * modifier, supprimer une question, régler le tirage. Il faut pouvoir modifier la formation.
 */

// Point d'envoi des formulaires de l'onglet (POST), sans écran propre ; ouvert directement, il
// répond « requête invalide » (même règle que front/trainingquiz.form.php, issue #1114).
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

Session::checkRight(Training::RIGHTNAME, UPDATE);

$questionId = (int) ($_POST['questions_id'] ?? 0);
if ($questionId > 0) {
    $question = TrainingQuestion::getQuestion($questionId);
    if ($question === null) {
        Html::back();
    }
    $bankId = $question['bank_id'];
} else {
    $bankId = TrainingQuestion::bankTrainingId((int) ($_POST['trainings_id'] ?? 0));
}
(new Training())->check($bankId, UPDATE);

if (isset($_POST['save_settings'])) {
    TrainingCycle::saveSettings($bankId, [
        'questions_per_attempt' => QuizRules::questionCount($_POST['questions_per_attempt'] ?? null),
        'draw_by_theme'         => empty($_POST['draw_by_theme']) ? 0 : 1,
    ]);
    Session::addMessageAfterRedirect(htmlescape(__('Quiz settings saved.', 'grcmanager')));
    Html::back();
}

if (isset($_POST['delete']) && $questionId > 0) {
    TrainingQuestion::delete($questionId);
    Session::addMessageAfterRedirect(htmlescape(__('Question deleted.', 'grcmanager')));
    Html::back();
}

if (isset($_POST['save'])) {
    $error = TrainingQuestion::save($bankId, $questionId, $_POST);
    if ($error === null) {
        Session::addMessageAfterRedirect(htmlescape(__('Question saved.', 'grcmanager')));
    } else {
        Session::addMessageAfterRedirect(htmlescape(TrainingQuestion::errorMessage($error)), false, ERROR);
    }
}

Html::back();
