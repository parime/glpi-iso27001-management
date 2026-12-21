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
use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\FrameworkMapping;
use GlpiPlugin\Grcmanager\FrameworkProjection;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Menu;

/**
 * Issue #1448 : consultation des tables de correspondance entre référentiels (rubrique
 * « Réglementations ») : correspondances d'une exigence dans les deux sens et couples d'une table.
 * L'import et la suppression sont des réglages (FrameworkMappingBlock, onglet Référentiels de la
 * configuration). Lot 2 : projection de l'évaluation d'un référentiel sur un autre (aperçu), et copie
 * sur clic des niveaux déduits dans un référentiel personnalisé (droit de modifier les référentiels
 * personnalisés et accès à l'entité de l'évaluation, vérifiés par FrameworkProjection::copy()). Le
 * jeton CSRF est contrôlé par GLPI sur tout POST.
 */
Session::checkRight(FrameworkMapping::RIGHTNAME, READ);

if (isset($_POST['copy_projection'])) {
    Session::checkRight(CustomFramework::RIGHTNAME, UPDATE);
    $source = (string) ($_POST['projection_source'] ?? '');
    $target = (string) ($_POST['projection_target'] ?? '');
    $codes = array_values(array_map('strval', array_filter((array) ($_POST['codes'] ?? []), 'is_scalar')));
    $copied = FrameworkProjection::copy($source, $target, $codes);
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        __('%d requirement(s) of the assessment filled from the projection.', 'grcmanager'),
        $copied
    )), false, $copied > 0 ? INFO : WARNING);
    Html::redirect(FrameworkMapping::getPageURL(['from' => $source, 'to' => $target]) . '#grc-framework-projection');
}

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

// Projection d'une évaluation (?from=&to=) : référentiels connus seulement.
$sources = FrameworkProjection::sourceFrameworks();
$from = (string) ($_GET['from'] ?? '');
$to = (string) ($_GET['to'] ?? '');
$projection = isset($sources[$from], $frameworks[$to]) ? FrameworkProjection::project($from, $to) : null;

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
], 'projection' => [
    'sources'         => $sources,
    'from'            => isset($sources[$from]) ? $from : '',
    'to'              => isset($frameworks[$to]) ? $to : '',
    'result'          => $projection,
    'source_label'    => $from !== '' ? FrameworkMapping::frameworkLabel($from) : '',
    'target_label'    => $to !== '' ? FrameworkMapping::frameworkLabel($to) : '',
    'levels'          => FrameworkProjection::levelLabels(),
    'custom_statuses' => \GlpiPlugin\Grcmanager\CustomRequirement::getStatuses(),
]]);

Html::footer();
