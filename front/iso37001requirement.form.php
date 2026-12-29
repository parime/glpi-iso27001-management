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

use GlpiPlugin\Grcmanager\Iso37001Requirements;

// Issue #1881 : point d'envoi (POST) de la page des exigences d'ISO 37001, sans écran propre ;
// ouvert directement, il répond « requête invalide ». Norme, droit de mise à jour et entité vérifiés
// avant toute écriture ; jeton CSRF vérifié par GLPI.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(Iso37001Requirements::class);
Session::checkRight(Iso37001Requirements::RIGHTNAME, UPDATE);

Html::redirect(Iso37001Requirements::handle($_POST));
