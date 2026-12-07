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

use Glpi\Search\Input\QueryBuilder;
use GlpiPlugin\Grcmanager\QuestionnaireAnswer;

// Issue #544 : bibliothèque des réponses aux questionnaires des clients (rubrique « Politiques et
// procédures »), avec le droit général du plugin, dans les entités de la session.
Session::checkRight(QuestionnaireAnswer::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(QuestionnaireAnswer::class, __('Questionnaire answers', 'grcmanager'));
\GlpiPlugin\Grcmanager\Menu::showSection(QuestionnaireAnswer::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('questionnaireanswer');
QuestionnaireAnswer::showOverview();

$params = QueryBuilder::manageParams(QuestionnaireAnswer::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(QuestionnaireAnswer::class, $params, [1, 3, 4, 5, 6, 7]);

Html::footer();
