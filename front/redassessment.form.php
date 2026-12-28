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

// Point d'envoi des formulaires de front/redassessment.php (POST) ; ouvert directement, il répond
// « requête invalide » (issue #1114).
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

// Issue #1879 : droit de modifier le produit, entité comprise (check), vérifié avant toute écriture ;
// refusé quand le référentiel est désactivé ; jeton CSRF vérifié par GLPI.
Session::checkRight(CraProduct::RIGHTNAME, UPDATE);
FrameworkConfig::checkEnabled(FrameworkSelection::EN18031);
$product = new CraProduct();
$productId = (int) ($_POST['plugin_grcmanager_craproducts_id'] ?? 0);
$product->check($productId, UPDATE);

$saved = match (true) {
    isset($_POST['save_parts'])   => RedAssessment::saveParts($product, (array) ($_POST['parts'] ?? [])),
    isset($_POST['save_answers']) => RedAssessment::saveAnswers($product, (array) ($_POST['answers'] ?? [])),
    isset($_POST['approve'])      => RedAssessment::approve($product, (string) ($_POST['fingerprint'] ?? '')),
    isset($_POST['reopen'])       => RedAssessment::reopen($product),
    default                       => false,
};
if ($saved) {
    Session::addMessageAfterRedirect(htmlescape(__('Saved.', 'grcmanager')));
}
Html::redirect(RedAssessment::url($productId));
