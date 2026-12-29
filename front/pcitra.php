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
use GlpiPlugin\Grcmanager\PciTra;

// Issue #1903 : analyses de risque ciblées de PCI DSS (rubrique Réglementations), avec le droit de la
// rubrique, dans les entités de la session ; refusé tant que le référentiel PCI DSS est désactivé.
Session::checkRight(PciTra::RIGHTNAME, READ);
if (!PciTra::isModuleEnabled()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

\GlpiPlugin\Grcmanager\Menu::header(PciTra::class, PciTra::getTypeName(Session::getPluralNumber()));
\GlpiPlugin\Grcmanager\Menu::showSection(PciTra::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('pcitra');
PciTra::showOverview();

$params = QueryBuilder::manageParams(PciTra::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(PciTra::class, $params, [1, 3, 4, 5, 6, 8]);

Html::footer();
