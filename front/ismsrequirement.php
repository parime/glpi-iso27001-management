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

Session::checkRight(\GlpiPlugin\Grcmanager\IsmsRequirement::$rightname, READ);
// Issue #403 : écran propre à ISO 27001, refusé quand ce référentiel est désactivé.
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::checkEnabled(
    \GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection::ISO27001
);
// Issue #1567 : refusé aussi quand ISO 27001 n'est pas une norme active, avec un message qui la nomme.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(\GlpiPlugin\Grcmanager\IsmsRequirement::class);

\GlpiPlugin\Grcmanager\Menu::header(
    \GlpiPlugin\Grcmanager\IsmsRequirement::class,
    \GlpiPlugin\Grcmanager\IsmsRequirement::getTypeName(2)
);
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(\GlpiPlugin\Grcmanager\IsmsRequirement::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('ismsrequirement');

// Issue #113 : en-tête explicatif + barre de complétude du SMSI (articles 4 à 10), au-dessus de la
// liste standard. Une seule barre empilée : conforme / en cours / non commencé.
$completion = \GlpiPlugin\Grcmanager\IsmsRequirement::getCompletion();
$total      = max(1, $completion['total']);
$statusLabels = \GlpiPlugin\Grcmanager\IsmsRequirement::getStatuses();
$bars = [];
$barColors = ['compliant' => 'bg-green', 'in_progress' => 'bg-blue', 'not_started' => 'bg-secondary'];
foreach ($barColors as $status => $color) {
    $bars[] = [
        'color' => $color,
        'width' => round(100 * $completion[$status] / $total, 1),
        'label' => $statusLabels[$status] ?? $status,
    ];
}
$statuses = [];
foreach (array_keys($statusLabels) as $status) {
    $statuses[] = [
        'badge_html' => \GlpiPlugin\Grcmanager\IsmsRequirement::statusBadge($status),
        'count'      => $completion[$status],
    ];
}
global $CFG_GLPI;
TemplateRenderer::getInstance()->display('@grcmanager/isms_requirement_list_header.html.twig', [
    'report_url' => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/control.report.php',
    'completion' => $completion,
    'bars'       => $bars,
    'statuses'   => $statuses,
]);

$params = QueryBuilder::manageParams(\GlpiPlugin\Grcmanager\IsmsRequirement::class, $_GET);

\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(
    \GlpiPlugin\Grcmanager\IsmsRequirement::class,
    $params,
    DefaultSearchColumns::COLUMNS[\GlpiPlugin\Grcmanager\IsmsRequirement::class]
);

Html::footer();
