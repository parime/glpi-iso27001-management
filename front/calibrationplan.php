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
use GlpiPlugin\Grcmanager\CalibrationPlan;
use GlpiPlugin\Grcmanager\Services\Quality\CalibrationRules;

// Issue #1507 (lot 4) : équipements de surveillance et de mesure à échéance (ISO 9001, 7.1.5), page de la
// rubrique « Qualité (ISO 9001) ». Refusée avec un message clair tant que la norme n'est pas active ou sans
// accès à la norme ; droit de la rubrique, entités de la session, types de matériels lisibles.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(CalibrationPlan::class);
Session::checkRight(CalibrationPlan::RIGHTNAME, READ);

$status = (string) ($_GET['status'] ?? '');
if (!in_array($status, CalibrationRules::STATUSES, true)) {
    $status = '';
}

\GlpiPlugin\Grcmanager\Menu::header(
    CalibrationPlan::class,
    CalibrationPlan::getTypeName(2),
    CalibrationPlan::getSearchURL()
);
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(CalibrationPlan::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('calibrationplan');

$all = CalibrationPlan::dueList();
$styles = [];
foreach (CalibrationRules::STATUSES as $key) {
    $styles[$key] = CalibrationRules::statusStyle($key);
}
TemplateRenderer::getInstance()->display('@grcmanager/calibration_due_list.html.twig', [
    'rows'     => $status === '' ? $all : array_values(array_filter(
        $all,
        static fn (array $row): bool => $row['status'] === $status
    )),
    'counts'   => CalibrationPlan::counts($all),
    'labels'   => CalibrationPlan::statusLabels(),
    'styles'   => $styles,
    'status'   => $status,
    'url'      => CalibrationPlan::getSearchURL(),
    'itemtypes' => array_map(
        static fn (string $itemtype): string => $itemtype::getTypeName(2),
        array_values(array_filter(
            CalibrationPlan::ITEMTYPES,
            static fn (string $itemtype): bool => (bool) Session::haveRight($itemtype::$rightname, READ)
        ))
    ),
]);

Html::footer();
