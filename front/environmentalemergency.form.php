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

use GlpiPlugin\Grcmanager\EnvironmentalEmergency;

// Issue #1506 (lot 2) : fiche d'une situation d'urgence environnementale (ISO 14001, 8.2). Norme ISO 14001
// active et accessible, droit de la rubrique « Environnement » ; droit ET entité de la fiche visée (check) pour
// chaque écriture ; jeton CSRF vérifié par GLPI. L'aspect passé dans l'adresse n'est repris que s'il est lisible.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(EnvironmentalEmergency::class);
Session::checkRight(EnvironmentalEmergency::RIGHTNAME, READ);

EnvironmentalEmergency::handleFormRequest($_POST, [
    'id'                              => (int) ($_GET['id'] ?? 0),
    EnvironmentalEmergency::ASPECT_FK => (int) ($_GET[EnvironmentalEmergency::ASPECT_FK] ?? 0),
]);
