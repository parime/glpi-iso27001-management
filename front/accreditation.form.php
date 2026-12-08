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

use GlpiPlugin\Grcmanager\Accreditation;

// Issue #547 : fiche d'un dossier d'homologation. Droit ET entité de l'élément visé (check) pour
// chaque écriture ; jeton CSRF vérifié par GLPI.
$item = new Accreditation();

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
    Html::redirect(Accreditation::getSearchURL());
} elseif (isset($_POST['update'])) {
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $item->update($_POST);
    Html::back();
} elseif (isset($_POST['submit_dossier'])) {
    // Soumission : droit de modifier le dossier (et son entité).
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    if ($item->submitDossier()) {
        Session::addMessageAfterRedirect(htmlescape(__(
            'The dossier has been submitted to the accreditation authority.',
            'grcmanager'
        )));
    }
    Html::back();
} elseif (isset($_POST['record_decision'])) {
    // Décision : l'autorité lit le dossier et signe ; une autre personne doit pouvoir le modifier
    // (contrôlé par recordDecision()).
    $item->check((int) ($_POST['id'] ?? 0), READ);
    if ($item->recordDecision($_POST)) {
        Session::addMessageAfterRedirect(htmlescape(__('The decision has been recorded.', 'grcmanager')));
    }
    Html::back();
} else {
    Session::checkRight(Accreditation::RIGHTNAME, READ);

    \GlpiPlugin\Grcmanager\Menu::header(Accreditation::class, Accreditation::getTypeName(1));

    $item->display([
        'id'            => (int) ($_GET['id'] ?? 0),
        'appliances_id' => (int) ($_GET['appliances_id'] ?? 0),
    ]);

    Html::footer();
}
