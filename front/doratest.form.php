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
use GlpiPlugin\Grcmanager\DoraTest;

// Issue #1893 : fiche d'un test de résilience (DORA, articles 24 et 25). Droit de la rubrique, référentiel DORA
// activé ; droit ET entité de la fiche visée (check) pour chaque écriture ; jeton CSRF vérifié par GLPI. La
// fonction passée dans l'adresse n'est reprise que si elle est lisible.
Session::checkRight(DoraTest::RIGHTNAME, READ);
if (!DoraTest::canView()) {
    throw new AccessDeniedHttpException();
}

DoraTest::handleFormRequest($_POST, [
    'id'           => (int) ($_GET['id'] ?? 0),
    'processes_id' => (int) ($_GET['processes_id'] ?? 0),
]);
