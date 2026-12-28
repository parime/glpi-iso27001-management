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

use GlpiPlugin\Grcmanager\AiDataset;

// Issue #1892 : fiche (jeux de données d'IA). Droits du registre des systèmes d'IA ; droit ET entité de l'élément
// visé (check) pour chaque écriture ; jeton CSRF vérifié par GLPI.
Session::checkRight(AiDataset::RIGHTNAME, READ);
if (!AiDataset::canView()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

AiDataset::handleRequest($_POST, (int) ($_GET['id'] ?? 0));
