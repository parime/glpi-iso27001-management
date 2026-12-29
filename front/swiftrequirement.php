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
use GlpiPlugin\Grcmanager\SwiftRequirement;

global $CFG_GLPI;

// Issue #1886 : registre Swift CSCF de l'entité active (ou d'une entité de la session qui en a un).
// Sous-page de « Réglementations », refusée tant que le référentiel est désactivé.
Session::checkRight(SwiftRequirement::$rightname, READ);
if (!SwiftRequirement::isFrameworkEnabled()) {
    throw new AccessDeniedHttpException();
}

$registers = SwiftRequirement::availableRegisters();
$entityId = SwiftRequirement::selectedRegister($registers, $_GET['entities_id'] ?? null);

\GlpiPlugin\Grcmanager\Menu::header(
    SwiftRequirement::class,
    SwiftRequirement::getTypeName(Session::getPluralNumber()),
    SwiftRequirement::getSearchURL()
);
\GlpiPlugin\Grcmanager\Menu::showSection(SwiftRequirement::class);
\GlpiPlugin\Grcmanager\PageHelp::show('swiftrequirement');

\Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/swift_register.html.twig', [
    'registers'      => $registers,
    'entity_id'      => $entityId,
    'dashboard'      => $entityId !== null ? SwiftRequirement::dashboard($entityId) : null,
    'scopes'         => SwiftRequirement::scopeLabels(),
    'statuses'       => \GlpiPlugin\Grcmanager\Control::getImplementationStatuses(),
    'register_url'   => SwiftRequirement::getSearchURL(),
    'form_url'       => SwiftRequirement::getFormURL(),
    'export_url'     => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/swiftrequirement.export.php',
    'config_url'     => SwiftRequirement::configUrl(),
    'can_configure'  => (bool) Session::haveRight(\GlpiPlugin\Grcmanager\Install\Installer::RIGHT_NAME, UPDATE),
    'assessment_url' => \GlpiPlugin\Grcmanager\FrameworkAssessment::getSearchURL()
        . '?framework=' . \GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection::SWIFT_CSCF,
    'csrf_token'     => Csrf::token(),
] + SwiftRequirement::sources());

Html::footer();
