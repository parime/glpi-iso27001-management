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
use GlpiPlugin\Grcmanager\EnvironmentalAspect;

// Issue #1506 (lot 1) : aspects et impacts environnementaux (ISO 14001, 6.1.2), page de la rubrique
// « Environnement (ISO 14001) ». Refusée avec un message clair tant que la norme n'est pas active ou sans accès
// à la norme ; droit de la rubrique, entités de la session (moteur de recherche : filtres, export CSV et PDF).
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(EnvironmentalAspect::class);
Session::checkRight(EnvironmentalAspect::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(EnvironmentalAspect::class, EnvironmentalAspect::getMenuName());
\GlpiPlugin\Grcmanager\Menu::showSection(EnvironmentalAspect::class);
\GlpiPlugin\Grcmanager\PageHelp::show('environmentalaspect');
EnvironmentalAspect::showOverview();

\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(
    EnvironmentalAspect::class,
    QueryBuilder::manageParams(EnvironmentalAspect::class, $_GET),
    [1, 5, 6, 7, 9, 3, 10, 4, 11]
);

Html::footer();
