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

// Point d'envoi des formulaires des onglets (POST), sans écran propre ; ouvert directement, il
// répond « requête invalide » au lieu de renvoyer vers l'accueil.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

// Issue #1329 : donnée métier utilisée par un processus (onglet « Processus métier » de la donnée,
// onglet « Données métier » du processus). Ajouter ou retirer le lien exige de pouvoir modifier la
// donnée ou le processus, et de lire l'autre (BusinessDataProcess::canManage()).
Session::checkRight(\GlpiPlugin\Grcmanager\BusinessDataProcess::$rightname, UPDATE);
$link = new \GlpiPlugin\Grcmanager\BusinessDataProcess();

if (isset($_POST['add'])) {
    $dataId = (int) ($_POST[\GlpiPlugin\Grcmanager\BusinessDataProcess::DATA_FIELD] ?? 0);
    $processId = (int) ($_POST[\GlpiPlugin\Grcmanager\BusinessDataProcess::PROCESS_FIELD] ?? 0);
    if ($dataId > 0 && $processId > 0 && !\GlpiPlugin\Grcmanager\BusinessDataProcess::canManage($dataId, $processId)) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $link->add([
        \GlpiPlugin\Grcmanager\BusinessDataProcess::DATA_FIELD    => $dataId,
        \GlpiPlugin\Grcmanager\BusinessDataProcess::PROCESS_FIELD => $processId,
        'data_usage' => (string) ($_POST['data_usage'] ?? ''),
        'comment'    => (string) ($_POST['comment'] ?? ''),
    ]);
} elseif (isset($_POST['purge'])) {
    if (!$link->getFromDB((int) ($_POST['id'] ?? 0))) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
    if (
        !\GlpiPlugin\Grcmanager\BusinessDataProcess::canManage(
            (int) $link->fields[\GlpiPlugin\Grcmanager\BusinessDataProcess::DATA_FIELD],
            (int) $link->fields[\GlpiPlugin\Grcmanager\BusinessDataProcess::PROCESS_FIELD]
        )
    ) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $link->delete(['id' => (int) $link->getID()], true);
}

Html::back();
