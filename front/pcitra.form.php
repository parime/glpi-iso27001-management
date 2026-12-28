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

use GlpiPlugin\Grcmanager\PciTra;

// Issue #1903 : fiche d'une analyse de risque ciblée de PCI DSS. Droit ET entité de la fiche visée
// (check) pour chaque écriture ; référentiel PCI DSS désactivé : tout est refusé (PciTra::canView()) ;
// jeton CSRF vérifié par GLPI.
$item = new PciTra();

if (isset($_POST['add'])) {
    $item->check(-1, CREATE, $_POST);
    $newID = $item->add($_POST);
    if ($newID) {
        Html::redirect($item->getLinkURL());
    }
    Html::back();
} elseif (isset($_POST['purge'])) {
    $item->check((int) ($_POST['id'] ?? 0), PURGE);
    $item->delete($_POST, true);
    Html::redirect(PciTra::getSearchURL());
} elseif (isset($_POST['update'])) {
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $item->update($_POST);
    Html::back();
} elseif (isset($_POST['approve'])) {
    // L'approbateur désigné, et lui seul ; il lui suffit de pouvoir lire la fiche.
    $item->check((int) ($_POST['id'] ?? 0), READ);
    if ((int) $item->fields['users_id_approver'] !== (int) Session::getLoginUserID()) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    if ($item->approve((string) ($_POST['content_hash'] ?? ''))) {
        Session::addMessageAfterRedirect(__('The analysis is approved.', 'grcmanager'));
    } else {
        Session::addMessageAfterRedirect(
            __('The analysis changed or is not ready: read it again before approving it.', 'grcmanager'),
            false,
            ERROR
        );
    }
    Html::back();
} else {
    Session::checkRight(PciTra::RIGHTNAME, READ);
    if (!PciTra::isModuleEnabled()) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }

    \GlpiPlugin\Grcmanager\Menu::header(PciTra::class, PciTra::getTypeName(1));

    $item->display([
        'id'          => (int) ($_GET['id'] ?? 0),
        'tra_type'    => is_string($_GET['tra_type'] ?? null) ? $_GET['tra_type'] : '',
        'requirement' => is_string($_GET['requirement'] ?? null) ? $_GET['requirement'] : '',
    ]);

    Html::footer();
}
