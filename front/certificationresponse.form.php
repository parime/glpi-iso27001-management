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

use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\CertificationResponse;

/**
 * Issue #2005 : onglet « Réponse à l'organisme » d'un audit de certification : plan d'actions marqué
 * envoyé aujourd'hui pour les constats cochés. Lecture de l'audit ici, modification contrôlée sur chaque
 * constat (CertificationResponse::markSent()).
 */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

Session::checkRight(CertificationResponse::RIGHTNAME, READ);
$audit = new Audit();
$audit->check((int) ($_POST['plugin_grcmanager_audits_id'] ?? 0), READ);
if (!CertificationResponse::canView() || !CertificationResponse::canMark()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

if (isset($_POST['mark_sent'])) {
    $count = CertificationResponse::markSent($audit->getID(), (array) ($_POST['findings'] ?? []));
    Session::addMessageAfterRedirect(
        $count > 0
            ? sprintf(
                _n(
                    'Action plan marked as sent today for %d finding.',
                    'Action plan marked as sent today for %d findings.',
                    $count,
                    'grcmanager'
                ),
                $count
            )
            : __('No finding changed: tick at least one finding whose action plan is still to send.', 'grcmanager'),
        false,
        $count > 0 ? INFO : WARNING
    );
}

Html::back();
