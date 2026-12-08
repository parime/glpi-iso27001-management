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

use GlpiPlugin\Grcmanager\BusinessDataEbiosValue;
use GlpiPlugin\Grcmanager\EbiosElement;

// Point d'envoi des formulaires de l'atelier 1 (POST), sans écran propre ; ouvert directement, il
// répond « requête invalide » au lieu de renvoyer vers l'accueil.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

// Issue #1372 : données métier d'une valeur métier EBIOS RM (atelier 1 de l'étude). Ajouter ou
// retirer le lien exige de pouvoir modifier l'étude et de lire la donnée
// (BusinessDataEbiosValue::canManage()).
Session::checkRight(EbiosElement::RIGHTNAME, UPDATE);
Session::checkRight(BusinessDataEbiosValue::$rightname, READ);
$link = new BusinessDataEbiosValue();

if (isset($_POST['add'])) {
    $dataId = (int) ($_POST[BusinessDataEbiosValue::DATA_FIELD] ?? 0);
    $valueId = (int) ($_POST[BusinessDataEbiosValue::VALUE_FIELD] ?? 0);
    if ($dataId > 0 && $valueId > 0 && !BusinessDataEbiosValue::canManage($dataId, $valueId)) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $link->add([
        BusinessDataEbiosValue::DATA_FIELD  => $dataId,
        BusinessDataEbiosValue::VALUE_FIELD => $valueId,
    ]);
} elseif (isset($_POST['purge'])) {
    if (!$link->getFromDB((int) ($_POST['id'] ?? 0))) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
    if (
        !BusinessDataEbiosValue::canManage(
            (int) $link->fields[BusinessDataEbiosValue::DATA_FIELD],
            (int) $link->fields[BusinessDataEbiosValue::VALUE_FIELD]
        )
    ) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $link->delete(['id' => (int) $link->getID()], true);
}

Html::back();
