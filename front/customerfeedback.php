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
use GlpiPlugin\Grcmanager\CustomerFeedback;

// Issue #1507 (lot 6) : satisfaction des clients (ISO 9001, 9.1.2), page de la rubrique « Qualité (ISO
// 9001) ». Refusée avec un message clair tant que la norme n'est pas active ou sans accès à la norme ;
// droit de la rubrique, entités de la session (moteur de recherche : filtres, export CSV et PDF). Les
// indicateurs des enquêtes des tickets de GLPI demandent en plus le droit « Statistiques » de GLPI.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(CustomerFeedback::class);
Session::checkRight(CustomerFeedback::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(CustomerFeedback::class, __('Customer satisfaction', 'grcmanager'));
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(CustomerFeedback::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('customerfeedback');
CustomerFeedback::showOverview($_GET['months'] ?? null);

$params = QueryBuilder::manageParams(CustomerFeedback::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(CustomerFeedback::class, $params, [1, 3, 4, 5, 6, 7, 80]);

Html::footer();
