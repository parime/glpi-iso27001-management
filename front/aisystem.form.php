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

use GlpiPlugin\Grcmanager\AiSystem;

// Issue #621 : fiche d'un système d'IA. Droit ET entité de l'élément visé (check) pour chaque
// écriture ; jeton CSRF vérifié par GLPI.
$item = new AiSystem();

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
    Html::redirect(AiSystem::getSearchURL());
} elseif (isset($_POST['update'])) {
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $item->update($_POST);
    Html::back();
} else {
    Session::checkRight(AiSystem::RIGHTNAME, READ);
    if (!AiSystem::isModuleEnabled()) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }

    \GlpiPlugin\Grcmanager\Menu::header(AiSystem::class, AiSystem::getTypeName(1));

    $item->display([
        'id'            => (int) ($_GET['id'] ?? 0),
        'softwares_id'  => (int) ($_GET['softwares_id'] ?? 0),
        'appliances_id' => (int) ($_GET['appliances_id'] ?? 0),
        'suppliers_id'  => (int) ($_GET['suppliers_id'] ?? 0),
        // Issue #1825 : nom proposé depuis les usages d'IA repérés.
        'name'          => is_string($_GET['name'] ?? null) ? $_GET['name'] : '',
    ]);

    Html::footer();
}
