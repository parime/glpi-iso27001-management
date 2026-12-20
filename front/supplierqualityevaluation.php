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
use GlpiPlugin\Grcmanager\Services\Quality\SupplierQualityRules;
use GlpiPlugin\Grcmanager\SupplierQualityEvaluation;

// Issue #1507 (lot 7) : fournisseurs évalués sur les critères qualité (ISO 9001, 8.4), page de la rubrique
// « Qualité (ISO 9001) ». Refusée avec un message clair tant que la norme n'est pas active ou sans accès à
// la norme ; droit de la rubrique, lecture des fournisseurs, entités de la session.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(SupplierQualityEvaluation::class);
Session::checkRight(SupplierQualityEvaluation::RIGHTNAME, READ);
Session::checkRight(Supplier::$rightname, READ);

$status = (string) ($_GET['status'] ?? '');
if (!in_array($status, SupplierQualityRules::STATUSES, true)) {
    $status = '';
}

\GlpiPlugin\Grcmanager\Menu::header(
    SupplierQualityEvaluation::class,
    SupplierQualityEvaluation::getTypeName(2),
    SupplierQualityEvaluation::getSearchURL()
);
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(SupplierQualityEvaluation::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('supplierqualityevaluation');

$all = SupplierQualityEvaluation::supplierList();
$styles = [];
foreach (SupplierQualityRules::STATUSES as $key) {
    $styles[$key] = SupplierQualityRules::statusStyle($key);
}
TemplateRenderer::getInstance()->display('@grcmanager/supplier_quality_list.html.twig', [
    'rows'          => $status === '' ? $all : array_values(array_filter(
        $all,
        static fn (array $row): bool => $row['status'] === $status
    )),
    'counts'        => SupplierQualityEvaluation::counts($all),
    'labels'        => SupplierQualityEvaluation::statusLabels(),
    'styles'        => $styles,
    'status'        => $status,
    'url'           => SupplierQualityEvaluation::getSearchURL(),
    'suppliers_url' => Supplier::getSearchURL(),
]);

Html::footer();
