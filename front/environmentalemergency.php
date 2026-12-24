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
use GlpiPlugin\Grcmanager\EnvironmentalEmergency;

// Issue #1506 (lot 2) : situations d'urgence environnementales (ISO 14001, 8.2), page de la rubrique
// « Environnement (ISO 14001) ». Refusée tant que la norme n'est pas active ou sans accès à la norme ; droit de
// la rubrique, entités de la session (moteur de recherche : filtres, export CSV et PDF).
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(EnvironmentalEmergency::class);
Session::checkRight(EnvironmentalEmergency::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(EnvironmentalEmergency::class, EnvironmentalEmergency::getMenuName());
\GlpiPlugin\Grcmanager\Menu::showSection(EnvironmentalEmergency::class);
\GlpiPlugin\Grcmanager\PageHelp::show('environmentalemergency');
EnvironmentalEmergency::showOverview();

\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(
    EnvironmentalEmergency::class,
    QueryBuilder::manageParams(EnvironmentalEmergency::class, $_GET),
    [1, 12, 3, 5, 4, 6, 13]
);

Html::footer();
