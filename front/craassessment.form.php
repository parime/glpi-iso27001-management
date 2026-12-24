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
use GlpiPlugin\Grcmanager\CraProduct;

// Point d'envoi du formulaire de l'onglet (POST), sans écran propre ; ouvert directement, il répond
// « requête invalide » (issue #1114).
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

// Issue #1809 : évaluation des exigences de l'Annexe I du CRA pour un produit, depuis l'onglet
// « Évaluation de l'Annexe I ». Droit de modifier le produit, entité comprise (check), vérifié avant
// toute écriture ; jeton CSRF vérifié par GLPI.
$product = new CraProduct();
$productId = (int) ($_POST['plugin_grcmanager_craproducts_id'] ?? 0);
$product->check($productId, UPDATE);

$input = is_array($_POST['assessment'] ?? null) ? $_POST['assessment'] : [];
$refused = CraAssessment::save($productId, $input);
foreach ($refused as $refusal) {
    Session::addMessageAfterRedirect(
        htmlescape(CraAssessment::errorMessage($refusal['code'], $refusal['error'])),
        false,
        ERROR
    );
}
if ($refused === []) {
    Session::addMessageAfterRedirect(htmlescape(__('Assessment saved.', 'grcmanager')));
}
Html::redirect(CraProduct::assessUrl($productId));
