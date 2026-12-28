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

use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\Http\BadRequestHttpException;
use GlpiPlugin\Grcmanager\DoraClassification;

// Issue #1894 : onglet « Classification DORA » de l'incident. Enregistre une évaluation ou une décision
// motivée, avec le droit de modifier l'incident et le référentiel DORA activé.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new BadRequestHttpException();
}
Session::checkLoginUser();

$incident = DoraClassification::incident((int) ($_POST['plugin_grcmanager_securityincidents_id'] ?? 0), UPDATE);
if ($incident === null) {
    throw new AccessDeniedHttpException();
}

if (isset($_POST['save_assessment'])) {
    if (DoraClassification::saveAssessment($incident, $_POST)) {
        Session::addMessageAfterRedirect(htmlescape(__(
            'Assessment saved: read the proposal at the top of the tab.',
            'grcmanager'
        )));
    }
} elseif (isset($_POST['save_decision'])) {
    if (DoraClassification::recordDecision($incident, $_POST)) {
        Session::addMessageAfterRedirect(htmlescape(__('Decision recorded.', 'grcmanager')));
    }
}

Html::back();
