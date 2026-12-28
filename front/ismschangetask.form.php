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

// Issue #1864 : tâches de mise à jour d'une modification du SMSI (analyse d'impact). Ni menu ni liste
// propres : ce contrôleur crée les tâches des domaines cochés, ajoute, met à jour ou supprime une
// tâche, puis revient sur l'onglet « Analyse d'impact » de la modification. Il faut le droit de la
// rubrique ET pouvoir modifier la modification visée (entité comprise) ; jeton CSRF vérifié par GLPI.
use GlpiPlugin\Grcmanager\IsmsChange;
use GlpiPlugin\Grcmanager\IsmsChangeTask;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsChangeRules;
use GlpiPlugin\Grcmanager\TabLink;

$changeId = (int) ($_POST[IsmsChangeTask::FK] ?? 0);
$change = new IsmsChange();
$item = new IsmsChangeTask();

if (isset($_POST['create_tasks'])) {
    Session::checkRight(IsmsChangeTask::$rightname, CREATE);
    $change->check($changeId, UPDATE);
    $existing = array_map(
        static fn (array $task): string => IsmsChangeRules::area($task['area']),
        IsmsChangeTask::forChange($changeId)
    );
    $created = 0;
    foreach (IsmsChangeRules::areasToCreate((array) ($_POST['areas'] ?? []), $existing) as $area) {
        if ($item->add([IsmsChangeTask::FK => $changeId, 'area' => $area])) {
            $created++;
        }
    }
    Session::addMessageAfterRedirect(
        htmlescape($created > 0
            ? sprintf(_n('%d update task created.', '%d update tasks created.', $created, 'grcmanager'), $created)
            : __('Tick at least one area touched by the change.', 'grcmanager')),
        false,
        $created > 0 ? INFO : WARNING
    );
} elseif (isset($_POST['add'])) {
    Session::checkRight(IsmsChangeTask::$rightname, CREATE);
    $change->check($changeId, UPDATE);
    $item->add([
        IsmsChangeTask::FK => $changeId,
        'area'             => (string) ($_POST['area'] ?? ''),
        'name'             => (string) ($_POST['name'] ?? ''),
        'users_id'         => (int) ($_POST['users_id'] ?? 0),
        'date_due'         => (string) ($_POST['date_due'] ?? ''),
    ]);
} elseif (isset($_POST['update'])) {
    Session::checkRight(IsmsChangeTask::$rightname, UPDATE);
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $changeId = (int) $item->fields[IsmsChangeTask::FK];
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
    Session::checkRight(IsmsChangeTask::$rightname, PURGE);
    $item->check((int) ($_POST['id'] ?? 0), PURGE);
    $changeId = (int) $item->fields[IsmsChangeTask::FK];
    $change->check($changeId, UPDATE);
    $item->delete(['id' => $item->getID()], true);
} else {
    // Ouverture directe (sans envoi) : retour à la liste des modifications.
    Session::checkRight(IsmsChangeTask::$rightname, READ);
    Html::redirect(IsmsChange::getSearchURL());
}

Html::redirect(TabLink::forItem(IsmsChange::class, $changeId, IsmsChangeTask::class));
