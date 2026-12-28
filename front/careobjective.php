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

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\CareObjective;
use GlpiPlugin\Grcmanager\Compat\Csrf;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;

// Issue #1883 : registre CaRE de l'entité active (ou d'une entité de la session qui en a un).
// Sous-page de « Réglementations », refusée tant que le référentiel est désactivé.
Session::checkRight(CareObjective::$rightname, READ);
if (!CareObjective::isFrameworkEnabled()) {
    throw new AccessDeniedHttpException();
}

$registers = CareObjective::availableRegisters();
$entityId = CareObjective::selectedRegister($registers, $_GET['entities_id'] ?? null);

\GlpiPlugin\Grcmanager\Menu::header(
    CareObjective::class,
    CareObjective::getTypeName(Session::getPluralNumber()),
    CareObjective::getSearchURL()
);
\GlpiPlugin\Grcmanager\Menu::showSection(CareObjective::class);
\GlpiPlugin\Grcmanager\PageHelp::show('careobjective');

\Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/care_register.html.twig', [
    'registers'      => $registers,
    'entity_id'      => $entityId,
    'dashboard'      => $entityId !== null ? CareObjective::dashboard($entityId) : null,
    'statuses'       => Control::getImplementationStatuses(),
    'register_url'   => CareObjective::getSearchURL(),
    'form_url'       => CareObjective::getFormURL(),
    'export_url'     => CareObjective::pageUrl('.export'),
    'assessment_url' => FrameworkAssessment::getSearchURL() . '?framework=' . FrameworkSelection::CARE,
    'csrf_token'     => Csrf::token(),
] + CareObjective::pageContext());

Html::footer();
