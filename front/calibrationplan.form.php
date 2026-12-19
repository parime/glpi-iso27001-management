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

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\CalibrationPlan;

// Issue #1507 (lot 4) : saisie de l'onglet « Étalonnage » d'un matériel (plan, étalonnages, non-conformité).
// Norme ISO 9001 active et accessible, droit de la rubrique « Qualité » (lecture, puis création,
// modification ou suppression selon l'action, dans l'entité du plan : check() du cœur), lecture du
// matériel. Le jeton CSRF est contrôlé par GLPI sur tout POST.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(CalibrationPlan::class);
Session::checkRight(CalibrationPlan::RIGHTNAME, READ);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Html::redirect(CalibrationPlan::getSearchURL());
}

// Type de matériel repris de la liste autorisée (jamais la valeur reçue telle quelle).
$index = array_search((string) ($_POST['itemtype'] ?? ''), CalibrationPlan::ITEMTYPES, true);
if ($index === false) {
    throw new AccessDeniedHttpException();
}
$itemtype = CalibrationPlan::ITEMTYPES[$index];
$asset = getItemForItemtype($itemtype);
if (
    !$asset instanceof CommonDBTM
    || !$asset->getFromDB((int) ($_POST['items_id'] ?? 0))
    || !CalibrationPlan::canViewAsset($asset)
) {
    throw new AccessDeniedHttpException();
}
$plan = CalibrationPlan::forAsset($itemtype, (int) $asset->getID());

if (isset($_POST['save_plan'])) {
    if ($plan === null) {
        // Entité du futur plan : celle du matériel (check() lit le tableau par référence).
        $input = [
            'entities_id'  => (int) $asset->fields['entities_id'],
            'is_recursive' => (int) ($asset->fields['is_recursive'] ?? 0),
        ];
        (new CalibrationPlan())->check(-1, CREATE, $input);
    } else {
        $plan->check((int) $plan->getID(), UPDATE);
    }
    if (CalibrationPlan::savePlan($asset, $_POST) > 0) {
        Session::addMessageAfterRedirect(htmlescape(__('Calibration plan saved.', 'grcmanager')));
    }
    Html::back();
}

if ($plan === null) {
    throw new AccessDeniedHttpException();
}
$recordId = (int) ($_POST['records_id'] ?? 0);

if (isset($_POST['add_record'])) {
    $plan->check((int) $plan->getID(), UPDATE);
    if (CalibrationPlan::addRecord($plan, $_POST) > 0) {
        Session::addMessageAfterRedirect(htmlescape(__('Calibration recorded.', 'grcmanager')));
    }
} elseif (isset($_POST['delete_record'])) {
    $plan->check((int) $plan->getID(), UPDATE);
    CalibrationPlan::deleteRecord($plan, $recordId);
} elseif (isset($_POST['create_nonconformity'])) {
    $plan->check((int) $plan->getID(), UPDATE);
    $ncId = CalibrationPlan::createNonconformity($plan, $recordId);
    if ($ncId > 0) {
        Session::addMessageAfterRedirect(htmlescape(__('Nonconformity created.', 'grcmanager')));
        Html::redirect(\GlpiPlugin\Grcmanager\Nonconformity::getFormURLWithID($ncId));
    }
} elseif (isset($_POST['purge_plan'])) {
    $plan->check((int) $plan->getID(), PURGE);
    $plan->delete(['id' => (int) $plan->getID()], true);
}
Html::back();
