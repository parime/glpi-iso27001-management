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
use GlpiPlugin\Grcmanager\RgsRequirement;

// Issue #1882 : profil d'un système, états choisis dans le tableau et fiche d'une règle RGS. Droit de
// la rubrique et entité contrôlés à chaque écriture ; le jeton CSRF est contrôlé par GLPI sur tout POST.
$item = new RgsRequirement();

if (isset($_POST['set_profile']) || isset($_POST['save_statuses'])) {
    if (!RgsRequirement::canUpdate()) {
        throw new AccessDeniedHttpException();
    }
    if (isset($_POST['set_profile'])) {
        $system = RgsRequirement::chooseProfile($_POST);
        Html::redirect(RgsRequirement::getSearchURL() . '?system=' . $system);
    }
    $updated = RgsRequirement::saveStatuses(
        (array) ($_POST['statuses'] ?? []),
        (array) ($_POST['before'] ?? [])
    );
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        _n('%d rule updated.', '%d rules updated.', $updated, 'grcmanager'),
        $updated
    )));
    Html::back();
} elseif (isset($_POST['update'])) {
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $item->update($_POST);
    Html::back();
} else {
    Session::checkRight(RgsRequirement::$rightname, READ);
    $id = (int) ($_GET['id'] ?? 0);
    // Fiche d'une entité non accessible, ou référentiel désactivé : refusée comme le reste du cœur.
    $item->check($id, READ);

    \GlpiPlugin\Grcmanager\Menu::header(RgsRequirement::class, RgsRequirement::getTypeName(1));
    $item->display(['id' => $id]);
    Html::footer();
}
