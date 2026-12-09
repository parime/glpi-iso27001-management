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

$item = new \GlpiPlugin\Grcmanager\NetworkFlow();

if (isset($_POST['add'])) {
    // Issue #536, lot 3 : droit de création dans l'entité demandée (check), pas le seul droit global.
    $item->check(-1, CREATE, $_POST);
    $newID = $item->add($_POST);
    if ($newID && $_SESSION['glpibackcreated']) {
        Html::redirect($item->getLinkURL());
    }
    Html::back();
} elseif (isset($_POST['delete'])) {
    // Issue #536, lot 3 : droit ET entité de l'élément visé (check), pas le seul droit global.
    $item->check((int) ($_POST['id'] ?? 0), DELETE);
    $item->delete($_POST);
    Html::redirect(\GlpiPlugin\Grcmanager\NetworkFlow::getSearchURL());
} elseif (isset($_POST['purge'])) {
    // Issue #536, lot 3 : droit ET entité de l'élément visé (check), pas le seul droit global.
    $item->check((int) ($_POST['id'] ?? 0), PURGE);
    $item->delete($_POST, true);
    Html::redirect(\GlpiPlugin\Grcmanager\NetworkFlow::getSearchURL());
} elseif (isset($_POST['update'])) {
    // Issue #536, lot 3 : droit ET entité de l'élément visé (check), pas le seul droit global.
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $item->update($_POST);
    Html::back();
} else {
    Session::checkRight(\GlpiPlugin\Grcmanager\NetworkFlow::$rightname, READ);

    \GlpiPlugin\Grcmanager\Menu::header(
        \GlpiPlugin\Grcmanager\NetworkFlow::class,
        \GlpiPlugin\Grcmanager\NetworkFlow::getTypeName(1),
        '',
        // Issue #1076 : un nouvel élément a déjà son h1 (en-tête de formulaire de GLPI).
        (int) ($_GET['id'] ?? 0) > 0
    );

    $id = (int) ($_GET['id'] ?? 0);
    $options = ['id' => $id];
    if ($id <= 0) {
        // Issue #909 : un nouveau flux peut être pré-rempli depuis l'adresse (bouton « Proposer le
        // flux » de l'inventaire Docker). Liste fermée de champs, revalidés dans showForm() ; rien
        // n'est enregistré avant « Ajouter ».
        $prefill = \GlpiPlugin\Grcmanager\NetworkFlow::prefillFromQuery($_GET);
        if ($prefill !== []) {
            $options['prefill'] = $prefill;
        }
    }
    $item->display($options);

    Html::footer();
}
