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

use GlpiPlugin\Grcmanager\ThreatModel;

// Issue #1688 : point d'envoi des formulaires de l'onglet « Analyse des menaces » d'une application
// (POST), sans écran propre ; ouvert directement, il répond « requête invalide ».
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

// Le droit de lecture est vérifié avant toute lecture ; puis l'application doit être visible par la
// personne (droit natif ET entité), sinon on toucherait à l'analyse d'une application hors de son
// périmètre ; enfin le droit propre à l'action.
Session::checkRight(ThreatModel::RIGHTNAME, READ);
$appliancesId = (int) ($_POST['appliances_id'] ?? 0);
if (!ThreatModel::canUseApplication($appliancesId)) {
    throw new \Glpi\Exception\Http\NotFoundHttpException();
}
$threatId = (int) ($_POST['threats_id'] ?? 0);

if (isset($_POST['add_threat'])) {
    Session::checkRight(ThreatModel::RIGHTNAME, CREATE);
    $error = ThreatModel::saveThreat($appliancesId, $_POST);
    $done = __('Threat added.', 'grcmanager');
} elseif (isset($_POST['update_threat'])) {
    Session::checkRight(ThreatModel::RIGHTNAME, UPDATE);
    $error = ThreatModel::saveThreat($appliancesId, $_POST, max(1, $threatId));
    $done = __('Threat saved.', 'grcmanager');
} elseif (isset($_POST['delete_threat'])) {
    Session::checkRight(ThreatModel::RIGHTNAME, PURGE);
    $error = ThreatModel::deleteThreat($appliancesId, $threatId)
        ? null
        : __('This threat does not belong to the application.', 'grcmanager');
    $done = __('Threat deleted.', 'grcmanager');
} elseif (isset($_POST['create_risk'])) {
    // Issue #1701 : risque du registre prérempli depuis la menace, puis ouverture de sa fiche pour
    // compléter la cotation. Le droit de créer un risque dans l'entité est vérifié par createRisk().
    $result = ThreatModel::createRisk($appliancesId, $threatId);
    if (is_int($result)) {
        Session::addMessageAfterRedirect(htmlescape(
            __('Risk created from the threat: complete its assessment.', 'grcmanager')
        ));
        Html::redirect(\GlpiPlugin\Grcmanager\Risk::getFormURLWithID($result));
    }
    $error = $result;
    $done = '';
} elseif (isset($_POST['record_review'])) {
    Session::checkRight(ThreatModel::RIGHTNAME, UPDATE);
    $error = ThreatModel::recordReview($appliancesId, (string) ($_POST['review_comment'] ?? ''))
        ? null
        : __('The review could not be recorded.', 'grcmanager');
    $done = __('Review of the threat analysis recorded.', 'grcmanager');
} else {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

if ($error !== null) {
    Session::addMessageAfterRedirect(htmlescape($error), false, ERROR);
} else {
    Session::addMessageAfterRedirect(htmlescape($done));
}

Html::back();
