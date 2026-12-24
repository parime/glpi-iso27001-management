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

use GlpiPlugin\Grcmanager\WorkIncident;

// Issue #1508 (lot 2) : fiche d'un accident, incident ou presque-accident (ISO 45001, 10.2). Norme ISO 45001
// active et accessible, droit de la rubrique « Santé et sécurité au travail » ; droit ET entité de l'événement
// visé (check) pour chaque écriture ; jeton CSRF vérifié par GLPI.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(WorkIncident::class);
Session::checkRight(WorkIncident::RIGHTNAME, READ);

WorkIncident::handleFormRequest($_POST, ['id' => (int) ($_GET['id'] ?? 0)]);
