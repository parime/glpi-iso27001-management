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

use GlpiPlugin\Grcmanager\EdrFleetCoverage;

// Issue #850 : couverture EDR du parc, quel que soit l'éditeur (A.8.7, A.8.16). Lecture seule : droit
// de la rubrique et lecture native des ordinateurs ; ordinateurs des entités de la session seulement.
Session::checkRight(EdrFleetCoverage::RIGHTNAME, READ);
Session::checkRight(Computer::$rightname, READ);

\GlpiPlugin\Grcmanager\Menu::header(
    EdrFleetCoverage::class,
    EdrFleetCoverage::getTypeName(),
    EdrFleetCoverage::getSearchURL()
);
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(EdrFleetCoverage::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('edrcoverage');
EdrFleetCoverage::showPage();
Html::footer();
