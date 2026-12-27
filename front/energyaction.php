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

use Glpi\Search\Input\QueryBuilder;
use GlpiPlugin\Grcmanager\EnergyAction;

// Issue #1812 : plans d'action énergie (ISO 50001, 6.2 et 10.2). Refusée tant que la norme ISO 50001
// n'est pas active ou sans accès à la norme ; droit de la rubrique « Énergie », entités de la session
// (moteur de recherche : filtres, exports).
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(EnergyAction::class);
Session::checkRight(EnergyAction::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(EnergyAction::class, EnergyAction::getMenuName());
\GlpiPlugin\Grcmanager\Menu::showSection(EnergyAction::class);
\GlpiPlugin\Grcmanager\PageHelp::show('energyaction');
EnergyAction::showOverview();

\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(
    EnergyAction::class,
    QueryBuilder::manageParams(EnergyAction::class, $_GET),
    [1, 3, 4, 5, 6, 7, 8, 11]
);

Html::footer();
