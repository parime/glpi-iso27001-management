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
use GlpiPlugin\Grcmanager\DataSubjectRequest;

// Issue #1531 : page du RGPD, refusée avec un message clair tant que la norme n'est pas active.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(DataSubjectRequest::class);

// Issue #375 : demandes d'exercice des droits (RGPD). Donnée sensible : droit dédié.
Session::checkRight(DataSubjectRequest::$rightname, READ);

\GlpiPlugin\Grcmanager\Menu::header(
    DataSubjectRequest::class,
    DataSubjectRequest::getTypeName(2),
    DataSubjectRequest::getSearchURL()
);
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(DataSubjectRequest::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('datasubjectrequest');

$params = QueryBuilder::manageParams(DataSubjectRequest::class, $_GET);

\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(DataSubjectRequest::class, $params);

Html::footer();
