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
use GlpiPlugin\Grcmanager\CareObjective;

// Issue #1883 : fiche d'un objectif CaRE, et états choisis dans le tableau du registre. Catalogue fixe :
// seule la modification existe. Droit de la rubrique et entité de chaque fiche ; le jeton CSRF est
// contrôlé par GLPI sur tout POST.
$item = new CareObjective();

if (isset($_POST['save_objectives'])) {
    if (!CareObjective::canUpdate()) {
        throw new AccessDeniedHttpException();
    }
    $updated = CareObjective::saveStatuses((array) ($_POST['statuses'] ?? []), (array) ($_POST['before'] ?? []));
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        _n('%d objective updated.', '%d objectives updated.', $updated, 'grcmanager'),
        $updated
    )));
    Html::back();
} elseif (isset($_POST['update'])) {
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $item->update($_POST);
    Html::back();
} else {
    Session::checkRight(CareObjective::$rightname, READ);
    $id = (int) ($_GET['id'] ?? 0);
    // Fiche d'une entité non accessible, ou référentiel désactivé : refusée comme le reste du cœur.
    $item->check($id, READ);

    \GlpiPlugin\Grcmanager\Menu::header(CareObjective::class, CareObjective::getTypeName(1));
    $item->display(['id' => $id]);
    Html::footer();
}
