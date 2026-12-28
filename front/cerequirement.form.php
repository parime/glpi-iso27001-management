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
use GlpiPlugin\Grcmanager\CeRequirement;

// Issue #1884 : fiche d'une exigence Cyber Essentials, et états choisis dans le tableau. Catalogue
// fixe : seule la modification existe. Droit de la rubrique et entité de chaque fiche ; le jeton CSRF
// est contrôlé par GLPI sur tout POST.
$item = new CeRequirement();

if (isset($_POST['save_statuses'])) {
    Session::checkRight(CeRequirement::$rightname, UPDATE);
    if (!CeRequirement::canUpdate()) {
        throw new AccessDeniedHttpException();
    }
    $updated = CeRequirement::saveStatuses((array) ($_POST['statuses'] ?? []), (array) ($_POST['before'] ?? []));
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        _n('%d requirement updated.', '%d requirements updated.', $updated, 'grcmanager'),
        $updated
    )));
    Html::back();
} elseif (isset($_POST['update'])) {
    Session::checkRight(CeRequirement::$rightname, UPDATE);
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $item->update($_POST);
    Html::back();
} else {
    Session::checkRight(CeRequirement::$rightname, READ);
    $id = (int) ($_GET['id'] ?? 0);
    // Fiche d'une entité non accessible, ou référentiel désactivé : refusée comme le reste du cœur.
    $item->check($id, READ);

    \GlpiPlugin\Grcmanager\Menu::header(CeRequirement::class, CeRequirement::getTypeName(1));
    $item->display(['id' => $id]);
    Html::footer();
}
