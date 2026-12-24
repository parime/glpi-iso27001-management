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
use GlpiPlugin\Grcmanager\CraProduct;

// Issue #1809 : produits du Cyber Resilience Act (rubrique Réglementations), avec le droit de la
// rubrique, dans les entités de la session ; refusé tant que le référentiel CRA est désactivé.
Session::checkRight(CraProduct::RIGHTNAME, READ);
if (!CraProduct::isModuleEnabled()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

\GlpiPlugin\Grcmanager\Menu::header(CraProduct::class, CraProduct::getTypeName(Session::getPluralNumber()));
\GlpiPlugin\Grcmanager\Menu::showSection(CraProduct::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('craproduct');
CraProduct::showOverview();

$params = QueryBuilder::manageParams(CraProduct::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(CraProduct::class, $params, [1, 3, 4, 6, 7, 8]);

Html::footer();
