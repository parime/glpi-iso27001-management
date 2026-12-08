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
use GlpiPlugin\Grcmanager\TrainingAttempt;

/**
 * Issue #883 : quiz en ligne de la personne formée, depuis « Mes formations » de ses préférences.
 * Toute personne connectée, sans droit sur le plugin, mais seulement pour ses propres
 * participations et tentatives. Le jeton CSRF est contrôlé par GLPI sur tout POST.
 */

// Point d'envoi des formulaires de l'onglet (POST), sans écran propre (issue #1114).
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

Session::checkLoginUser();
$usersId = (int) Session::getLoginUserID();

if (isset($_POST['start'])) {
    $participation = TrainingAttempt::participation((int) ($_POST['participations_id'] ?? 0));
    if ($participation === null || $participation['users_id'] !== $usersId) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $started = TrainingAttempt::start($participation['id'], $usersId);
    if ($started['error'] !== null) {
        Session::addMessageAfterRedirect(htmlescape(TrainingAttempt::errorMessage($started['error'])), false, ERROR);
    }
    Html::back();
}

if (isset($_POST['submit_answers'])) {
    $attempt = TrainingAttempt::get((int) ($_POST['attempts_id'] ?? 0));
    if ($attempt === null || (int) $attempt['users_id'] !== $usersId) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $result = TrainingAttempt::submit((int) $attempt['id'], $usersId, (array) ($_POST['answers'] ?? []));
    if ($result['error'] !== null) {
        Session::addMessageAfterRedirect(htmlescape(TrainingAttempt::errorMessage($result['error'])), false, ERROR);
    } elseif ($result['result'] === QuizRules::RESULT_PASSED) {
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('Quiz passed: %1$d right answers out of %2$d.', 'grcmanager'),
            $result['correct'],
            $result['total']
        )));
    } else {
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __(
                'Quiz not passed: %1$d right answers out of %2$d. You can take it again: new questions will be drawn.',
                'grcmanager'
            ),
            $result['correct'],
            $result['total']
        )), false, WARNING);
    }
}

Html::back();
