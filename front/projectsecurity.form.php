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

use GlpiPlugin\Grcmanager\Dpia;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\ProjectSecurity;
use GlpiPlugin\Grcmanager\TabLink;

// Issue #1868 : actions de l'onglet « Sécurité » d'un projet (seul écran qui poste ici).
Session::checkRight(ProjectSecurity::RIGHTNAME, READ);

// can() et non getFromDB() : le projet doit être visible par la personne (droit natif ET entité).
$projectsId = (int) ($_POST['projects_id'] ?? 0);
$project = new Project();
if ($projectsId <= 0 || !$project->can($projectsId, READ) || $project->isTemplate()) {
    throw new \Glpi\Exception\Http\NotFoundHttpException();
}

$error = null;
$done = '';
$url = ProjectSecurity::tabURL($projectsId);
if (isset($_POST['sign'])) {
    // Visa : membre du groupe RSSI ou suppléant d'un RSSI absent, vérifié par sign().
    $error = ProjectSecurity::sign(
        $project,
        (string) ($_POST['gate'] ?? ''),
        (string) $_POST['sign'],
        (string) ($_POST['comment'] ?? '')
    );
    $done = __('Decision recorded.', 'grcmanager');
} elseif (isset($_POST['reopen'])) {
    $error = ProjectSecurity::reopen($project, (string) ($_POST['gate'] ?? ''));
    $done = __('Decision reopened.', 'grcmanager');
} else {
    // Toute autre action modifie la sécurité du projet : créer (première qualification) ou modifier.
    Session::checkRight(
        ProjectSecurity::RIGHTNAME,
        ProjectSecurity::getForProject($projectsId) === null ? CREATE : UPDATE
    );
    if (isset($_POST['qualify'])) {
        $error = ProjectSecurity::qualify($project, $_POST);
        $done = __('Project qualified.', 'grcmanager');
    } elseif (isset($_POST['save_links'])) {
        $error = ProjectSecurity::saveLinks($project, $_POST);
        $done = __('Linked items saved.', 'grcmanager');
    } elseif (isset($_POST['create_tasks'])) {
        $result = ProjectSecurity::createTasks($project);
        if (is_string($result)) {
            $error = $result;
        } else {
            $done = $result === 0
                ? __('Every requirement already has its task: nothing was created.', 'grcmanager')
                : sprintf(_n('%d task created.', '%d tasks created.', $result, 'grcmanager'), $result);
        }
    } elseif (isset($_POST['create_risk'])) {
        $result = ProjectSecurity::createRisk($project, $_POST);
        if (is_string($result)) {
            $error = $result;
        } else {
            $done = $result['created']
                ? __('Risk created in the register and linked to the project.', 'grcmanager')
                : __('This risk is already linked to the project: nothing was created.', 'grcmanager');
        }
    } elseif (isset($_POST['create_dpia'])) {
        $result = ProjectSecurity::createDpia($project);
        if (is_string($result)) {
            $error = $result;
        } else {
            $done = $result['created']
                ? __('DPIA opened: complete it here.', 'grcmanager')
                : __('This project already has its DPIA.', 'grcmanager');
            $url = TabLink::forItem(ProcessingActivity::class, $result['id'], Dpia::class);
        }
    } else {
        Html::back();
    }
}

Session::addMessageAfterRedirect(htmlescape($error ?? $done), false, $error === null ? INFO : ERROR);
Html::redirect($url);
