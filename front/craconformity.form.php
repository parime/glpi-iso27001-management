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

use GlpiPlugin\Grcmanager\CraAssessment;
use GlpiPlugin\Grcmanager\CraConformity;
use GlpiPlugin\Grcmanager\CraDeclaration;
use GlpiPlugin\Grcmanager\CraProduct;
use GlpiPlugin\Grcmanager\CraTechnicalFile;

// Point d'envoi des onglets (POST), sans écran propre ; ouvert directement, il répond « requête
// invalide » (issue #1114).
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

// Issue #1895 : classe, procédure, documentation technique et déclaration d'un produit du Cyber
// Resilience Act. Droit de modifier le produit, entité comprise (check), vérifié avant toute écriture ;
// refusé quand le référentiel est désactivé ; jeton CSRF vérifié par GLPI.
Session::checkRight(CraProduct::RIGHTNAME, UPDATE);
if (!CraProduct::isModuleEnabled()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
$product = new CraProduct();
$productId = (int) ($_POST['plugin_grcmanager_craproducts_id'] ?? 0);
$product->check($productId, UPDATE);

$url = CraDeclaration::tabUrl($productId);
$saved = false;
if (isset($_POST['save_conformity'])) {
    $url = CraConformity::tabUrl($productId);
    $saved = CraConformity::save($product, $_POST);
} elseif (isset($_POST['save_sections'])) {
    $url = CraTechnicalFile::tabUrl($productId);
    $refused = CraTechnicalFile::save($productId, is_array($_POST['sections'] ?? null) ? $_POST['sections'] : []);
    foreach ($refused as $refusal) {
        CraConformity::refuse(CraAssessment::errorMessage($refusal['code'], $refusal['error']));
    }
    $saved = $refused === [];
} elseif (isset($_POST['save_declaration'])) {
    $saved = CraDeclaration::save($product, $_POST);
} elseif (isset($_POST['save_dates'])) {
    $saved = CraDeclaration::saveDates($product, $_POST);
} elseif (isset($_POST['approve'])) {
    $saved = CraDeclaration::approve($product, (string) ($_POST['fingerprint'] ?? ''));
} elseif (isset($_POST['reopen'])) {
    $saved = CraDeclaration::reopen($product);
}
if ($saved) {
    Session::addMessageAfterRedirect(htmlescape(__('Saved.', 'grcmanager')));
}
Html::redirect($url);
