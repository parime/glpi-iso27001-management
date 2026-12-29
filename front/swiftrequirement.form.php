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
use GlpiPlugin\Grcmanager\SwiftAttestation;
use GlpiPlugin\Grcmanager\SwiftRequirement;

// Issue #1886 : fiche d'une mesure Swift CSCF, états choisis dans le tableau, suivi de l'attestation
// annuelle et classement vérifié. Catalogue fixe : seule la modification existe. Droit de la rubrique et
// entité de chaque fiche ; le jeton CSRF est contrôlé par GLPI sur tout POST.
$item = new SwiftRequirement();

if (isset($_POST['save_statuses'])) {
    Session::checkRight(SwiftRequirement::$rightname, UPDATE);
    if (!SwiftRequirement::canUpdate()) {
        throw new AccessDeniedHttpException();
    }
    $updated = SwiftRequirement::saveStatuses((array) ($_POST['statuses'] ?? []), (array) ($_POST['before'] ?? []));
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        _n('%d requirement updated.', '%d requirements updated.', $updated, 'grcmanager'),
        $updated
    )));
    Html::back();
} elseif (isset($_POST['save_attestation'])) {
    Session::checkRight(SwiftRequirement::$rightname, UPDATE);
    $entityId = (int) ($_POST['entities_id'] ?? -1);
    if (!Session::haveAccessToEntity($entityId) || !SwiftRequirement::canEditRegister($entityId)) {
        throw new AccessDeniedHttpException();
    }
    $saved = SwiftAttestation::save($entityId, $_POST, date('Y-m-d'));
    Session::addMessageAfterRedirect(
        htmlescape($saved
            ? __('Attestation follow-up saved.', 'grcmanager')
            : __('Nothing was saved: enter valid dates that are not in the future.', 'grcmanager')),
        false,
        $saved ? INFO : ERROR
    );
    Html::back();
} elseif (isset($_POST['confirm_levels'])) {
    Session::checkRight(SwiftRequirement::$rightname, UPDATE);
    $entityId = (int) ($_POST['entities_id'] ?? -1);
    if (!Session::haveAccessToEntity($entityId) || !SwiftRequirement::canEditRegister($entityId)) {
        throw new AccessDeniedHttpException();
    }
    $hash = $_POST['levels_hash'] ?? '';
    $saved = SwiftAttestation::confirmLevels($entityId, is_string($hash) ? $hash : '', date('Y-m-d'));
    Session::addMessageAfterRedirect(
        htmlescape($saved
            ? __('Classification noted as checked against the Swift document.', 'grcmanager')
            : __(
                'The classification has changed since this page was opened: read it again, then confirm.',
                'grcmanager'
            )),
        false,
        $saved ? INFO : ERROR
    );
    Html::back();
} elseif (isset($_POST['update'])) {
    Session::checkRight(SwiftRequirement::$rightname, UPDATE);
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $item->update($_POST);
    Html::back();
} else {
    Session::checkRight(SwiftRequirement::$rightname, READ);
    $id = (int) ($_GET['id'] ?? 0);
    // Fiche d'une entité non accessible, ou référentiel désactivé : refusée comme le reste du cœur.
    $item->check($id, READ);

    \GlpiPlugin\Grcmanager\Menu::header(SwiftRequirement::class, SwiftRequirement::getTypeName(1));
    $item->display(['id' => $id]);
    Html::footer();
}
