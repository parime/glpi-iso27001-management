<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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
use GlpiPlugin\Grcmanager\RegulatoryChange;

// Issue #1869 : fiche d'une évolution réglementaire. Droit de la rubrique ; droit ET entité de
// l'évolution visée (check) pour chaque écriture ; jeton CSRF vérifié par GLPI. La qualification, la
// clôture et la réouverture passent par qualify(), close() et reopen().
Session::checkRight(RegulatoryChange::RIGHTNAME, READ);

$item = new RegulatoryChange();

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
    Html::redirect(RegulatoryChange::getSearchURL());
} elseif (isset($_POST['qualify'])) {
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    if ($item->qualify($_POST['qualify'] === 'applicable', $_POST)) {
        Session::addMessageAfterRedirect(htmlescape(__('Decision recorded.', 'grcmanager')));
    }
    Html::back();
} elseif (isset($_POST['close_change'])) {
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $item->close((string) ($_POST['closing_comment'] ?? ''));
    Html::back();
} elseif (isset($_POST['reopen_change'])) {
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $item->reopen();
    Html::back();
} elseif (isset($_POST['update'])) {
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $item->update($_POST);
    Html::back();
} else {
    // Affichage avec onglets (actions, documents, historique) ; droits et entité vérifiés par
    // $item->can() (READ, ou CREATE pour une nouvelle évolution).
    $options = ['central' => Menu::sectorPath(RegulatoryChange::class), 'helpdesk' => []];
    $obligation = (int) ($_GET[RegulatoryChange::OBLIGATION_FK] ?? 0);
    RegulatoryChange::displayFullPageForItem(
        $_GET['id'] ?? 0,
        $options,
        $obligation > 0 ? [RegulatoryChange::OBLIGATION_FK => $obligation] : []
    );
}
