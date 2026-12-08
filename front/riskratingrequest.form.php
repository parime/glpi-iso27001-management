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

// Issue #885 : décisions des valideurs (valider l'étape, refuser avec motif) et retrait d'une demande
// de modification de cotation, puis retour à l'onglet « Validation de la cotation » du risque. Ni
// menu ni écran propres. Lecture du registre des risques ET de ce risque (entité) ; trancher : être
// membre du groupe de l'étape, ni l'auteur ni un valideur d'une étape précédente
// (RiskRatingRequest::decide()), ou suppléant d'un membre absent (issue #1361) ; retirer : auteur
// ou droit de modifier le risque. Jeton CSRF vérifié par GLPI.
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskRatingRequest;

Session::checkRight(Risk::$rightname, READ);

$riskId = (int) ($_POST['risks_id'] ?? 0);
if (!isset($_POST['decide']) && !isset($_POST['withdraw'])) {
    Html::redirect(Risk::getSearchURL());
}
$risk = new Risk();
$risk->check($riskId, READ);
$requestId = (int) ($_POST['requests_id'] ?? 0);
$request = new RiskRatingRequest();
if (!$request->getFromDB($requestId) || (int) $request->fields['plugin_grcmanager_risks_id'] !== $riskId) {
    throw new \Glpi\Exception\Http\NotFoundHttpException();
}
$usersId = (int) Session::getLoginUserID();
// Issue #1361 : titulaire absent pour le compte duquel le suppléant tranche (0 : en son nom).
$holderId = (int) ($_POST['holders_id'] ?? 0);

if (isset($_POST['withdraw'])) {
    if (RiskRatingRequest::withdraw($requestId, $usersId)) {
        $message = __('Request withdrawn: the current rating is unchanged.', 'grcmanager');
        Session::addMessageAfterRedirect(htmlescape($message));
    } else {
        Session::addMessageAfterRedirect(
            htmlescape(__('This request cannot be withdrawn.', 'grcmanager')),
            false,
            ERROR
        );
    }
} else {
    $approve = ($_POST['decide'] ?? '') === 'approve';
    $comment = trim((string) ($_POST['comment'] ?? ''));
    if (!$approve && $comment === '') {
        Session::addMessageAfterRedirect(
            htmlescape(__('Please give the reason for the rejection.', 'grcmanager')),
            false,
            ERROR
        );
    } elseif (
        $holderId > 0
            // Issue #1361 : décision du suppléant pour le compte du valideur absent $holderId.
            ? RiskRatingRequest::decide($requestId, $holderId, $approve, $comment, $usersId)
            : RiskRatingRequest::decide($requestId, $usersId, $approve, $comment)
    ) {
        Session::addMessageAfterRedirect(htmlescape($approve
            ? __('Validation recorded.', 'grcmanager')
            : __('Rejection recorded: the current rating is unchanged.', 'grcmanager')));
    } elseif (
        $holderId > 0
            ? !RiskRatingRequest::canDecideOnBehalf($request->fields, $holderId, $usersId)
            : !RiskRatingRequest::canDecide($request->fields, $usersId)
    ) {
        Session::addMessageAfterRedirect(
            htmlescape(__('This request is not awaiting your validation.', 'grcmanager')),
            false,
            ERROR
        );
    }
}

Html::redirect(RiskRatingRequest::tabURL($riskId));
