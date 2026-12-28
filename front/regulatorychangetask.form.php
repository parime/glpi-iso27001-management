<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

use GlpiPlugin\Grcmanager\RegulatoryChange;
use GlpiPlugin\Grcmanager\RegulatoryChangeTask;
use GlpiPlugin\Grcmanager\TabLink;

// Issue #1869 : actions d'une évolution réglementaire. Ni menu ni liste propres : ce contrôleur crée les
// actions cochées, ajoute, met à jour ou supprime une action, puis revient sur l'onglet « Actions ». Il
// faut le droit de la rubrique ET pouvoir modifier l'évolution visée (entité comprise) ; jeton CSRF
// vérifié par GLPI.
$changeId = (int) ($_POST[RegulatoryChangeTask::FK] ?? 0);
$change = new RegulatoryChange();
$item = new RegulatoryChangeTask();

if (isset($_POST['create_tasks'])) {
    Session::checkRight(RegulatoryChangeTask::$rightname, CREATE);
    $change->check($changeId, UPDATE);
    if (RegulatoryChangeTask::createFor($change, (array) ($_POST['choices'] ?? [])) === 0) {
        Session::addMessageAfterRedirect(
            htmlescape(__('Tick at least one action to create.', 'grcmanager')),
            false,
            WARNING
        );
    }
} elseif (isset($_POST['add'])) {
    Session::checkRight(RegulatoryChangeTask::$rightname, CREATE);
    $change->check($changeId, UPDATE);
    $item->add([
        RegulatoryChangeTask::FK => $changeId,
        'area'                   => 'other',
        'name'                   => (string) ($_POST['name'] ?? ''),
        'users_id'               => (int) ($_POST['users_id'] ?? 0),
        'date_due'               => (string) ($_POST['date_due'] ?? ''),
    ]);
} elseif (isset($_POST['update'])) {
    Session::checkRight(RegulatoryChangeTask::$rightname, UPDATE);
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $changeId = (int) $item->fields[RegulatoryChangeTask::FK];
    $change->check($changeId, UPDATE);
    $item->update([
        'id'            => $item->getID(),
        'name'          => (string) ($_POST['name'] ?? $item->fields['name']),
        'users_id'      => (int) ($_POST['users_id'] ?? $item->fields['users_id']),
        'date_due'      => (string) ($_POST['date_due'] ?? ($item->fields['date_due'] ?? '')),
        'status'        => (string) ($_POST['status'] ?? $item->fields['status']),
        'justification' => (string) ($_POST['justification'] ?? ($item->fields['justification'] ?? '')),
    ]);
} elseif (isset($_POST['purge'])) {
    Session::checkRight(RegulatoryChangeTask::$rightname, PURGE);
    $item->check((int) ($_POST['id'] ?? 0), PURGE);
    $changeId = (int) $item->fields[RegulatoryChangeTask::FK];
    $change->check($changeId, UPDATE);
    $item->delete(['id' => $item->getID()], true);
} else {
    // Ouverture directe (sans envoi) : retour à la liste des évolutions.
    Session::checkRight(RegulatoryChangeTask::$rightname, READ);
    Html::redirect(RegulatoryChange::getSearchURL());
}

Html::redirect(TabLink::forItem(RegulatoryChange::class, $changeId, RegulatoryChangeTask::class));
