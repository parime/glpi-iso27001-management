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

use Glpi\Application\View\TemplateRenderer;
use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Search\Input\QueryBuilder;
use GlpiPlugin\Grcmanager\DoraTlpt;

// Issue #1893 : tests de pénétration fondés sur la menace (DORA, articles 26 et 27). Droit dédié, référentiel
// DORA activé et établissement désigné, entités de la session.
Session::checkRight(DoraTlpt::RIGHTNAME, READ);
if (!DoraTlpt::canView()) {
    throw new AccessDeniedHttpException();
}

\GlpiPlugin\Grcmanager\Menu::header(DoraTlpt::class, DoraTlpt::getMenuName());
\GlpiPlugin\Grcmanager\Menu::showSection(DoraTlpt::class);
\GlpiPlugin\Grcmanager\PageHelp::show('doratlpt');
TemplateRenderer::getInstance()->display('@grcmanager/dora/tlpt_overview.html.twig', [
    'cycles'  => DoraTlpt::cycles(),
    'add_url' => DoraTlpt::canCreate() ? DoraTlpt::getFormURL() : '',
]);

\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(
    DoraTlpt::class,
    QueryBuilder::manageParams(DoraTlpt::class, $_GET),
    [1, 3, 4, 5, 6, 7, 8]
);

Html::footer();
