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
use GlpiPlugin\Grcmanager\EntrustedProperty;

// Issue #1691 : biens appartenant aux clients ou aux prestataires externes (ISO 9001, 8.5.3), page de la
// rubrique « Qualité (ISO 9001) ». Refusée avec un message clair tant que la norme n'est pas active ou sans
// accès à la norme ; droit de la rubrique, entités de la session (moteur de recherche : filtres, exports).
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(EntrustedProperty::class);
Session::checkRight(EntrustedProperty::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(EntrustedProperty::class, EntrustedProperty::getTypeName(2));
\GlpiPlugin\Grcmanager\Menu::showSection(EntrustedProperty::class);
\GlpiPlugin\Grcmanager\PageHelp::show('entrustedproperty');

EntrustedProperty::showOverview();
$params = QueryBuilder::manageParams(EntrustedProperty::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(EntrustedProperty::class, $params, [1, 3, 4, 5, 6, 8, 80]);

Html::footer();
