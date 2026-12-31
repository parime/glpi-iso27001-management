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
use Glpi\Search\Input\QueryBuilder;
use GlpiPlugin\Grcmanager\Services\DefaultSearchColumns;

// Les pages front sont incluses depuis une méthode du routeur GLPI : $CFG_GLPI n'y est
// visible qu'après une déclaration globale explicite.
global $CFG_GLPI;

Session::checkRight(\GlpiPlugin\Grcmanager\Audit::$rightname, READ);

\GlpiPlugin\Grcmanager\Menu::header(
    \GlpiPlugin\Grcmanager\Audit::class,
    \GlpiPlugin\Grcmanager\Audit::getTypeName(2)
);
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(\GlpiPlugin\Grcmanager\Audit::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('audit');

// ROADMAP.md "Version 1.5" (rapports exportables pour audit externe) : export PDF mis en forme
// (audits + non-conformités/CAPA), en complément de l'export CSV/XLSX déjà natif de
// Search::showList() ci-dessous.
$auditReportURL = $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/audit.report.php';
// Issue #1505 (lot 3) : rapport d'une norme choisie, à partir de deux normes accessibles.
$auditReportMenu = [];
$standardChoices = \GlpiPlugin\Grcmanager\StandardReportFilter::choices();
if (count($standardChoices) > 1) {
    $auditReportMenu[] = ['url' => $auditReportURL, 'label' => __('All my standards', 'grcmanager')];
    foreach ($standardChoices as $standard => $label) {
        $auditReportMenu[] = [
            'url'   => $auditReportURL . '?' . http_build_query([
                \GlpiPlugin\Grcmanager\StandardReportFilter::PARAM => $standard,
            ]),
            'label' => $label,
        ];
    }
}
TemplateRenderer::getInstance()->display('@grcmanager/_list_toolbar.html.twig', [
    'buttons' => [[
        'url'   => $auditReportURL,
        'icon'  => 'ti-file-type-pdf',
        'label' => __('Export PDF', 'grcmanager'),
        'new_tab' => true,
        'menu'  => $auditReportMenu,
    ], [
        // Issue #606 : couverture du programme d'audit (exigences et mesures jamais auditées).
        'url'   => \GlpiPlugin\Grcmanager\AuditChecklist::getCoverageURL(),
        'icon'  => 'ti-chart-dots-3',
        'label' => __('Audit programme coverage', 'grcmanager'),
    ]],
]);

// Same URL-driven search fix as front/risk.php/front/control.php (Search::showList()'s $params
// must be pre-merged with $_GET via QueryBuilder::manageParams(), unlike Search::show() which does
// this internally), see front/risk.php's own docblock for the full rationale.
$params = QueryBuilder::manageParams(\GlpiPlugin\Grcmanager\Audit::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\RegisterGuide::show(\GlpiPlugin\Grcmanager\Audit::class, $params);

\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(
    \GlpiPlugin\Grcmanager\Audit::class,
    $params,
    DefaultSearchColumns::COLUMNS[\GlpiPlugin\Grcmanager\Audit::class]
);

Html::footer();
