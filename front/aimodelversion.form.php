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

use GlpiPlugin\Grcmanager\AiModel;
use GlpiPlugin\Grcmanager\AiModelVersion;

// Point d'envoi des formulaires de l'onglet (POST), sans écran propre (issue #1114).
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

// Droit de modifier la rubrique ; le modèle lui-même est vérifié ensuite dans handle().
Session::checkRight(AiModel::$rightname, UPDATE);

// Issue #1892 : versions d'un modèle d'IA, vérifications et validations. Droit de modifier le modèle, entité
// comprise, vérifié par handle() avant toute écriture ; jeton CSRF vérifié par GLPI.
Html::redirect(AiModelVersion::tabURL(AiModelVersion::handle($_POST)));
