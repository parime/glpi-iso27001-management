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
use GlpiPlugin\Grcmanager\IsmsChange;

// Issue #1864 : modifications du SMSI (exigence 6.3), page de la rubrique « Non-conformités et
// amélioration ». Droit de la rubrique, entités de la session (moteur de recherche : filtres, export
// CSV et PDF).
Session::checkRight(IsmsChange::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(IsmsChange::class, IsmsChange::getTypeName(2));
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(IsmsChange::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('ismschange');
IsmsChange::showOverview();

$params = QueryBuilder::manageParams(IsmsChange::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(IsmsChange::class, $params, [1, 3, 4, 5, 6, 80]);

Html::footer();
