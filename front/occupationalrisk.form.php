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

use GlpiPlugin\Grcmanager\OccupationalRisk;

// Issue #1508 (lot 1) : fiche d'un risque professionnel (ISO 45001, 6.1.2). Norme ISO 45001 active et
// accessible, droit de la rubrique « Santé et sécurité au travail » ; droit ET entité du risque visé (check)
// pour chaque écriture ; jeton CSRF vérifié par GLPI.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(OccupationalRisk::class);
Session::checkRight(OccupationalRisk::RIGHTNAME, READ);

OccupationalRisk::handleFormRequest($_POST, ['id' => (int) ($_GET['id'] ?? 0)]);
