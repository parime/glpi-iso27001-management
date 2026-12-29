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
use GlpiPlugin\Grcmanager\C5Requirement;
use GlpiPlugin\Grcmanager\Compat\Csrf;

global $CFG_GLPI;

// Issue #1872 : registre BSI C5 de l'entité active (ou d'une entité de la session qui a un rôle).
// Sous-page de « Réglementations », refusée tant que le référentiel est désactivé.
Session::checkRight(C5Requirement::$rightname, READ);
if (!C5Requirement::isFrameworkEnabled()) {
    throw new AccessDeniedHttpException();
}

$registers = C5Requirement::availableRegisters();
$entityId = C5Requirement::selectedRegister($registers, $_GET['entities_id'] ?? null);

\GlpiPlugin\Grcmanager\Menu::header(
    C5Requirement::class,
    C5Requirement::getTypeName(Session::getPluralNumber()),
    C5Requirement::getSearchURL()
);
\GlpiPlugin\Grcmanager\Menu::showSection(C5Requirement::class);
\GlpiPlugin\Grcmanager\PageHelp::show('c5requirement');

\Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/c5_register.html.twig', [
    'registers'      => $registers,
    'entity_id'      => $entityId,
    'dashboard'      => $entityId !== null ? C5Requirement::dashboard($entityId) : null,
    'roles'          => C5Requirement::roleLabels(),
    'statuses'       => \GlpiPlugin\Grcmanager\Control::getImplementationStatuses(),
    'register_url'   => C5Requirement::getSearchURL(),
    'form_url'       => C5Requirement::getFormURL(),
    'export_url'     => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/c5requirement.export.php',
    'config_url'     => C5Requirement::configUrl(),
    'can_configure'  => (bool) Session::haveRight(\GlpiPlugin\Grcmanager\Install\Installer::RIGHT_NAME, UPDATE),
    'assessment_url' => \GlpiPlugin\Grcmanager\FrameworkAssessment::getSearchURL()
        . '?framework=' . \GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection::BSI_C5,
    'csrf_token'     => Csrf::token(),
] + C5Requirement::sources());

Html::footer();
