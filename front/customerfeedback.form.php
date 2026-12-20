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

use GlpiPlugin\Grcmanager\CustomerFeedback;

// Issue #1507 (lot 6) : fiche d'un retour client (ISO 9001, 9.1.2). Norme ISO 9001 active et accessible,
// droit de la rubrique « Qualité » ; droit ET entité du retour visé (check) pour chaque écriture ; jeton
// CSRF vérifié par GLPI.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(CustomerFeedback::class);
Session::checkRight(CustomerFeedback::RIGHTNAME, READ);

$options = ['id' => (int) ($_GET['id'] ?? 0)];
if (isset($_GET['from_tickets'])) {
    $options['from_tickets'] = (int) $_GET['from_tickets'];
}
CustomerFeedback::handleFormRequest($_POST, $options);
