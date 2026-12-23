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
use GlpiPlugin\Grcmanager\WorkIncident;

// Issue #1508 (lot 2) : accidents du travail, incidents et presque-accidents (ISO 45001, 10.2), page de la
// rubrique « Santé et sécurité au travail (ISO 45001) ». Refusée avec un message clair tant que la norme n'est
// pas active ou sans accès à la norme ; droit de la rubrique, entités de la session (moteur de recherche :
// filtres, export CSV et PDF). Les heures travaillées ne sont pas enregistrées : elles servent au calcul.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(WorkIncident::class);
Session::checkRight(WorkIncident::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(WorkIncident::class, WorkIncident::getMenuName());
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(WorkIncident::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('workincident');
WorkIncident::showOverview($_GET['months'] ?? null, $_GET['hours'] ?? null);

$params = QueryBuilder::manageParams(WorkIncident::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(WorkIncident::class, $params, [1, 3, 5, 6, 7, 4, 11]);

Html::footer();
