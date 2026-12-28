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
use GlpiPlugin\Grcmanager\ServiceAgreement;

// Issue #1901 : accords de service par client, dans les entités de la session, avec le droit de la rubrique
// « Réglementations » ; refusé tant que le référentiel ISO/IEC 20000-1 est désactivé.
Session::checkRight(ServiceAgreement::RIGHTNAME, READ);
if (!ServiceAgreement::isModuleEnabled()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

\GlpiPlugin\Grcmanager\Menu::header(ServiceAgreement::class, ServiceAgreement::getTypeName(Session::getPluralNumber()));
\GlpiPlugin\Grcmanager\Menu::showSection(ServiceAgreement::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('serviceagreement');

$params = QueryBuilder::manageParams(ServiceAgreement::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(ServiceAgreement::class, $params, [1, 2, 7, 3, 5, 6, 80]);

Html::footer();
