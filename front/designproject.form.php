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

use GlpiPlugin\Grcmanager\DesignProject;

// Issue #1690 : fiche d'un dossier de conception et développement (ISO 9001, 8.3) et de ses revues,
// vérifications, validations et modifications. Norme ISO 9001 active et accessible, droit de la rubrique
// « Qualité » ; droit ET entité du dossier visé (check) pour chaque écriture ; jeton CSRF vérifié par GLPI.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(DesignProject::class);
Session::checkRight(DesignProject::RIGHTNAME, READ);

DesignProject::handleRequest($_POST, [
    'id'          => (int) ($_GET['id'] ?? 0),
    'projects_id' => (int) ($_GET['projects_id'] ?? 0),
]);
