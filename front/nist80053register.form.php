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

use GlpiPlugin\Grcmanager\Nist80053Register;

// Issue #1885 : point d'envoi (POST) du registre, sans écran propre ; ouvert directement, il répond
// « requête invalide ». Référentiel, droit de mise à jour et entité vérifiés avant toute écriture ; jeton
// CSRF vérifié par GLPI.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}
Session::checkRight(Nist80053Register::RIGHTNAME, UPDATE);
Nist80053Register::check(UPDATE);

Html::redirect(Nist80053Register::handle($_POST));
