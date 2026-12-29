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

use GlpiPlugin\Grcmanager\IsmsCommunication;
use GlpiPlugin\Grcmanager\Menu;

// Issue #1866 : fiche d'une communication planifiée (exigence 7.4). Droit de la rubrique ; droit ET
// entité de la communication visée (check) pour chaque écriture ; jeton CSRF vérifié par GLPI.
Session::checkRight(IsmsCommunication::RIGHTNAME, READ);

$item = new IsmsCommunication();

if (isset($_POST['add'])) {
    $item->check(-1, CREATE, $_POST);
    $newId = $item->add($_POST);
    if ($newId && $_SESSION['glpibackcreated']) {
        Html::redirect($item->getLinkURL());
    }
    Html::back();
} elseif (isset($_POST['update'])) {
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $item->update($_POST);
    Html::back();
} elseif (isset($_POST['purge'])) {
    $item->check((int) ($_POST['id'] ?? 0), PURGE);
    $item->delete($_POST, true);
    Html::redirect(IsmsCommunication::getSearchURL());
} else {
    // Droits et entité vérifiés par $item->can() (READ, ou CREATE pour une nouvelle communication).
    IsmsCommunication::displayFullPageForItem(
        $_GET['id'] ?? 0,
        ['central' => Menu::sectorPath(IsmsCommunication::class), 'helpdesk' => []]
    );
}
