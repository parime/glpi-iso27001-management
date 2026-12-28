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
use GlpiPlugin\Grcmanager\AiDataset;
use GlpiPlugin\Grcmanager\Menu;

// Issue #1892 : jeux de données d'IA (rubrique Réglementations, groupe Intelligence artificielle), avec les
// droits et l'activation du registre des systèmes d'IA, dans les entités de la session.
Session::checkRight(AiDataset::RIGHTNAME, READ);
if (!AiDataset::canView()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

Menu::header(AiDataset::class, AiDataset::getTypeName(Session::getPluralNumber()));
Menu::showSection(AiDataset::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('aidataset');
AiDataset::showOverview();

$params = QueryBuilder::manageParams(AiDataset::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(AiDataset::class, $params, [1, 6, 7, 8, 10, 11, 3]);

Html::footer();
