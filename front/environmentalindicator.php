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
use GlpiPlugin\Grcmanager\EnvironmentalIndicator;

// Issue #1506 (lot 3) : indicateurs de performance environnementale (ISO 14001, 6.2 et 9.1.1), page
// de la rubrique « Environnement (ISO 14001) ». Refusée tant que la norme n'est pas active ou sans accès
// à la norme ; droit de la rubrique, entités de la session (moteur de recherche : filtres, exports).
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(EnvironmentalIndicator::class);
Session::checkRight(EnvironmentalIndicator::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(EnvironmentalIndicator::class, EnvironmentalIndicator::getMenuName());
\GlpiPlugin\Grcmanager\Menu::showSection(EnvironmentalIndicator::class);
\GlpiPlugin\Grcmanager\PageHelp::show('environmentalindicator');
EnvironmentalIndicator::showOverview();

\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(
    EnvironmentalIndicator::class,
    QueryBuilder::manageParams(EnvironmentalIndicator::class, $_GET),
    [1, 4, 6, 7, 8, 5, 9, 3, 15, 16]
);

Html::footer();
