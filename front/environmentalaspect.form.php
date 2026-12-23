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

use GlpiPlugin\Grcmanager\EnvironmentalAspect;

// Issue #1506 (lot 1) : fiche d'un aspect environnemental (ISO 14001, 6.1.2). Norme ISO 14001 active et
// accessible, droit de la rubrique « Environnement » ; droit ET entité de l'aspect visé (check) pour chaque
// écriture ; jeton CSRF vérifié par GLPI.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(EnvironmentalAspect::class);
Session::checkRight(EnvironmentalAspect::RIGHTNAME, READ);

EnvironmentalAspect::handleFormRequest($_POST, ['id' => (int) ($_GET['id'] ?? 0)]);
