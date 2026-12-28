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
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Iso27036Register;
use GlpiPlugin\Grcmanager\Iso27036Relationship;
use GlpiPlugin\Grcmanager\Iso27036Requirement;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\PageHelp;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Risk\Iso27036Catalog;

// Issue #1876 : registre ISO/IEC 27036 de l'entité active (ou d'une entité suivie de la session) et
// étapes de chaque fournisseur suivi. Sous-page de « Gestion > Sécurité des fournisseurs ».
Session::checkRight(Iso27036Requirement::$rightname, READ);
if (!Iso27036Requirement::isFrameworkEnabled()) {
    throw new AccessDeniedHttpException();
}

$registers = Iso27036Requirement::availableRegisters();
$entityId = Iso27036Requirement::selectedRegister($registers, $_GET['entities_id'] ?? null);

Menu::header(Iso27036Requirement::class, 'ISO/IEC 27036', Iso27036Requirement::getSearchURL());
Menu::showSection(Iso27036Requirement::class);
PageHelp::show('iso27036requirement');

TemplateRenderer::getInstance()->display('@grcmanager/iso27036_register.html.twig', [
    'registers'      => $registers,
    'entity_id'      => $entityId,
    'overview'       => $entityId === null ? null : Iso27036Register::overview($entityId),
    'relationships'  => Iso27036Relationship::overview(date('Y-m-d')),
    'register_url'   => Iso27036Requirement::getSearchURL(),
    'export_url'     => Iso27036Requirement::getExportURL(),
    'config_url'     => (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE)
        ? Iso27036Requirement::configUrl() : '',
    'assessment_url' => (bool) FrameworkAssessment::canView()
        ? FrameworkAssessment::getSearchURL() . '?framework=' . FrameworkSelection::ISO27036 : '',
    'sources'        => Iso27036Catalog::SOURCE_URLS,
]);

Html::footer();
