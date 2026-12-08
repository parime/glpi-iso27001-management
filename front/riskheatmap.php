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

use GlpiPlugin\Grcmanager\Services\Risk\RiskHeatmapService;

Session::checkRight(\GlpiPlugin\Grcmanager\Risk::$rightname, READ);

// Issue #1038 : sous-page de la rubrique Risques.
\GlpiPlugin\Grcmanager\Menu::header(
    \GlpiPlugin\Grcmanager\Navigation\Section\RiskSection::HEATMAP,
    __('Risk heatmap', 'grcmanager')
);
\GlpiPlugin\Grcmanager\Menu::showSection(\GlpiPlugin\Grcmanager\Navigation\Section\RiskSection::HEATMAP);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('riskheatmap');

// Each cell links to the risk list, pre-filtered on that exact probability/impact combination
// (search option ids 3/4, see \GlpiPlugin\Grcmanager\Risk::rawSearchOptions()) - the "interactive" half
// of ROADMAP.md "Version 2.2"'s heatmap, so a RSSI can go straight from "5 risks in this cell" to
// the actual list of which risks those are. Built here in plain PHP rather than in the template,
// same reasoning as front/risk.php's own $myRisksURL: this is what the search engine actually
// compares against for a dropdown-typed search option, not a Twig-side concern.
$heatmap = RiskHeatmapService::buildGrid();
foreach ($heatmap as $probability => &$impacts) {
    foreach ($impacts as $impact => &$cell) {
        $cell['url'] = \GlpiPlugin\Grcmanager\Risk::getSearchURL() . '?' . http_build_query([
            'criteria' => [
                ['field' => 3, 'searchtype' => 'equals', 'value' => $probability],
                ['link' => 'AND', 'field' => 4, 'searchtype' => 'equals', 'value' => $impact],
            ],
        ]);
    }
}
unset($impacts, $cell);

\Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/risk_heatmap.html.twig', [
    'heatmap'            => $heatmap,
    'risk_probabilities' => \GlpiPlugin\Grcmanager\Risk::getProbabilities(),
    'risk_impacts'       => \GlpiPlugin\Grcmanager\Risk::getImpacts(),
    // Issue #1069 : niveau écrit dans chaque case, lisible sans la couleur.
    'risk_levels'        => \GlpiPlugin\Grcmanager\Risk::getRiskLevels(),
    'risk_list_url'      => \GlpiPlugin\Grcmanager\Risk::getSearchURL(),
]);
// Issue #871 : trajectoire projetée du registre, d'après les échéances des plans de traitement.
\Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/_risk_trajectory_register.html.twig', [
    'trajectory' => \GlpiPlugin\Grcmanager\RiskTrajectory::registerData(),
]);

Html::footer();
