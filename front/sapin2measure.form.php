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

use GlpiPlugin\Grcmanager\Sapin2Measures;

// Issue #1881 : point d'envoi (POST) de la page des mesures de l'article 17 de la loi Sapin II, sans écran propre ;
// ouvert directement, il répond « requête invalide ». Norme, droit de mise à jour et entité vérifiés
// avant toute écriture ; jeton CSRF vérifié par GLPI.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(Sapin2Measures::class);
Session::checkRight(Sapin2Measures::RIGHTNAME, UPDATE);

Html::redirect(Sapin2Measures::handle($_POST));
