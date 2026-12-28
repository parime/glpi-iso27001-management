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
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\PageHelp;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskScoringLabels;
use GlpiPlugin\Grcmanager\RiskScoringMethod;

// Issue #1904 : cotation d'un risque par une méthode (CVSS, OWASP, DREAD), ouverte depuis sa fiche.
// Lecture du risque (rubrique et entité) pour consulter ; calculer et appliquer demandent sa
// modification (jeton CSRF vérifié par GLPI). Rien n'est changé à l'ouverture de la page.
Session::checkRight(Risk::RIGHTNAME, READ);

$riskId = (int) ($_REQUEST['risks_id'] ?? 0);
if ($riskId <= 0) {
    Html::redirect(Risk::getSearchURL());
}
$risk = new Risk();
$risk->check($riskId, READ);
$error = '';
$method = is_string($_REQUEST['method'] ?? null) ? $_REQUEST['method'] : '';

if (isset($_POST['calculate'])) {
    $risk->check($riskId, UPDATE);
    $refusal = RiskScoringMethod::calculate($risk, $method, $_POST);
    if ($refusal === '') {
        Session::addMessageAfterRedirect(htmlescape(
            __('Calculation recorded. The rating of the risk has not changed: apply the proposal below.', 'grcmanager')
        ));
        Html::redirect(RiskScoringMethod::getURL($riskId, $method));
    }
    // Saisie refusée : la grille est affichée de nouveau avec les réponses déjà données.
    $error = in_array($refusal, ['denied', 'disabled'], true)
        ? __('This rating method is not enabled.', 'grcmanager') : RiskScoringLabels::error($refusal);
}

if (isset($_POST['apply'])) {
    $risk->check($riskId, UPDATE);
    $outcome = RiskScoringMethod::apply(
        $risk,
        (int) ($_POST['assessments_id'] ?? 0),
        is_string($_POST['probability'] ?? null) ? $_POST['probability'] : '',
        is_string($_POST['impact'] ?? null) ? $_POST['impact'] : '',
        is_string($_POST['reason'] ?? null) ? $_POST['reason'] : ''
    );
    // Envoi en validation : le message est déjà donné par RiskRatingRequest::submit().
    if ($outcome !== RiskScoringMethod::STATUS_REQUESTED) {
        Session::addMessageAfterRedirect(
            htmlescape(RiskScoringMethod::outcomeMessage($outcome)),
            false,
            $outcome === RiskScoringMethod::STATUS_APPLIED ? INFO : ERROR
        );
    }
    Html::redirect(RiskScoringMethod::getURL($riskId));
}

Menu::header(Risk::class, __('Rating methods', 'grcmanager'), RiskScoringMethod::getURL($riskId));
PageHelp::show('riskscoringmethod');
TemplateRenderer::getInstance()->display('@grcmanager/risk_scoring_method.html.twig', RiskScoringMethod::pageData(
    $risk,
    $method,
    is_string($_REQUEST['cve'] ?? null) ? $_REQUEST['cve'] : '',
    $error,
    $_POST
));
Html::footer();
