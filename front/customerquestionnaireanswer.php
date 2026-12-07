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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\CustomerQuestionnaire;
use GlpiPlugin\Grcmanager\CustomerQuestionnaireQuestion;
use GlpiPlugin\Grcmanager\QuestionnaireAnswer;

// Issue #544 : réponses d'un questionnaire client, page par page. Lecture avec le droit de lire le
// questionnaire (son entité comprise) ; enregistrement avec le droit de le modifier, jeton CSRF
// vérifié par GLPI.
Session::checkRight(CustomerQuestionnaire::RIGHTNAME, READ);

$questionnaire = new CustomerQuestionnaire();
$id = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
if ($id <= 0) {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}
$page = max(1, (int) ($_POST['page'] ?? $_GET['page'] ?? 1));

if (isset($_POST['save']) || isset($_POST['next'])) {
    $questionnaire->check($id, UPDATE);
    $rows = $_POST['rows'] ?? [];
    $changed = CustomerQuestionnaireQuestion::saveResponses($questionnaire, is_array($rows) ? $rows : []);
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        _n('%d answer saved.', '%d answers saved.', $changed, 'grcmanager'),
        $changed
    )));
    $next = isset($_POST['next']) ? $page + 1 : $page;
    Html::redirect(CustomerQuestionnaireQuestion::pageURL($id, $next));
}

$questionnaire->check($id, READ);

\GlpiPlugin\Grcmanager\Menu::header(QuestionnaireAnswer::class, __('Answers to the questionnaire', 'grcmanager'));
\GlpiPlugin\Grcmanager\PageHelp::show('customerquestionnaireanswer');
TemplateRenderer::getInstance()->display(
    '@grcmanager/customer_questionnaire_answers.html.twig',
    CustomerQuestionnaireQuestion::pageData($questionnaire, $page)
);
Html::footer();
