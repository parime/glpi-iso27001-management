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

use GlpiPlugin\Grcmanager\Services\Risk\RiskItemLinkNormalizer;

// Issue #1114 : point d'envoi des formulaires de l'onglet (POST), sans écran propre ; ouvert
// directement, il répond « requête invalide » au lieu de renvoyer vers l'accueil.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

// Pas de $_GET['id'] classique : ce contrôleur n'a pas de formulaire propre (voir
// \GlpiPlugin\Grcmanager\AssetClassification::displayTabContentForItem(), le seul écran qui poste ici),
// il est toujours atteint depuis l'onglet "Classification C/I/D" d'un actif réel, identifié par
// itemtype/items_id (clé composite de ce registre, voir issue #26).
if (!isset($_POST['save'])) {
    Html::back();
}

$itemtype = (string) ($_POST['itemtype'] ?? '');
$itemsId  = (int) ($_POST['items_id'] ?? 0);

// Même validation défensive que \GlpiPlugin\Grcmanager\Risk::syncLinkedAssets() pour son propre lien
// polymorphe (issue #25) : rejette silencieusement un itemtype/items_id qui ne correspond à aucun
// actif réellement liable par ce plugin, plutôt que de faire confiance à un POST forgé pointant
// vers un itemtype arbitraire (ex. `User`, jamais dans la liste des actifs classifiables).
// Issue #377 : applications, instances de bases de données et fournisseurs aussi.
$classifiable = \GlpiPlugin\Grcmanager\AssetClassification::getItemtypes();
if (!RiskItemLinkNormalizer::isLinkable($itemtype, $itemsId, $classifiable)) {
    throw new \Glpi\Exception\Http\NotFoundHttpException();
}

// $itemtype est borné juste au-dessus par la liste blanche des actifs liables (isLinkable()), d'où le
// nosemgrep. can() et non getFromDB() : l'actif doit être visible par l'utilisateur (droit ET entité),
// sinon on classerait un actif d'une entité hors de son périmètre.
$target = new $itemtype(); // nosemgrep
if (!$target->can($itemsId, READ)) {
    throw new \Glpi\Exception\Http\NotFoundHttpException();
}

$existing = \GlpiPlugin\Grcmanager\AssetClassification::getByItem($itemtype, $itemsId);

$levels = [
    'confidentiality' => $_POST['confidentiality'] ?? '',
    'integrity'       => $_POST['integrity'] ?? '',
    'availability'    => $_POST['availability'] ?? '',
    // Issue #177, phase 2 : objectifs de reprise (filtrés par prepareInputFor*()).
    'rto_hours'       => $_POST['rto_hours'] ?? 0,
    'rpo_hours'       => $_POST['rpo_hours'] ?? 0,
    // Issue #887 : environnement et exposition (filtrés par prepareInputFor*()).
    'environment'     => $_POST['environment'] ?? '',
    'exposure'        => $_POST['exposure'] ?? '',
];

$classification = new \GlpiPlugin\Grcmanager\AssetClassification();

if ($existing !== null) {
    Session::checkRight(\GlpiPlugin\Grcmanager\AssetClassification::$rightname, UPDATE);
    $classification->update(array_merge(['id' => $existing['id']], $levels));
} else {
    Session::checkRight(\GlpiPlugin\Grcmanager\AssetClassification::$rightname, CREATE);
    $classification->add(array_merge(['itemtype' => $itemtype, 'items_id' => $itemsId], $levels));
}

\GlpiPlugin\Grcmanager\SavedMessage::back();
