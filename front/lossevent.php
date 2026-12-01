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
use GlpiPlugin\Grcmanager\LossEvent;

// Issue #1183 : base des événements de perte (rubrique Analyses de risques), avec le droit de lire le registre
// des risques, dans les entités de la session.
Session::checkRight(LossEvent::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(LossEvent::class, LossEvent::getTypeName(Session::getPluralNumber()));
\GlpiPlugin\Grcmanager\Menu::showSection(LossEvent::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('lossevent');
LossEvent::showOverview();

$params = QueryBuilder::manageParams(LossEvent::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(LossEvent::class, $params, [1, 3, 4, 5, 6]);

Html::footer();
