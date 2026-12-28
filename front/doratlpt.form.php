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
use GlpiPlugin\Grcmanager\DoraTlpt;

// Issue #1893 : fiche d'un test de pénétration fondé sur la menace (DORA, articles 26 et 27). Droit dédié,
// référentiel DORA activé et établissement désigné ; droit ET entité de la fiche visée (check) pour chaque
// écriture ; jeton CSRF vérifié par GLPI.
Session::checkRight(DoraTlpt::RIGHTNAME, READ);
if (!DoraTlpt::canView()) {
    throw new AccessDeniedHttpException();
}

DoraTlpt::handleFormRequest($_POST, [
    'id'           => (int) ($_GET['id'] ?? 0),
    'processes_id' => (int) ($_GET['processes_id'] ?? 0),
]);
