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
use GlpiPlugin\Grcmanager\OccupationalRisk;

// Issue #1508 (lot 1) : dangers et risques professionnels (ISO 45001, 6.1.2), page de la rubrique « Santé et
// sécurité au travail (ISO 45001) ». Refusée avec un message clair tant que la norme n'est pas active ou sans
// accès à la norme ; droit de la rubrique, entités de la session (moteur de recherche : filtres, export CSV et
// PDF, qui donne l'inventaire du document unique).
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(OccupationalRisk::class);
Session::checkRight(OccupationalRisk::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(OccupationalRisk::class, OccupationalRisk::getMenuName());
// Barre d'onglets commune de la rubrique (une page au lot 1, d'autres aux lots suivants).
\GlpiPlugin\Grcmanager\Menu::showSection(OccupationalRisk::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('occupationalrisk');
OccupationalRisk::showOverview();

$params = QueryBuilder::manageParams(OccupationalRisk::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(OccupationalRisk::class, $params, [1, 5, 6, 7, 8, 3, 4, 10]);

Html::footer();
