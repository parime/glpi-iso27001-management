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
use GlpiPlugin\Grcmanager\ServiceReport;

// Issue #1901 : rapports de service, dans les entités de la session, avec le droit de la rubrique
// « Réglementations » ; refusé tant que le référentiel ISO/IEC 20000-1 est désactivé.
Session::checkRight(ServiceReport::RIGHTNAME, READ);
if (!ServiceReport::isModuleEnabled()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

\GlpiPlugin\Grcmanager\Menu::header(ServiceReport::class, ServiceReport::getTypeName(Session::getPluralNumber()));
\GlpiPlugin\Grcmanager\Menu::showSection(ServiceReport::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('servicereport');

$params = QueryBuilder::manageParams(ServiceReport::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(ServiceReport::class, $params, [1, 2, 3, 4, 5, 80]);

Html::footer();
