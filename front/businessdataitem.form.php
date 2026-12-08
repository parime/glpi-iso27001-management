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

// Point d'envoi des formulaires de l'onglet (POST), sans écran propre ; ouvert directement, il
// répond « requête invalide » au lieu de renvoyer vers l'accueil.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

// Issue #1329 : éléments qui stockent ou traitent une donnée métier (onglet « Stockage et
// traitement »). Lier ou retirer un élément exige de pouvoir modifier la donnée (droit et entité) ;
// lier exige aussi de pouvoir lire l'élément (BusinessDataItem::prepareInputForAdd()).
Session::checkRight(\GlpiPlugin\Grcmanager\BusinessData::$rightname, UPDATE);
$data = new \GlpiPlugin\Grcmanager\BusinessData();
$link = new \GlpiPlugin\Grcmanager\BusinessDataItem();

if (isset($_POST['add'])) {
    $data->check((int) ($_POST[\GlpiPlugin\Grcmanager\BusinessDataItem::DATA_FIELD] ?? 0), UPDATE);
    $itemtype = (string) ($_POST['itemtype'] ?? '');
    $itemsId = (int) ($_POST['items_id'] ?? 0);
    // Élément d'un type liable et lisible par la personne (droit et entité), sinon introuvable pour elle.
    if (in_array($itemtype, \GlpiPlugin\Grcmanager\BusinessDataItem::getItemtypes(), true) && $itemsId > 0) {
        // $itemtype est borné par la liste blanche des types liables juste avant l'instanciation.
        // nosemgrep: php.lang.security.injection.tainted-object-instantiation.tainted-object-instantiation
        $item = new $itemtype();
        if (!$item->getFromDB($itemsId) || !$item->canViewItem()) {
            throw new \Glpi\Exception\Http\NotFoundHttpException();
        }
    }
    $link->add([
        \GlpiPlugin\Grcmanager\BusinessDataItem::DATA_FIELD => (int) $data->getID(),
        'itemtype' => $itemtype,
        'items_id' => $itemsId,
        'role'     => (string) ($_POST['role'] ?? ''),
        'comment'  => (string) ($_POST['comment'] ?? ''),
    ]);
} elseif (isset($_POST['purge'])) {
    if (!$link->getFromDB((int) ($_POST['id'] ?? 0))) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
    $data->check((int) $link->fields[\GlpiPlugin\Grcmanager\BusinessDataItem::DATA_FIELD], UPDATE);
    $link->delete(['id' => (int) $link->getID()], true);
}

Html::back();
