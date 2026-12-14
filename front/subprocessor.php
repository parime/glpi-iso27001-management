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
use GlpiPlugin\Grcmanager\SubProcessor;

// Issue #1531 : page du RGPD, refusée avec un message clair tant que la norme n'est pas active.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(SubProcessor::class);

// Issue #615 : sous-traitants ultérieurs des fournisseurs (rubrique Vie privée), avec le droit du
// registre des traitements, dans les entités de la session.
Session::checkRight(SubProcessor::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(SubProcessor::class, SubProcessor::getTypeName(Session::getPluralNumber()));
\GlpiPlugin\Grcmanager\Menu::showSection(SubProcessor::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('subprocessor');

$params = QueryBuilder::manageParams(SubProcessor::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(SubProcessor::class, $params, [1, 3, 4, 5, 6, 7, 8]);

Html::footer();
