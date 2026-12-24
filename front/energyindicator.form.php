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

use GlpiPlugin\Grcmanager\EnergyIndicator;

// Issue #1812 : indicateurs de performance énergétique (ISO 50001, 6.4, 6.5 et 9.1.1). Fiche. Norme ISO 50001 active et
// accessible, droit de la rubrique « Énergie » ; droit ET entité de la fiche visée (check) pour chaque
// écriture ; jeton CSRF vérifié par GLPI. Les liens passés dans l'adresse ne sont repris que s'ils sont
// lisibles.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(EnergyIndicator::class);
Session::checkRight(EnergyIndicator::RIGHTNAME, READ);

EnergyIndicator::handleFormRequest($_POST, [
    'id'                                    => (int) ($_GET['id'] ?? 0),
    \GlpiPlugin\Grcmanager\EnergyUse::FK => (int) ($_GET[\GlpiPlugin\Grcmanager\EnergyUse::FK] ?? 0),
]);
