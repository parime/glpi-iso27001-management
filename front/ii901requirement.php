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
use GlpiPlugin\Grcmanager\Accreditation;
use GlpiPlugin\Grcmanager\Compat\Csrf;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Ii901Requirement;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;

global $CFG_GLPI;

// Issue #1882 : registre II 901 d'un système (dossier d'homologation accessible). Sous-page de
// « Réglementations », refusée tant que le référentiel est désactivé.
Session::checkRight(Ii901Requirement::$rightname, READ);
if (!Ii901Requirement::isModuleEnabled()) {
    throw new AccessDeniedHttpException();
}

$systems = Ii901Requirement::systems();
$candidates = Ii901Requirement::candidates();
$systemId = Ii901Requirement::selectedSystem($systems, $_GET['system'] ?? null);

\GlpiPlugin\Grcmanager\Menu::header(
    Ii901Requirement::class,
    Ii901Requirement::getTypeName(Session::getPluralNumber()),
    Ii901Requirement::getSearchURL()
);
\GlpiPlugin\Grcmanager\Menu::showSection(Ii901Requirement::class);
\GlpiPlugin\Grcmanager\PageHelp::show('ii901requirement');

\Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/ii901_register.html.twig', [
    'systems'           => $systems,
    'candidates'        => $candidates,
    // Dossier choisi dans le formulaire : celui demandé (lien du dossier d'homologation), sinon aucun.
    'chosen'            => (int) ($_GET['system'] ?? 0),
    'system_id'         => $systemId,
    'dashboard'         => $systemId !== null ? Ii901Requirement::dashboard($systems[$systemId]) : null,
    'profiles'          => Ii901Requirement::profileLabels(),
    'statuses'          => Control::getImplementationStatuses(),
    'can_update'        => Ii901Requirement::canUpdate(),
    'register_url'      => Ii901Requirement::getSearchURL(),
    'form_url'          => Ii901Requirement::getFormURL(),
    'export_url'        => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/ii901requirement.export.php',
    'accreditation_url' => Accreditation::getSearchURL(),
    'assessment_url'    => FrameworkAssessment::getSearchURL() . '?framework=' . FrameworkSelection::II901,
    'csrf_token'        => Csrf::token(),
] + Ii901Requirement::sources());

Html::footer();
