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
use GlpiPlugin\Grcmanager\Dl125Requirement;

global $CFG_GLPI;

// Issue #1255 : registre NIS2 Portugal (DL n.º 125/2025) de l'entité active (ou d'une entité de la
// session qui a une catégorie), avec sa synthèse et ses exports. Sous-page de « Réglementations ».
// Droit général du plugin, déclinaison Portugal de NIS2 active.
Session::checkRight(Dl125Requirement::$rightname, READ);
if (!Dl125Requirement::isFrameworkEnabled()) {
    throw new AccessDeniedHttpException();
}

$registers = Dl125Requirement::availableRegisters();
$entityId = Dl125Requirement::selectedRegister($registers, $_GET['entities_id'] ?? null);

\GlpiPlugin\Grcmanager\Menu::header(
    \GlpiPlugin\Grcmanager\Navigation\Section\RegulationSection::DL125,
    Dl125Requirement::getTypeName(Session::getPluralNumber()),
    Dl125Requirement::getSearchURL()
);
\GlpiPlugin\Grcmanager\Menu::showSection(\GlpiPlugin\Grcmanager\Navigation\Section\RegulationSection::DL125);

\Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/dl125_register.html.twig', [
    'registers'        => $registers,
    'entity_id'        => $entityId,
    'dashboard'        => $entityId !== null ? Dl125Requirement::dashboard($entityId) : null,
    'categories'       => Dl125Requirement::getCategories(),
    'register_url'     => Dl125Requirement::getSearchURL(),
    'export_url'       => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/dl125requirement.export.php',
    'config_url'       => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/config.php#grcmanager-dl125',
    'can_configure'    => (bool) Session::haveRight(\GlpiPlugin\Grcmanager\Install\Installer::RIGHT_NAME, UPDATE),
    'referentials_url' => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/referentiels.php',
    'assessment_url'   => \GlpiPlugin\Grcmanager\FrameworkAssessment::getSearchURL()
        . '?framework=' . \GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection::DL125_PT,
] + Dl125Requirement::sources());

Html::footer();
