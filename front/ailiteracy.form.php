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

use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\AiSystemLiteracy;
use GlpiPlugin\Grcmanager\Training;

// Issue #1891 : actions de l'onglet « Formation des utilisateurs » d'un système d'IA, sans écran propre.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}
Session::checkRight(AiSystem::RIGHTNAME, READ);

// check() : droit ET entité du système visé ; jeton CSRF vérifié par GLPI.
$system = new AiSystem();
$systemId = (int) ($_POST['systems_id'] ?? 0);

if (isset($_POST['save'])) {
    $system->check($systemId, UPDATE);
    AiSystemLiteracy::save($system, $_POST);
    Session::addMessageAfterRedirect(htmlescape(__('Groups and expected trainings saved.', 'grcmanager')));
} elseif (isset($_POST['enrol'])) {
    $system->check($systemId, READ);
    Session::checkRight(Training::RIGHTNAME, UPDATE);
    $count = AiSystemLiteracy::enrol($system, (int) ($_POST['trainings_id'] ?? 0));
    if ($count === null) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        _n('%d person registered for the training.', '%d people registered for the training.', $count, 'grcmanager'),
        $count
    )));
} else {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

Html::redirect(AiSystemLiteracy::tabURL($systemId));
