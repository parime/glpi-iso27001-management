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
use GlpiPlugin\Grcmanager\CeRequirement;
use GlpiPlugin\Grcmanager\Compat\Csrf;

global $CFG_GLPI;

// Issue #1884 : registre Cyber Essentials de l'entité active (ou d'une entité de la session qui en a un).
// Sous-page de « Réglementations », refusée tant que le référentiel est désactivé.
Session::checkRight(CeRequirement::$rightname, READ);
if (!CeRequirement::isFrameworkEnabled()) {
    throw new AccessDeniedHttpException();
}

$registers = CeRequirement::availableRegisters();
$entityId = CeRequirement::selectedRegister($registers, $_GET['entities_id'] ?? null);

\GlpiPlugin\Grcmanager\Menu::header(
    CeRequirement::class,
    CeRequirement::getTypeName(Session::getPluralNumber()),
    CeRequirement::getSearchURL()
);
\GlpiPlugin\Grcmanager\Menu::showSection(CeRequirement::class);
\GlpiPlugin\Grcmanager\PageHelp::show('cerequirement');

\Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/ce_register.html.twig', [
    'registers'      => $registers,
    'entity_id'      => $entityId,
    'dashboard'      => $entityId !== null ? CeRequirement::dashboard($entityId) : null,
    'scopes'         => CeRequirement::scopeLabels(),
    'statuses'       => \GlpiPlugin\Grcmanager\Control::getImplementationStatuses(),
    'register_url'   => CeRequirement::getSearchURL(),
    'form_url'       => CeRequirement::getFormURL(),
    'export_url'     => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/cerequirement.export.php',
    'config_url'     => CeRequirement::configUrl(),
    'can_configure'  => (bool) Session::haveRight(\GlpiPlugin\Grcmanager\Install\Installer::RIGHT_NAME, UPDATE),
    'assessment_url' => \GlpiPlugin\Grcmanager\FrameworkAssessment::getSearchURL()
        . '?framework=' . \GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection::CYBER_ESSENTIALS,
    'csrf_token'     => Csrf::token(),
] + CeRequirement::sources());

Html::footer();
