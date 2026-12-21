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

use GlpiPlugin\Grcmanager\EntrustedProperty;

// Issue #1691 : fiche d'un bien confié par un client ou un prestataire externe (ISO 9001, 8.5.3) et de ses
// événements (perte, dommage, bien inutilisable). Norme ISO 9001 active et accessible, droit de la rubrique
// « Qualité » ; droit ET entité du bien visé (check) pour chaque écriture ; jeton CSRF vérifié par GLPI.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(EntrustedProperty::class);
Session::checkRight(EntrustedProperty::RIGHTNAME, READ);

EntrustedProperty::handleRequest($_POST, [
    'id'           => (int) ($_GET['id'] ?? 0),
    'itemtype'     => (string) ($_GET['itemtype'] ?? ''),
    'items_id'     => (int) ($_GET['items_id'] ?? 0),
    'suppliers_id' => (int) ($_GET['suppliers_id'] ?? 0),
]);
