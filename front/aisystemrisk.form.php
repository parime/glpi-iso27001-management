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
use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\AiSystemRisk;

// Point d'envoi des formulaires de la grille (POST), sans écran propre.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new BadRequestHttpException();
}

// Droit de modifier la rubrique ; le système lui-même est vérifié ensuite dans handle().
Session::checkRight(AiSystem::$rightname, UPDATE);
// Issue #1878 : référentiel activé et lecture du registre ici ; droit de modifier le système, entité comprise,
// et de lire le risque dans handle(), avant toute écriture. Jeton CSRF vérifié par GLPI.
if (!AiSystemRisk::canView()) {
    throw new AccessDeniedHttpException();
}
Html::redirect(AiSystemRisk::handle($_POST));
