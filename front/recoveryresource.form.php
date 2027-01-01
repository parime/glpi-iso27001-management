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

use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\RecoveryNeeds;
use GlpiPlugin\Grcmanager\RecoveryResource;
use GlpiPlugin\Grcmanager\Services\Continuity\RecoveryNeedsRules;

// Issue #1896 : point d'envoi des formulaires de l'onglet « Ressources de reprise » d'un processus métier
// (POST), sans écran propre ; ouvert directement, il répond « requête invalide ».
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

// Chaque action exige de pouvoir modifier le processus (droit de la continuité et entité).
Session::checkRight(BusinessProcess::$rightname, UPDATE);
$process = new BusinessProcess();
$resource = new RecoveryResource();
$outOfRange = false;

if (isset($_POST['save_levels'])) {
    $process->check((int) ($_POST[RecoveryResource::PROCESS_FIELD] ?? 0), UPDATE);
    $outOfRange = !RecoveryNeeds::saveLevels($process, is_array($_POST['levels'] ?? null) ? $_POST['levels'] : []);
} elseif (isset($_POST['add'])) {
    $process->check((int) ($_POST[RecoveryResource::PROCESS_FIELD] ?? 0), UPDATE);
    $itemtype = is_string($_POST['itemtype'] ?? null) ? $_POST['itemtype'] : '';
    if ($itemtype === '') {
        // Dépendance du processus : « Itemtype:id ».
        $dependency = is_string($_POST['dependency'] ?? null) ? $_POST['dependency'] : '';
        [$itemtype, $itemsId] = explode(':', $dependency, 2) + [1 => 0];
    } else {
        $itemsId = $_POST[RecoveryResource::FREE_ITEMTYPES[$itemtype] ?? 'items_id'] ?? 0;
    }
    // Rien de choisi : simple message (prepareInputForAdd) ; élément illisible : introuvable.
    if ((int) $itemsId > 0 && !RecoveryResource::isAllowed($process, $itemtype, (int) $itemsId)) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
    $resource->add([
        RecoveryResource::PROCESS_FIELD => (int) $process->getID(),
        'itemtype'   => $itemtype,
        'items_id'   => (int) $itemsId,
        'from_hours' => $_POST['from_hours'] ?? 0,
        'comment'    => is_string($_POST['comment'] ?? null) ? $_POST['comment'] : '',
    ]);
} elseif (isset($_POST['purge']) || isset($_POST['save_capacity'])) {
    if (!$resource->getFromDB((int) ($_POST['id'] ?? 0))) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
    $process->check((int) $resource->fields[RecoveryResource::PROCESS_FIELD], UPDATE);
    if (isset($_POST['purge'])) {
        $resource->delete(['id' => (int) $resource->getID()], true);
    } else {
        $locationsId = (int) $resource->fields['items_id'];
        if ($resource->fields['itemtype'] !== Location::class || !RecoveryNeeds::canSetCapacity($locationsId)) {
            throw new \Glpi\Exception\Http\AccessDeniedHttpException();
        }
        $capacity = RecoveryNeedsRules::sanitizeNumber($_POST['capacity'] ?? '', RecoveryNeedsRules::MAX_COUNT);
        $outOfRange = $capacity === null && ($_POST['capacity'] ?? '') !== '';
        if (!$outOfRange) {
            RecoveryNeeds::saveCapacity($process, $locationsId, $capacity);
        }
    }
}
if ($outOfRange) {
    Session::addMessageAfterRedirect(
        htmlescape(__('Values out of range were not saved.', 'grcmanager')),
        false,
        ERROR
    );
} elseif (isset($_POST['save_levels']) || isset($_POST['save_capacity'])) {
    \GlpiPlugin\Grcmanager\SavedMessage::ensure();
}

Html::back();
