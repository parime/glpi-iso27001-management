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

use GlpiPlugin\Grcmanager\Training;
use GlpiPlugin\Grcmanager\TrainingCycle;

/**
 * Issue #883 : programme d'une formation (onglet « Sessions ») : cycle, échéance et relances, et
 * ouverture d'un cycle (nouvelle session avec les participants du programme). Il faut pouvoir
 * modifier le programme et créer des formations.
 */

// Point d'envoi des formulaires de l'onglet (POST), sans écran propre (issue #1114).
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

Session::checkRight(Training::RIGHTNAME, UPDATE);

$programme = new Training();
$programmeId = (int) ($_POST['trainings_id'] ?? 0);
$programme->check($programmeId, UPDATE);
if ((int) $programme->fields['plugin_grcmanager_trainings_id'] > 0) {
    Html::back();
}

if (isset($_POST['save_programme'])) {
    TrainingCycle::saveCycleSettings($programmeId, $_POST);
    Session::addMessageAfterRedirect(htmlescape(__('Programme settings saved.', 'grcmanager')));
    Html::back();
}

if (isset($_POST['open_cycle'])) {
    Session::checkRight(Training::RIGHTNAME, CREATE);
    if (TrainingCycle::nextStart($programmeId) === null) {
        Session::addMessageAfterRedirect(
            htmlescape(__('This programme is single: its cycle has already been opened.', 'grcmanager')),
            false,
            ERROR
        );
        Html::back();
    }
    $sessionId = TrainingCycle::open($programmeId, (int) Session::getLoginUserID());
    if ($sessionId > 0) {
        Session::addMessageAfterRedirect(htmlescape(__('Cycle opened: its session has been created.', 'grcmanager')));
        Html::redirect(Training::getFormURLWithID($sessionId));
    }
}

Html::back();
