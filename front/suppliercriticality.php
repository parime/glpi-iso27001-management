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
use GlpiPlugin\Grcmanager\SupplierCertification;
use GlpiPlugin\Grcmanager\SupplierCriticality;

// Issue #1867 : « Fournisseurs par niveau » (Gestion > Sécurité des fournisseurs). Lecture seule, droit
// des risques fournisseurs ; fournisseurs et risques des entités de la session seulement.
Session::checkRight(SupplierCriticality::RIGHTNAME, READ);

$filter = is_string($_GET['filter'] ?? null) ? $_GET['filter'] : '';
if (!in_array($filter, SupplierCriticality::filters(), true)) {
    $filter = '';
}

\GlpiPlugin\Grcmanager\Menu::header(
    SupplierCriticality::class,
    SupplierCriticality::getTypeName(2),
    SupplierCriticality::getSearchURL()
);
\GlpiPlugin\Grcmanager\Menu::showSection(SupplierCriticality::class);
\GlpiPlugin\Grcmanager\PageHelp::show('suppliercriticality');

$all = SupplierCriticality::overview(SupplierCriticality::today());
$counts = [];
foreach (SupplierCriticality::filters() as $key) {
    $counts[$key] = count(array_filter(
        $all,
        static fn (array $row): bool => SupplierCriticality::matches($row, $key)
    ));
}
TemplateRenderer::getInstance()->display('@grcmanager/supplier_criticality_list.html.twig', [
    'rows'          => array_values(array_filter(
        $all,
        static fn (array $row): bool => SupplierCriticality::matches($row, $filter)
    )),
    'counts'        => $counts,
    'labels'        => SupplierCriticality::filterLabels(),
    'tiers'         => SupplierCriticality::tierInfos(),
    'reviews'       => SupplierCriticality::reviewInfos(),
    'documents'     => SupplierCertification::documentLabels(),
    'filter'        => $filter,
    'url'           => SupplierCriticality::getSearchURL(),
    'suppliers_url' => Supplier::getSearchURL(),
]);

Html::footer();
