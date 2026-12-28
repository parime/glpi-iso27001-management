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
use GlpiPlugin\Grcmanager\Compat\Csrf;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Iec62443Requirement;
use GlpiPlugin\Grcmanager\Iec62443Zone;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;

// Issue #1871 : registre IEC 62443 de l'entité active (ou d'une entité de la session qui le suit).
// Sous-page de « Réglementations », refusée tant que le référentiel est désactivé.
Session::checkRight(Iec62443Requirement::$rightname, READ);
if (!Iec62443Requirement::isFrameworkEnabled()) {
    throw new AccessDeniedHttpException();
}

$registers = Iec62443Requirement::availableRegisters();
$entityId = Iec62443Requirement::selectedRegister($registers, $_GET['entities_id'] ?? null);
$url = Iec62443Requirement::getSearchURL();

Menu::header(Iec62443Requirement::class, Iec62443Requirement::getTypeName(Session::getPluralNumber()), $url);
Menu::showSection(Iec62443Requirement::class);
\GlpiPlugin\Grcmanager\PageHelp::show('iec62443requirement');

\Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/_iec62443_views.html.twig', [
    'active' => 'requirements', 'register_url' => $url, 'zones_url' => Iec62443Zone::getSearchURL(),
]);
\Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/iec62443_register.html.twig', [
    'registers'      => $registers,
    'entity_id'      => $entityId,
    'dashboard'      => $entityId !== null ? Iec62443Requirement::dashboard($entityId) : null,
    'statuses'       => Control::getImplementationStatuses(),
    'register_url'   => $url,
    'form_url'       => Iec62443Requirement::getFormURL(),
    'export_url'     => Iec62443Requirement::exportUrl(),
    'assessment_url' => FrameworkAssessment::getSearchURL() . '?framework=' . FrameworkSelection::IEC62443,
    'csrf_token'     => Csrf::token(),
] + Iec62443Requirement::context());

Html::footer();
