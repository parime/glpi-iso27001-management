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
use GlpiPlugin\Grcmanager\AiSystemResource;

// Point d'envoi des formulaires du cadre (POST), sans écran propre (issue #1114).
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

// Droit de modifier la rubrique ; le système lui-même est vérifié ensuite dans handle().
Session::checkRight(AiSystem::$rightname, UPDATE);

// Issue #1892 : modèles et jeux de données d'un système d'IA. Droit de modifier le système, entité comprise,
// et de lire l'élément lié, vérifiés par handle() avant toute écriture ; jeton CSRF vérifié par GLPI.
Html::redirect(AiSystem::getFormURLWithID(AiSystemResource::handle($_POST)) . '#grc-ai-system-resources');
