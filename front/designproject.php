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
use GlpiPlugin\Grcmanager\DesignProject;

// Issue #1690 : conception et développement (ISO 9001, 8.3), page de la rubrique « Qualité (ISO 9001) ».
// Refusée avec un message clair tant que la norme n'est pas active ou sans accès à la norme ; droit de la
// rubrique, entités de la session (moteur de recherche : filtres, export CSV et PDF).
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(DesignProject::class);
Session::checkRight(DesignProject::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(DesignProject::class, DesignProject::getTypeName(2));
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(DesignProject::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('designproject');

DesignProject::showOverview();
$params = QueryBuilder::manageParams(DesignProject::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(DesignProject::class, $params, [1, 3, 4, 6, 7, 80]);

Html::footer();
