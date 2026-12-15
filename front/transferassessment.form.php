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

use GlpiPlugin\Grcmanager\TransferAssessment;

// Issue #1531 : page du RGPD, refusée avec un message clair tant que la norme n'est pas active.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(TransferAssessment::class);

// Issue #615 : fiche d'une évaluation de transfert hors EEE. Droit ET entité de l'élément visé (check) pour
// chaque écriture ; jeton CSRF vérifié par GLPI.
$item = new TransferAssessment();

if (isset($_POST['add'])) {
    $item->check(-1, CREATE, $_POST);
    $newID = $item->add($_POST);
    if ($newID && $_SESSION['glpibackcreated']) {
        Html::redirect($item->getLinkURL());
    }
    Html::back();
} elseif (isset($_POST['delete']) || isset($_POST['purge'])) {
    $item->check((int) ($_POST['id'] ?? 0), PURGE);
    $item->delete($_POST, true);
    Html::redirect(TransferAssessment::getSearchURL());
} elseif (isset($_POST['update'])) {
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $item->update($_POST);
    Html::back();
} else {
    Session::checkRight(TransferAssessment::RIGHTNAME, READ);

    \GlpiPlugin\Grcmanager\Menu::header(TransferAssessment::class, TransferAssessment::getTypeName(1));

    $item->display([
        'id'                                        => (int) ($_GET['id'] ?? 0),
        'plugin_grcmanager_processingactivities_id' => (int) ($_GET['plugin_grcmanager_processingactivities_id'] ?? 0),
        'plugin_grcmanager_subprocessors_id'        => (int) ($_GET['plugin_grcmanager_subprocessors_id'] ?? 0),
        'suppliers_id'                              => (int) ($_GET['suppliers_id'] ?? 0),
    ]);

    Html::footer();
}
