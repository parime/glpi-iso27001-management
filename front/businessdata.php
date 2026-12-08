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
use GlpiPlugin\Grcmanager\BusinessData;

// Issue #1329 : registre des données métier (Assistance > Crise et continuité), avec le droit de la
// continuité, dans les entités de la session.
Session::checkRight(BusinessData::$rightname, READ);

\GlpiPlugin\Grcmanager\Menu::header(
    BusinessData::class,
    BusinessData::getTypeName(Session::getPluralNumber()),
    BusinessData::getSearchURL()
);
\GlpiPlugin\Grcmanager\Menu::showSection(BusinessData::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('businessdata');

$params = QueryBuilder::manageParams(BusinessData::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(BusinessData::class, $params, [1, 3, 5, 6, 7, 8, 9, 80]);

Html::footer();
