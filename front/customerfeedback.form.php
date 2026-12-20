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

use GlpiPlugin\Grcmanager\CustomerFeedback;
use GlpiPlugin\Grcmanager\Menu;

// Issue #1507 (lot 6) : fiche d'un retour client (ISO 9001, 9.1.2). Norme ISO 9001 active et accessible,
// droit de la rubrique « Qualité » ; droit ET entité du retour visé (check) pour chaque écriture ; jeton
// CSRF vérifié par GLPI.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(CustomerFeedback::class);
Session::checkRight(CustomerFeedback::RIGHTNAME, READ);

$item = new CustomerFeedback();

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
    Html::redirect(CustomerFeedback::getSearchURL());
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
    Menu::header(CustomerFeedback::class, CustomerFeedback::getTypeName(1));

    $options = ['id' => (int) ($_GET['id'] ?? 0)];
    if (isset($_GET['from_tickets'])) {
        $options['from_tickets'] = (int) $_GET['from_tickets'];
    }
    $item->display($options);

    Html::footer();
}
