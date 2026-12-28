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
use GlpiPlugin\Grcmanager\IsmsCommunication;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\PageHelp;
use GlpiPlugin\Grcmanager\Services\Ui\SearchPage;

// Issue #1866 : plan de communication (exigence 7.4), page de la rubrique « Organisation du SMSI ».
// Droit de la rubrique, entités de la session (moteur de recherche : filtres, export CSV et PDF).
Session::checkRight(IsmsCommunication::RIGHTNAME, READ);

Menu::header(IsmsCommunication::class, IsmsCommunication::getTypeName(2));
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
Menu::showSection(IsmsCommunication::class);
PageHelp::show('ismscommunication');
IsmsCommunication::showOverview();

$params = QueryBuilder::manageParams(IsmsCommunication::class, $_GET);
SearchPage::show(IsmsCommunication::class, $params, [1, 3, 4, 5, 6, 11, IsmsCommunication::SEARCH_ACTIVE, 80]);

Html::footer();
