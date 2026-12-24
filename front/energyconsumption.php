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
use GlpiPlugin\Grcmanager\EnergyConsumption;

// Issue #1812, lot 3 : relevés de consommation d'énergie (ISO 50001, 6.6 et 9.1.1). Refusée tant que
// la norme ISO 50001 n'est pas active ou sans accès à la norme ; droit de la rubrique « Énergie »,
// entités de la session (moteur de recherche : filtres, exports).
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(EnergyConsumption::class);
Session::checkRight(EnergyConsumption::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(EnergyConsumption::class, EnergyConsumption::getMenuName());
\GlpiPlugin\Grcmanager\Menu::showSection(EnergyConsumption::class);
\GlpiPlugin\Grcmanager\PageHelp::show('energyconsumption');
EnergyConsumption::showOverview();

\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(
    EnergyConsumption::class,
    QueryBuilder::manageParams(EnergyConsumption::class, $_GET),
    [1, 3, 4, 5, 6, 7, 8, 9]
);

Html::footer();
