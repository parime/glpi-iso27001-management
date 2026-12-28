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
use GlpiPlugin\Grcmanager\Iso27035Requirement;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\PageHelp;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Incident\Iso27035Catalog;
use GlpiPlugin\Grcmanager\Services\Itsm\Iso20000EvidenceRules;
use GlpiPlugin\Grcmanager\Services\Itsm\Iso27035IncidentEvidence;

// Issue #1877 : registre ISO/IEC 27035 de l'entité active (ou d'une entité suivie de la session) et
// indicateurs lus dans le module des incidents. Onglet de « Incidents de sécurité ».
Session::checkRight(Iso27035Requirement::$rightname, READ);
if (!Iso27035Requirement::isFrameworkEnabled()) {
    throw new AccessDeniedHttpException();
}

$registers = Iso27035Requirement::availableRegisters();
$entityId = Iso27035Requirement::selectedRegister($registers, $_GET['entities_id'] ?? null);
$period = Iso20000EvidenceRules::period($_GET['period'] ?? null);

Menu::header(Iso27035Requirement::class, 'ISO/IEC 27035', Iso27035Requirement::getSearchURL());
Menu::showSection(Iso27035Requirement::class);
PageHelp::show('iso27035requirement');

TemplateRenderer::getInstance()->display('@grcmanager/iso27035_register.html.twig', [
    'registers'      => $registers,
    'entity_id'      => $entityId,
    'dashboard'      => $entityId !== null ? Iso27035Requirement::dashboard($entityId) : null,
    'indicators'     => $entityId !== null ? Iso27035IncidentEvidence::compute($period) : [],
    'period'         => $period,
    'periods'        => Iso20000EvidenceRules::PERIODS,
    'register_url'   => Iso27035Requirement::getSearchURL(),
    'export_url'     => Iso27035Requirement::pageUrl('.export.php'),
    'config_url'     => Iso27035Requirement::configUrl(),
    'can_configure'  => (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE),
    'assessment_url' => FrameworkAssessment::getSearchURL() . '?framework=' . FrameworkSelection::ISO27035,
    'sources'        => Iso27035Catalog::SOURCE_URLS,
]);

Html::footer();
