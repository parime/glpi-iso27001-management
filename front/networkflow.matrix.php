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
use GlpiPlugin\Grcmanager\Services\Network\NetworkFlowMatrix;

// Issue #144, phase 3 : vue zone × zone (ou site × site) de la matrice des flux. Registre sensible.
Session::checkRight(\GlpiPlugin\Grcmanager\NetworkFlow::$rightname, READ);

$group = in_array($_GET['group'] ?? '', [NetworkFlowMatrix::GROUP_PREFIX, NetworkFlowMatrix::GROUP_SITE], true)
    ? (string) $_GET['group']
    : NetworkFlowMatrix::GROUP_ZONE;
$source = isset($_GET['src']) ? (string) $_GET['src'] : null;
$destination = isset($_GET['dst']) ? (string) $_GET['dst'] : null;
// Issue #832 : vue limitée aux flux d'un site (lieu GLPI et ses sous-lieux).
$site = max(0, (int) ($_GET['site'] ?? 0));
$data = \GlpiPlugin\Grcmanager\NetworkFlow::matrixData($group, $source, $destination, $site);

$title = __('Zone matrix', 'grcmanager');
\GlpiPlugin\Grcmanager\Menu::header(
    \GlpiPlugin\Grcmanager\NetworkFlow::class,
    $title,
    \GlpiPlugin\Grcmanager\NetworkFlow::getSearchURL()
);
\GlpiPlugin\Grcmanager\Menu::showSection(\GlpiPlugin\Grcmanager\NetworkFlow::class);
TemplateRenderer::getInstance()->display('@grcmanager/network_flow_matrix.html.twig', $data + [
    'title'          => $title,
    'group'          => $group,
    'groups'         => [
        NetworkFlowMatrix::GROUP_ZONE   => __('Zone × zone', 'grcmanager'),
        NetworkFlowMatrix::GROUP_PREFIX => __('Site × site (zone name prefix)', 'grcmanager'),
        NetworkFlowMatrix::GROUP_SITE   => __('Site × site (GLPI location)', 'grcmanager'),
    ],
    'site'           => $site,
    'site_dropdown'  => Location::dropdown([
        'name'       => 'site',
        'value'      => $site,
        'entity'     => -1,
        'width'      => '260px',
        'aria_label' => __('Site', 'grcmanager'),
        'emptylabel' => __('All sites', 'grcmanager'),
        // Filtre de lecture : ni création de lieu ni infobulle.
        'addicon'    => false,
        'comments'   => false,
        'display'    => false,
    ]),
    'max_zones'      => NetworkFlowMatrix::MAX_ZONES,
    'level_blocking' => NetworkFlowMatrix::LEVEL_BLOCKING,
    'level_warning'  => NetworkFlowMatrix::LEVEL_WARNING,
    'source'         => $source,
    'destination'    => $destination,
    'matrix_url'     => \GlpiPlugin\Grcmanager\NetworkFlow::getMatrixURL(),
    'list_url'       => \GlpiPlugin\Grcmanager\NetworkFlow::getSearchURL(),
]);
Html::footer();
