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

use GlpiPlugin\Grcmanager\RegulatoryChange;
use GlpiPlugin\Grcmanager\RegulatoryFeedItem;

// Issue #1869 : tri des publications lues dans les sources publiques (cadre de la page de la veille
// réglementaire, seul écran qui poste ici) : suivre (crée une évolution dans l'entité active), écarter
// ou reprendre. Droit de la rubrique ; ces publications sont communes à toutes les entités ; jeton CSRF
// vérifié par GLPI.
Session::checkRight(RegulatoryFeedItem::RIGHTNAME, READ);

$item = new RegulatoryFeedItem();

if (isset($_POST['follow'])) {
    Session::checkRight(RegulatoryChange::RIGHTNAME, CREATE);
    if (!$item->getFromDB((int) $_POST['follow'])) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
    $changeId = $item->follow();
    if ($changeId > 0) {
        Html::redirect(RegulatoryChange::getFormURLWithID($changeId));
    }
    Html::back();
} elseif (isset($_POST['dismiss']) || isset($_POST['restore'])) {
    Session::checkRight(RegulatoryFeedItem::RIGHTNAME, UPDATE);
    if (!$item->getFromDB((int) ($_POST['dismiss'] ?? $_POST['restore']))) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
    $item->dismiss(isset($_POST['dismiss']));
    Html::back();
}

Html::redirect(RegulatoryChange::getSearchURL());
