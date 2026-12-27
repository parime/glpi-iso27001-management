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
use GlpiPlugin\Grcmanager\EnergyUse;

// Issue #1812 : usages énergétiques significatifs (ISO 50001, 6.3), page parente de la rubrique.
// Refusée tant que la norme ISO 50001 n'est pas active ou sans accès à la norme ; droit de la rubrique
// « Énergie », entités de la session (moteur de recherche : filtres, exports).
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(EnergyUse::class);
Session::checkRight(EnergyUse::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(EnergyUse::class, EnergyUse::getMenuName());
\GlpiPlugin\Grcmanager\Menu::showSection(EnergyUse::class);
\GlpiPlugin\Grcmanager\PageHelp::show('energyuse');
EnergyUse::showOverview();

\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(
    EnergyUse::class,
    QueryBuilder::manageParams(EnergyUse::class, $_GET),
    [1, 3, 5, 6, 7, 8, 4, 11, 12]
);

Html::footer();
