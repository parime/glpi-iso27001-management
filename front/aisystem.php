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
use GlpiPlugin\Grcmanager\AiSystem;

// Issue #621 : registre des systèmes d'IA (rubrique Réglementation), avec le droit général du
// plugin, dans les entités de la session ; refusé tant que les référentiels AI Act, ISO/IEC 42001 et
// ISO/IEC 23894 sont désactivés (AiSystem::canView()).
Session::checkRight(AiSystem::RIGHTNAME, READ);
if (!AiSystem::isModuleEnabled()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

\GlpiPlugin\Grcmanager\Menu::header(AiSystem::class, AiSystem::getTypeName(Session::getPluralNumber()));
\GlpiPlugin\Grcmanager\Menu::showSection(AiSystem::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('aisystem');
AiSystem::showOverview();

$params = QueryBuilder::manageParams(AiSystem::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(AiSystem::class, $params, [1, 3, 4, 5, 9, 10]);

Html::footer();
