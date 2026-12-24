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

use GlpiPlugin\Grcmanager\EnergyConsumption;

// Issue #1812, lot 3 : relevés de consommation d'énergie (ISO 50001, 6.6). Fiche. Norme ISO 50001
// active et accessible, droit de la rubrique « Énergie » ; droit ET entité de la fiche visée (check)
// pour chaque écriture ; jeton CSRF vérifié par GLPI. L'usage passé dans l'adresse n'est repris que
// s'il est lisible.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(EnergyConsumption::class);
Session::checkRight(EnergyConsumption::RIGHTNAME, READ);

EnergyConsumption::handleFormRequest($_POST, [
    'id'                                    => (int) ($_GET['id'] ?? 0),
    \GlpiPlugin\Grcmanager\EnergyUse::FK => (int) ($_GET[\GlpiPlugin\Grcmanager\EnergyUse::FK] ?? 0),
]);
