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
use GlpiPlugin\Grcmanager\GrundschutzObject;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\Services\Grundschutz\GrundschutzProperties;

// Issue #1873 : objets cibles d'IT-Grundschutz des entités de la session ; page refusée tant qu'aucun
// catalogue du BSI n'est importé et activé.
Session::checkRight(GrundschutzObject::RIGHTNAME, READ);
if (!GrundschutzObject::isModuleEnabled()) {
    throw new AccessDeniedHttpException();
}

Menu::header(GrundschutzObject::class, GrundschutzObject::getTypeName(2), GrundschutzObject::getSearchURL());
Menu::showSection(GrundschutzObject::class);
\GlpiPlugin\Grcmanager\PageHelp::show('grundschutzobject');

TemplateRenderer::getInstance()->display('@grcmanager/grundschutz_objects.html.twig', GrundschutzObject::overview() + [
    'can_create'  => GrundschutzObject::canCreate(),
    'form_url'    => GrundschutzObject::getFormURL(),
    'max_rows'    => GrundschutzObject::MAX_ROWS,
    'licence_url' => GrundschutzProperties::LICENCE_URL,
    'library'     => GrundschutzProperties::LIBRARY,
]);

Html::footer();
