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
use GlpiPlugin\Grcmanager\AiSystemObligation;

// Issue #1890 : enregistrement de l'onglet « Obligations AI Act » d'un système d'IA, sans écran propre.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}
Session::checkRight(AiSystem::RIGHTNAME, UPDATE);

// check() : droit ET entité du système visé ; jeton CSRF vérifié par GLPI. Refus aussi quand l'AI Act est
// désactivé ou que le système n'est pas à haut risque, comme pour l'onglet.
$system = new AiSystem();
$systemId = (int) ($_POST['systems_id'] ?? 0);
$system->check($systemId, UPDATE);
if (!AiSystemObligation::isConcerned($system)) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

$refused = AiSystemObligation::save($system, $_POST);
foreach ($refused as $message) {
    Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);
}
if ($refused === []) {
    Session::addMessageAfterRedirect(htmlescape(__('AI Act obligations saved.', 'grcmanager')));
}
Html::redirect(AiSystemObligation::tabURL($systemId));
