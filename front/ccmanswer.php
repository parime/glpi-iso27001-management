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
use GlpiPlugin\Grcmanager\CcmAnswer;
use GlpiPlugin\Grcmanager\CcmCatalog;
use GlpiPlugin\Grcmanager\CcmRegister;
use GlpiPlugin\Grcmanager\Compat\Csrf;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\SupplierQuestionnaireTemplate;

// Issue #1875 : réponses CCM / CAIQ de l'entité active (ou d'une entité de la session qui a un registre),
// un domaine à la fois. Refusé tant que le référentiel est désactivé.
Session::checkRight(CcmAnswer::$rightname, READ);
if (!CcmAnswer::isFrameworkEnabled()) {
    throw new AccessDeniedHttpException();
}

$registers = CcmAnswer::availableRegisters();
$entityId = CcmAnswer::selectedRegister($registers, $_GET['entities_id'] ?? null);
$domain = is_string($_GET['domain'] ?? null) ? $_GET['domain'] : '';

Menu::header(CcmAnswer::class, CcmAnswer::getTypeName(2), CcmAnswer::getSearchURL());
Menu::showSection(CcmAnswer::class);
\GlpiPlugin\Grcmanager\PageHelp::show('ccmanswer');

TemplateRenderer::getInstance()->display('@grcmanager/ccm_register.html.twig', [
    'registers'           => $registers,
    'entity_id'           => $entityId,
    'has_catalog'         => CcmCatalog::items() !== [],
    'overview'            => $entityId === null ? null : CcmRegister::overview($entityId, $domain),
    'answers'             => CcmAnswer::answerLabels(),
    'ownerships'          => CcmAnswer::ownershipLabels(),
    'register_url'        => CcmAnswer::getSearchURL(),
    'form_url'            => CcmAnswer::getFormURL(),
    'export_url'          => CcmAnswer::getExportURL(),
    'config_url'          => CcmRegister::configUrl(),
    'can_create_template' => (bool) SupplierQuestionnaireTemplate::canCreate(),
    'csrf_token'          => Csrf::token(),
    'source'              => CcmRegister::source(),
]);

Html::footer();
