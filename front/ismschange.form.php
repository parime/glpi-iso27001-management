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

use GlpiPlugin\Grcmanager\IsmsChange;
use GlpiPlugin\Grcmanager\Menu;

// Issue #1864 : fiche d'une modification du SMSI (exigence 6.3). Droit de la rubrique ; droit ET
// entité de la modification visée (check) pour chaque écriture ; jeton CSRF vérifié par GLPI.
// L'approbation et le refus passent par IsmsChange::approve() : jamais par le demandeur, et seulement
// par les approbateurs réglés s'il y en a.
Session::checkRight(IsmsChange::RIGHTNAME, READ);

$item = new IsmsChange();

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
    Html::redirect(IsmsChange::getSearchURL());
} elseif (isset($_POST['approve_change']) || isset($_POST['reject_change'])) {
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    if ($item->approve(isset($_POST['approve_change']), (string) ($_POST['approval_comment'] ?? ''))) {
        Session::addMessageAfterRedirect(htmlescape(isset($_POST['approve_change'])
            ? __('Change approved.', 'grcmanager')
            : __('Change rejected.', 'grcmanager')));
    }
    Html::back();
} elseif (isset($_POST['update'])) {
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $item->update($_POST);
    Html::back();
} else {
    // Affichage avec onglets (analyse d'impact, documents, historique) ; droits et entité vérifiés
    // par $item->can() (READ, ou CREATE pour une nouvelle modification).
    IsmsChange::displayFullPageForItem(
        $_GET['id'] ?? 0,
        ['central' => Menu::sectorPath(IsmsChange::class), 'helpdesk' => []]
    );
}
