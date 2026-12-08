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

// Ni menu, ni écran de recherche propres : ce contrôleur ne fait qu'ajouter/mettre à jour/supprimer
// une action de traitement pour un risque donné puis revenir sur le formulaire de ce risque, voir
// \GlpiPlugin\Grcmanager\Risk::showTreatmentPlan() (même esprit que front/objectivemeasurement.form.php,
// qui redirige lui aussi vers la fiche de l'item porteur plutôt que vers un getSearchURL() qui
// n'aurait pas de sens ici).
// Issue #1198 : la liste des actions (front/risktreatmentaction.php) ouvre une action par cette
// adresse (?id=) : elle mène à la fiche de son risque, où est le plan de traitement, si l'action
// est visible (droit et entité).
if ($_POST === [] && isset($_GET['id'])) {
    $action = new \GlpiPlugin\Grcmanager\RiskTreatmentAction();
    $action->check((int) $_GET['id'], READ);
    Html::redirect(\GlpiPlugin\Grcmanager\Risk::getFormURLWithID(
        (int) $action->fields['plugin_grcmanager_risks_id']
    ));
}

$riskId      = (int) ($_POST['plugin_grcmanager_risks_id'] ?? 0);
$redirectUrl = \GlpiPlugin\Grcmanager\Risk::getFormURLWithID($riskId);

$item = new \GlpiPlugin\Grcmanager\RiskTreatmentAction();

// Issue #536 : droit ET entité du risque (une action suit l'entité de son risque), et pour une
// action existante celle de l'action elle-même : un risque d'une autre entité reste fermé.
$risk = new \GlpiPlugin\Grcmanager\Risk();
if (isset($_POST['add'])) {
    Session::checkRight(\GlpiPlugin\Grcmanager\Risk::$rightname, CREATE);
    $risk->check($riskId, UPDATE);
    $item->add($_POST);
} elseif (isset($_POST['update'])) {
    Session::checkRight(\GlpiPlugin\Grcmanager\Risk::$rightname, UPDATE);
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $risk->check($riskId, UPDATE);
    $item->update($_POST);
} elseif (isset($_POST['purge'])) {
    Session::checkRight(\GlpiPlugin\Grcmanager\Risk::$rightname, PURGE);
    $item->check((int) ($_POST['id'] ?? 0), PURGE);
    $item->delete($_POST, true);
}

Html::redirect($redirectUrl);
