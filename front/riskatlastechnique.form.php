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

// Issue #880 : onglet « MITRE ATLAS » du risque. Rattachement depuis la liste ou par identifiant /
// nom, commentaire et retrait, toujours avec retour sur l'onglet du risque.
use GlpiPlugin\Grcmanager\RiskAtlasTechnique;

// Point d'envoi des formulaires de l'onglet (POST), sans écran propre ; ouvert directement, il
// répond « requête invalide » (même règle que les autres points d'envoi, issue #1114).
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}
// Catalogue désactivé : refusé comme sans droit.
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::checkEnabled(
    \GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection::MITRE_ATLAS
);

$item = new RiskAtlasTechnique();

if (isset($_POST['add'])) {
    $riskId = (int) ($_POST['plugin_grcmanager_risks_id'] ?? 0);
    if (!RiskAtlasTechnique::canEditRisk($riskId)) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $choice = trim((string) ($_POST['free_input'] ?? '')) !== ''
        ? (string) $_POST['free_input']
        : (string) ($_POST['technique'] ?? '');
    if (trim($choice) !== '') {
        RiskAtlasTechnique::addFromInput($riskId, $choice, (string) ($_POST['comment'] ?? ''));
    }
} elseif (isset($_POST['update'])) {
    $item->check((int) $_POST['id'], UPDATE);
    $item->update(['id' => (int) $_POST['id'], 'comment' => (string) ($_POST['comment'] ?? '')]);
} elseif (isset($_POST['purge'])) {
    $item->check((int) $_POST['id'], PURGE);
    $item->delete(['id' => (int) $_POST['id']], true);
}

Html::back();
