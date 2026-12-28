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
use GlpiPlugin\Grcmanager\Iec62443Requirement;
use GlpiPlugin\Grcmanager\Iec62443Zone;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\PageHelp;

// Issue #1871 : zones et conduits IEC 62443 des entités de la session. Page ouverte depuis le registre,
// dans la même sous-page de « Réglementations » ; refusée tant que le référentiel est désactivé.
Session::checkRight(Iec62443Zone::RIGHTNAME, READ);
if (!Iec62443Zone::isModuleEnabled()) {
    throw new AccessDeniedHttpException();
}

Menu::header(Iec62443Requirement::class, Iec62443Zone::getTypeName(2), Iec62443Zone::getSearchURL());
Menu::showSection(Iec62443Requirement::class);
PageHelp::show('iec62443zone');

$twig = TemplateRenderer::getInstance();
$twig->display('@grcmanager/_iec62443_views.html.twig', [
    'active'       => 'zones',
    'register_url' => Iec62443Requirement::getSearchURL(),
    'zones_url'    => Iec62443Zone::getSearchURL(),
]);
$twig->display('@grcmanager/iec62443_zones.html.twig', Iec62443Zone::overview() + [
    'can_create' => Iec62443Zone::canCreate(),
    'form_url'   => Iec62443Zone::getFormURL(),
    'max_rows'   => Iec62443Zone::MAX_ROWS,
]);

Html::footer();
