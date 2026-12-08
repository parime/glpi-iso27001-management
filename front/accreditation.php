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
use GlpiPlugin\Grcmanager\Accreditation;

// Issue #547 : liste des homologations de sécurité (rubrique Réglementations) : systèmes homologués,
// en cours et expirés, avec le droit général du plugin, dans les entités de la session.
Session::checkRight(Accreditation::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(Accreditation::class, Accreditation::getTypeName(Session::getPluralNumber()));
\GlpiPlugin\Grcmanager\Menu::showSection(Accreditation::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('accreditation');
Accreditation::showOverview();

$params = QueryBuilder::manageParams(Accreditation::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(Accreditation::class, $params, [1, 3, 4, 6, 5, 7]);

Html::footer();
