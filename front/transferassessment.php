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
use GlpiPlugin\Grcmanager\TransferAssessment;

// Issue #1531 : page du RGPD, refusée avec un message clair tant que la norme n'est pas active.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(TransferAssessment::class);

// Issue #615 : évaluations des transferts hors EEE (rubrique Vie privée), avec le droit du registre
// des traitements, dans les entités de la session.
Session::checkRight(TransferAssessment::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(
    TransferAssessment::class,
    TransferAssessment::getTypeName(Session::getPluralNumber())
);
\GlpiPlugin\Grcmanager\Menu::showSection(TransferAssessment::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('transferassessment');
TransferAssessment::showOverview();

$params = QueryBuilder::manageParams(TransferAssessment::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(TransferAssessment::class, $params, [1, 3, 4, 5, 6, 7, 8]);

Html::footer();
