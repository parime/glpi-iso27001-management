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
use GlpiPlugin\Grcmanager\EnsRequirement;

global $CFG_GLPI;

// Issue #1874 : registre ENS de l'entité active (ou d'une entité de la session qui en a un).
// Sous-page de « Réglementations », refusée tant que le référentiel est désactivé.
Session::checkRight(EnsRequirement::$rightname, READ);
if (!EnsRequirement::isFrameworkEnabled()) {
    throw new AccessDeniedHttpException();
}

$registers = EnsRequirement::availableRegisters();
$entityId = EnsRequirement::selectedRegister($registers, $_GET['entities_id'] ?? null);

\GlpiPlugin\Grcmanager\Menu::header(
    EnsRequirement::class,
    EnsRequirement::getTypeName(Session::getPluralNumber()),
    EnsRequirement::getSearchURL()
);
\GlpiPlugin\Grcmanager\Menu::showSection(EnsRequirement::class);
\GlpiPlugin\Grcmanager\PageHelp::show('ensrequirement');

\Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/ens_register.html.twig', [
    'registers'      => $registers,
    'entity_id'      => $entityId,
    'dashboard'      => $entityId !== null ? EnsRequirement::dashboard($entityId) : null,
    'statuses'       => \GlpiPlugin\Grcmanager\Control::getImplementationStatuses(),
    'register_url'   => EnsRequirement::getSearchURL(),
    'form_url'       => EnsRequirement::getFormURL(),
    'export_url'     => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/ensrequirement.export.php',
    'config_url'     => EnsRequirement::configUrl(),
    'can_configure'  => (bool) Session::haveRight(\GlpiPlugin\Grcmanager\Install\Installer::RIGHT_NAME, UPDATE),
    'assessment_url' => \GlpiPlugin\Grcmanager\FrameworkAssessment::getSearchURL()
        . '?framework=' . \GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection::ENS_ES,
    'csrf_token'     => Csrf::token(),
] + EnsRequirement::sources());

Html::footer();
