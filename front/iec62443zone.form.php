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

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\Iec62443Requirement;
use GlpiPlugin\Grcmanager\Iec62443Zone;
use GlpiPlugin\Grcmanager\Iec62443ZoneItem;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\Risk;

// Issue #1871 : fiche d'une zone ou d'un conduit IEC 62443, équipements rattachés et risque proposé. Droit
// de la rubrique, puis droit ET entité de la fiche visée (check) pour chaque écriture ; jeton CSRF vérifié
// par GLPI sur tout POST.
Session::checkRight(Iec62443Zone::RIGHTNAME, READ);
if (!Iec62443Zone::isModuleEnabled()) {
    throw new AccessDeniedHttpException();
}

$zone = new Iec62443Zone();
if (isset($_POST['add'])) {
    Session::checkRight(Iec62443Zone::RIGHTNAME, CREATE);
    $zone->check(-1, CREATE, $_POST);
    if ($zone->add($_POST)) {
        Html::redirect($zone->getLinkURL());
    }
    Html::back();
} elseif (isset($_POST['purge'])) {
    Session::checkRight(Iec62443Zone::RIGHTNAME, PURGE);
    $zone->check((int) ($_POST['id'] ?? 0), PURGE);
    if ($zone->delete(['id' => (int) $zone->getID()], true)) {
        Html::redirect(Iec62443Zone::getSearchURL());
    }
    Html::back();
} elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    Session::checkRight(Iec62443Zone::RIGHTNAME, UPDATE);
    $zone->check((int) ($_POST['id'] ?? 0), UPDATE);
    if (isset($_POST['update'])) {
        $zone->update($_POST);
    } elseif (isset($_POST['link_item'])) {
        if (!Iec62443ZoneItem::link($zone, (string) ($_POST['itemtype'] ?? ''), (int) ($_POST['items_id'] ?? 0))) {
            Session::addMessageAfterRedirect(
                htmlescape(__('Choose a device that is not in this zone yet.', 'grcmanager')),
                false,
                ERROR
            );
        }
    } elseif (isset($_POST['unlink_item'])) {
        Iec62443ZoneItem::unlink($zone, (int) ($_POST['link_id'] ?? 0));
    } elseif (isset($_POST['propose_risk'])) {
        Session::checkRight(Risk::$rightname, CREATE);
        $riskId = $zone->proposeRisk();
        if ($riskId > 0) {
            Html::redirect(Risk::getFormURLWithID($riskId));
        }
    }
    Html::back();
}

$id = (int) ($_GET['id'] ?? 0);
if ($id > 0) {
    $zone->check($id, READ);
} else {
    Session::checkRight(Iec62443Zone::RIGHTNAME, CREATE);
}

Menu::header(Iec62443Requirement::class, Iec62443Zone::getTypeName(1));
$zone->display(['id' => $id, 'kind' => (string) ($_GET['kind'] ?? '')]);
Html::footer();
