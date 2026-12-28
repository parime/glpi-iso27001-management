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

use GlpiPlugin\Grcmanager\CraProduct;
use GlpiPlugin\Grcmanager\RedAssessment;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;

// Issue #1879 : évaluation RED (EN 18031) d'un produit du registre CRA, ou liste des produits sans
// identifiant. Droit de lire le produit, entité comprise ; refusé quand le référentiel est désactivé.
Session::checkRight(CraProduct::RIGHTNAME, READ);
FrameworkConfig::checkEnabled(FrameworkSelection::EN18031);

$productId = (int) ($_GET['id'] ?? 0);
$product = new CraProduct();
if ($productId > 0) {
    $product->check($productId, READ);
}

\GlpiPlugin\Grcmanager\Menu::header(CraProduct::class, RedAssessment::getTypeName(), RedAssessment::url());
\GlpiPlugin\Grcmanager\Menu::showSection(CraProduct::class);
\GlpiPlugin\Grcmanager\PageHelp::show('redassessment');
if ($productId > 0) {
    RedAssessment::show($product, max(0, (int) ($_GET['version'] ?? 0)));
} else {
    RedAssessment::showList();
}
Html::footer();
