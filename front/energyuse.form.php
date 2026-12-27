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

use GlpiPlugin\Grcmanager\EnergyUse;

// Issue #1812 : usages énergétiques significatifs (ISO 50001, 6.3), Fiche. Norme ISO 50001 active et
// accessible, droit de la rubrique « Énergie » ; droit ET entité de la fiche visée (check) pour chaque
// écriture ; jeton CSRF vérifié par GLPI. Les liens passés dans l'adresse ne sont repris que s'ils sont
// lisibles.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(EnergyUse::class);
Session::checkRight(EnergyUse::RIGHTNAME, READ);

EnergyUse::handleFormRequest($_POST, [
    'id' => (int) ($_GET['id'] ?? 0),
]);
