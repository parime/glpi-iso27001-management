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

use GlpiPlugin\Grcmanager\DependencyTrack;

// Issue #1114 : point d'envoi des formulaires, sans écran propre ; ouvert directement, il répond
// « requête invalide ».
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

// Issue #1442 : actions sur clic du connecteur Dependency-Track, depuis l'onglet « SBOM et VEX »
// d'une application et la page « Vulnérabilités du parc » : rattacher ou détacher un projet, lire
// maintenant, créer le ticket d'un constat. Rien n'est jamais envoyé à Dependency-Track.
// Droits : lecture du plugin et des applications pour entrer ; modification du plugin pour agir ;
// création de tickets pour un ticket ; l'application doit être visible (droit natif ET entité).
// Jeton CSRF vérifié par GLPI.
if (!DependencyTrack::canView()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
Session::checkRight(\GlpiPlugin\Grcmanager\Install\Installer::RIGHT_NAME, UPDATE);

/** Application visible par la personne, ou page introuvable. */
$checkAppliance = static function (int $appliancesId): void {
    if ($appliancesId <= 0 || !(new Appliance())->can($appliancesId, READ)) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
};

if (isset($_POST['read_now'])) {
    DependencyTrack::readNow();
    Html::back();
}

if (isset($_POST['link_project']) || isset($_POST['unlink_project'])) {
    $appliancesId = (int) ($_POST['appliances_id'] ?? 0);
    $projectId = (int) ($_POST['project_id'] ?? 0);
    $checkAppliance($appliancesId);
    if (!DependencyTrack::projectExists($projectId)) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
    $current = DependencyTrack::applianceOfProject($projectId);
    if (isset($_POST['link_project'])) {
        // Un projet déjà rattaché à une autre application n'est pas repris en silence.
        if ($current !== 0 && $current !== $appliancesId) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'This project is already linked to another application: unlink it there first.',
                'grcmanager'
            )), false, ERROR);
            Html::back();
        }
        DependencyTrack::link($projectId, $appliancesId);
        Session::addMessageAfterRedirect(htmlescape(__('Dependency-Track project linked.', 'grcmanager')));
    } else {
        if ($current !== $appliancesId) {
            throw new \Glpi\Exception\Http\NotFoundHttpException();
        }
        DependencyTrack::link($projectId, 0);
        Session::addMessageAfterRedirect(htmlescape(__('Dependency-Track project unlinked.', 'grcmanager')));
    }
    Html::back();
}

if (isset($_POST['create_ticket'])) {
    Session::checkRight(Ticket::$rightname, CREATE);
    $findingId = (int) ($_POST['finding_id'] ?? 0);
    $checkAppliance(DependencyTrack::applianceOfFinding($findingId));
    $ticketsId = DependencyTrack::createTicket($findingId);
    if ($ticketsId > 0) {
        Html::redirect(Ticket::getFormURLWithID($ticketsId));
    }
    Session::addMessageAfterRedirect(htmlescape(__('Vulnerability not found.', 'grcmanager')), false, ERROR);
    Html::back();
}

Html::back();
