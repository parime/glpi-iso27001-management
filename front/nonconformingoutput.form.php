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

use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\NonconformingOutput;

// Issue #1507 (lot 5) : fiche d'un élément de sortie non conforme (ISO 9001, 8.7). Norme ISO 9001 active et
// accessible, droit de la rubrique « Qualité » ; droit ET entité de l'élément visé (check) pour chaque
// écriture ; jeton CSRF vérifié par GLPI.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(NonconformingOutput::class);
Session::checkRight(NonconformingOutput::RIGHTNAME, READ);

$item = new NonconformingOutput();

if (isset($_POST['add'])) {
    $item->check(-1, CREATE, $_POST);
    $newID = $item->add($_POST);
    if ($newID && $_SESSION['glpibackcreated']) {
        Html::redirect($item->getLinkURL());
    }
    Html::back();
} elseif (isset($_POST['purge'])) {
    $item->check((int) ($_POST['id'] ?? 0), PURGE);
    $item->delete($_POST, true);
    Html::redirect(NonconformingOutput::getSearchURL());
} elseif (isset($_POST['update'])) {
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $item->update($_POST);
    Html::back();
} elseif (isset($_POST['create_nonconformity'])) {
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $ncId = $item->createNonconformity();
    if ($ncId > 0) {
        Session::addMessageAfterRedirect(htmlescape(__('Nonconformity created.', 'grcmanager')));
        Html::redirect(\GlpiPlugin\Grcmanager\Nonconformity::getFormURLWithID($ncId));
    }
    Html::back();
} else {
    Menu::header(NonconformingOutput::class, NonconformingOutput::getTypeName(1));

    $item->display([
        'id'               => (int) ($_GET['id'] ?? 0),
        'from_calibration' => (int) ($_GET['from_calibration'] ?? 0),
    ]);

    Html::footer();
}
