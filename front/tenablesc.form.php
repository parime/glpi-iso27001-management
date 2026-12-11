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

use GlpiPlugin\Grcmanager\TenableSc;

// Issue #1114 : point d'envoi des formulaires, sans écran propre ; ouvert directement, il répond
// « requête invalide ».
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

// Issue #1480 : lecture sur clic du connecteur Tenable Security Center, depuis la page des rapports
// de scanners. Rien n'est jamais écrit dans Security Center. Droits : ceux de la page (lecture du
// plugin et des ordinateurs) pour entrer, modification du plugin pour lire. Jeton CSRF vérifié par
// GLPI.
if (!TenableSc::canView()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
Session::checkRight(\GlpiPlugin\Grcmanager\Install\Installer::RIGHT_NAME, UPDATE);

if (isset($_POST['read_now'])) {
    TenableSc::readNow();
}

Html::back();
