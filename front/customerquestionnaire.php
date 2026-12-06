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
use Glpi\Search\Input\QueryBuilder;
use GlpiPlugin\Grcmanager\CustomerQuestionnaire;
use GlpiPlugin\Grcmanager\QuestionnaireAnswer;

// Issue #544 : questionnaires de sécurité reçus des clients. Même onglet du menu que la bibliothèque
// des réponses (rubrique « Politiques et procédures »), droit général du plugin, entités de la session.
Session::checkRight(CustomerQuestionnaire::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(
    QuestionnaireAnswer::class,
    CustomerQuestionnaire::getTypeName(Session::getPluralNumber())
);
\GlpiPlugin\Grcmanager\Menu::showSection(QuestionnaireAnswer::class);
\GlpiPlugin\Grcmanager\PageHelp::show('customerquestionnaire');
TemplateRenderer::getInstance()->display('@grcmanager/customer_questionnaire_nav.html.twig', [
    'nav'        => QuestionnaireAnswer::navigation('customer'),
    'can_create' => CustomerQuestionnaire::canCreate(),
    'add_url'    => CustomerQuestionnaire::getFormURL(),
]);

$params = QueryBuilder::manageParams(CustomerQuestionnaire::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(CustomerQuestionnaire::class, $params, [1, 3, 11, 4, 6, 7, 8]);

Html::footer();
