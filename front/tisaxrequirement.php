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

declare(strict_types=1);

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\Compat\Csrf;
use GlpiPlugin\Grcmanager\TisaxRequirement;

global $CFG_GLPI;

// Issue #1870 : registre TISAX / VDA ISA de l'entité active (ou d'une entité de la session qui a un
// périmètre). Sous-page de « Réglementations », refusée tant que le référentiel est désactivé.
Session::checkRight(TisaxRequirement::$rightname, READ);
if (!TisaxRequirement::isFrameworkEnabled()) {
    throw new AccessDeniedHttpException();
}

$registers = TisaxRequirement::availableRegisters();
$entityId = TisaxRequirement::selectedRegister($registers, $_GET['entities_id'] ?? null);

\GlpiPlugin\Grcmanager\Menu::header(
    TisaxRequirement::class,
    TisaxRequirement::getTypeName(Session::getPluralNumber()),
    TisaxRequirement::getSearchURL()
);
\GlpiPlugin\Grcmanager\Menu::showSection(TisaxRequirement::class);
\GlpiPlugin\Grcmanager\PageHelp::show('tisaxrequirement');

\Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/tisax_register.html.twig', [
    'registers'        => $registers,
    'entity_id'        => $entityId,
    'dashboard'        => $entityId !== null ? TisaxRequirement::dashboard($entityId) : null,
    'maturities'       => TisaxRequirement::maturityLabels(),
    'answers'          => TisaxRequirement::answerLabels(),
    'target'           => \GlpiPlugin\Grcmanager\Services\Tisax\TisaxRules::TARGET,
    'register_url'     => TisaxRequirement::getSearchURL(),
    'form_url'         => TisaxRequirement::getFormURL(),
    'export_url'       => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/tisaxrequirement.export.php',
    'config_url'       => TisaxRequirement::configUrl(),
    'can_configure'    => (bool) Session::haveRight(\GlpiPlugin\Grcmanager\Install\Installer::RIGHT_NAME, UPDATE),
    'assessment_url'   => \GlpiPlugin\Grcmanager\FrameworkAssessment::getSearchURL()
        . '?framework=' . \GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection::TISAX,
    'csrf_token'       => Csrf::token(),
] + TisaxRequirement::sources());

Html::footer();
