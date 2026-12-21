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
use GlpiPlugin\Grcmanager\Config\Block\FrameworkMappingBlock;
use GlpiPlugin\Grcmanager\FrameworkMapping;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Menu;

/**
 * Issue #1448 : consultation des tables de correspondance entre référentiels (rubrique
 * « Réglementations ») : correspondances d'une exigence dans les deux sens et couples d'une table.
 * Lecture seule ; l'import et la suppression sont des réglages (FrameworkMappingBlock, onglet
 * Référentiels de la configuration).
 */
Session::checkRight(FrameworkMapping::RIGHTNAME, READ);

$title = __('Correspondences between frameworks', 'grcmanager');
Menu::header(FrameworkMapping::MENU_KEY, $title, FrameworkMapping::getPageURL());
Menu::showSection(FrameworkMapping::MENU_KEY);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('frameworkmapping');

$frameworks = FrameworkMapping::availableFrameworks();
$lookup = FrameworkMapping::lookup((string) ($_GET['framework'] ?? ''), (string) ($_GET['code'] ?? ''));
if (!isset($frameworks[$lookup['framework']])) {
    $lookup['framework'] = '';
}

TemplateRenderer::getInstance()->display('@grcmanager/framework_mapping_page.html.twig', ['fm' => [
    'frameworks'    => $frameworks,
    'tables'        => FrameworkMapping::tableRows(),
    'opened'        => FrameworkMapping::opened((int) ($_GET['view'] ?? 0)),
    'lookup'        => $lookup,
    'relationships' => FrameworkMapping::relationshipLabels(),
    'page_url'      => FrameworkMapping::getPageURL(),
    // Lien vers l'import (réglage) pour qui peut ouvrir la configuration du plugin et importer.
    'settings_url'  => Session::haveRight(FrameworkMapping::RIGHTNAME, CREATE)
        && Session::haveRight(Installer::RIGHT_NAME, READ) ? FrameworkMappingBlock::url() : '',
    'preview_rows'  => FrameworkMapping::PREVIEW_ROWS,
]]);

Html::footer();
