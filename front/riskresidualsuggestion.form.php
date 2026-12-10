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

// Issue #1444 : acceptation de la cotation résiduelle proposée d'un risque, puis retour à l'onglet
// « Risque résiduel proposé ». Ni menu ni écran propres. Lecture du registre des risques et de ce
// risque (entité) ; accepter : propriétaire du risque (ou, sans propriétaire, toute personne qui
// peut le modifier) avec le droit de le modifier (RiskResidualSuggestion::canAccept()). Jeton CSRF
// vérifié par GLPI. La cotation passe par Risk::update(), donc par la validation des modifications
// de cotation (#885) quand elle est active.
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskResidualSuggestion;

Session::checkRight(Risk::$rightname, READ);

if (!isset($_POST['accept_suggestion'])) {
    Html::redirect(Risk::getSearchURL());
}
$riskId = (int) ($_POST['risks_id'] ?? 0);
$risk = new Risk();
$risk->check($riskId, READ);
if (!RiskResidualSuggestion::canAccept($risk)) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

$outcome = RiskResidualSuggestion::accept(
    $risk,
    (string) ($_POST['residual_probability'] ?? ''),
    (string) ($_POST['residual_impact'] ?? '')
);
switch ($outcome) {
    case 'applied':
        Session::addMessageAfterRedirect(htmlescape(__('Suggested residual rating applied.', 'grcmanager')));
        break;
    case 'requested':
        // Le message de la demande de validation est déjà donné par RiskRatingRequest::submit().
        break;
    case 'changed':
        Session::addMessageAfterRedirect(
            htmlescape(__('The suggestion has changed since it was displayed: check it again.', 'grcmanager')),
            false,
            WARNING
        );
        break;
    default:
        Session::addMessageAfterRedirect(
            htmlescape(__('The suggested residual rating was not applied.', 'grcmanager')),
            false,
            ERROR
        );
}

Html::redirect(RiskResidualSuggestion::tabURL($riskId));
