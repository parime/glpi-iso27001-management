<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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
use GlpiPlugin\Grcmanager\RegulatoryChange;
use GlpiPlugin\Grcmanager\RegulatoryFeedItem;

// Issue #1869 : veille réglementaire (mesure A.5.31, exigence 4.2), page de la rubrique
// « Réglementations ». Droit de la rubrique, entités de la session.
Session::checkRight(RegulatoryChange::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(RegulatoryChange::class, RegulatoryChange::getMenuName());
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(RegulatoryChange::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('regulatorychange');
RegulatoryChange::showOverview();
RegulatoryFeedItem::showInbox(($_GET['feed'] ?? '') === RegulatoryFeedItem::STATUS_DISMISSED);

$params = QueryBuilder::manageParams(RegulatoryChange::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(RegulatoryChange::class, $params, [1, 3, 4, 5, 8, 9, 10, 80]);

Html::footer();
