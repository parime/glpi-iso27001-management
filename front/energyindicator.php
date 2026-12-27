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
use GlpiPlugin\Grcmanager\EnergyIndicator;

// Issue #1812 : indicateurs de performance énergétique (ISO 50001, 6.4, 6.5 et 9.1.1). Refusée tant
// que la norme ISO 50001 n'est pas active ou sans accès à la norme ; droit de la rubrique « Énergie »,
// entités de la session (moteur de recherche : filtres, exports).
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(EnergyIndicator::class);
Session::checkRight(EnergyIndicator::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(EnergyIndicator::class, EnergyIndicator::getMenuName());
\GlpiPlugin\Grcmanager\Menu::showSection(EnergyIndicator::class);
\GlpiPlugin\Grcmanager\PageHelp::show('energyindicator');
EnergyIndicator::showOverview();

\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(
    EnergyIndicator::class,
    QueryBuilder::manageParams(EnergyIndicator::class, $_GET),
    [1, 4, 6, 7, 8, 10, 9, 5, 3, 15]
);

Html::footer();
