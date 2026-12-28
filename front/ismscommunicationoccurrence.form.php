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
use GlpiPlugin\Grcmanager\AuditorAccess;
use GlpiPlugin\Grcmanager\ControlTest;
use GlpiPlugin\Grcmanager\IsmsCommunication;
use GlpiPlugin\Grcmanager\IsmsCommunicationOccurrence;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\Services\Control\EvidenceUploadRules;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsCommunicationRules;
use GlpiPlugin\Grcmanager\TabLink;

global $CFG_GLPI;

// Issue #1866 : une communication à réaliser. Une session suffit pour ouvrir la page : l'émetteur n'a
// souvent aucun droit sur le plugin, comme pour les autres tâches de « Mon espace GRC ». L'occurrence
// n'est lue que par lui ou avec le droit de la rubrique dans son entité (isReadable()), et chaque
// action vérifie ses propres droits. Jeton CSRF vérifié par GLPI.
Session::checkLoginUser();

if (isset($_POST['add'])) {
    // Communication ponctuelle, hors rythme, ajoutée depuis l'onglet de la communication.
    $communication = new IsmsCommunication();
    $communicationId = (int) ($_POST[IsmsCommunicationOccurrence::FK] ?? 0);
    $communication->check($communicationId, UPDATE);
    $date = IsmsCommunicationRules::date($_POST['date_due'] ?? null);
    $newId = $date === null ? 0 : IsmsCommunicationOccurrence::createFor($communication, $date, true);
    if ($newId > 0) {
        Html::redirect(IsmsCommunicationOccurrence::getFormURLWithID($newId));
    }
    Session::addMessageAfterRedirect(
        htmlescape($date === null
            ? __('Give the date of the communication.', 'grcmanager')
            : __('This communication already has an entry on this date.', 'grcmanager')),
        false,
        ERROR
    );
    Html::redirect(TabLink::forItem(
        IsmsCommunication::class,
        $communicationId,
        IsmsCommunicationOccurrence::class
    ));
}

$item = new IsmsCommunicationOccurrence();
$id = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
if ($id <= 0 && $_SERVER['REQUEST_METHOD'] !== 'POST' && IsmsCommunication::canView()) {
    // Ouverture directe sans numéro : retour au plan.
    Html::redirect(IsmsCommunication::getSearchURL());
}
if (!$item->getFromDB($id) || !$item->isReadable()) {
    throw new AccessDeniedHttpException();
}

if (isset($_POST['complete']) || isset($_POST['cancel'])) {
    if (!$item->canClose()) {
        throw new AccessDeniedHttpException();
    }
    $comment = (string) ($_POST['comment'] ?? '');
    if (isset($_POST['cancel'])) {
        $saved = $item->cancel($comment);
    } else {
        $received = $_FILES['proof'] ?? null;
        $error = null;
        $file = null;
        if (is_array($received) && ($received['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $error = EvidenceUploadRules::uploadError(
                is_int($received['error']) ? $received['error'] : UPLOAD_ERR_CANT_WRITE,
                is_int($received['size'] ?? null) ? $received['size'] : 0,
                (int) $CFG_GLPI['document_max_size'] * 1024 * 1024
            );
            if ($error === null && !is_uploaded_file((string) $received['tmp_name'])) {
                $error = EvidenceUploadRules::ERROR_FAILED;
            }
            $file = ['path' => (string) $received['tmp_name'], 'name' => (string) $received['name']];
        }
        if ($error !== null) {
            Session::addMessageAfterRedirect(htmlescape(ControlTest::uploadErrorMessage($error)), false, ERROR);
            $saved = false;
        } else {
            $saved = $item->complete($_POST['date_done'] ?? null, $comment, $file);
        }
    }
    if ($saved) {
        Session::addMessageAfterRedirect(htmlescape(__('Communication recorded. Thank you.', 'grcmanager')));
    }
    Html::redirect(IsmsCommunicationOccurrence::getFormURLWithID($id));
}
if (isset($_POST['reopen'])) {
    if (!$item->isManageable()) {
        throw new AccessDeniedHttpException();
    }
    $item->reopen();
    Html::redirect(IsmsCommunicationOccurrence::getFormURLWithID($id));
}

$title = IsmsCommunicationOccurrence::getTypeName(1);
$fromPlan = IsmsCommunication::canView();
if ($fromPlan) {
    Menu::header(IsmsCommunication::class, $title, IsmsCommunication::getSearchURL());
    Menu::showSection(IsmsCommunication::class);
} else {
    AuditorAccess::header($title, IsmsCommunicationOccurrence::getFormURL());
}
\GlpiPlugin\Grcmanager\PageHelp::show('ismscommunicationoccurrence');
$item->showPage();
AuditorAccess::footer();
