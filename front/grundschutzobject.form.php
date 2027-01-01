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
use GlpiPlugin\Grcmanager\GrundschutzCheck;
use GlpiPlugin\Grcmanager\GrundschutzObject;
use GlpiPlugin\Grcmanager\GrundschutzObjectItem;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\Risk;

// Issue #1873 : fiche d'un objet cible d'IT-Grundschutz, vérification de ses exigences, éléments rattachés et
// risque proposé. Droit de la rubrique, puis droit ET entité de la fiche visée (check) pour chaque écriture ;
// jeton CSRF vérifié par GLPI sur tout POST.
Session::checkRight(GrundschutzObject::RIGHTNAME, READ);
if (!GrundschutzObject::isModuleEnabled()) {
    throw new AccessDeniedHttpException();
}

$object = new GrundschutzObject();
if (isset($_POST['add'])) {
    Session::checkRight(GrundschutzObject::RIGHTNAME, CREATE);
    $object->check(-1, CREATE, $_POST);
    if ($object->add($_POST)) {
        Html::redirect($object->getLinkURL());
    }
    Html::back();
} elseif (isset($_POST['purge'])) {
    Session::checkRight(GrundschutzObject::RIGHTNAME, PURGE);
    $object->check((int) ($_POST['id'] ?? 0), PURGE);
    if ($object->delete(['id' => (int) $object->getID()], true)) {
        Html::redirect(GrundschutzObject::getSearchURL());
    }
    Html::back();
} elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    Session::checkRight(GrundschutzObject::RIGHTNAME, UPDATE);
    $object->check((int) ($_POST['id'] ?? 0), UPDATE);
    if (isset($_POST['update'])) {
        $object->update($_POST);
    } elseif (isset($_POST['save_check']) || isset($_POST['save_checks'])) {
        Html::redirect(GrundschutzCheck::handle($object, $_POST));
    } elseif (isset($_POST['link_item'])) {
        $itemtype = (string) ($_POST['itemtype'] ?? '');
        if (!GrundschutzObjectItem::link($object, $itemtype, (int) ($_POST['items_id'] ?? 0))) {
            Session::addMessageAfterRedirect(
                htmlescape(__('Choose an item that is not in this target object yet.', 'grcmanager')),
                false,
                ERROR
            );
        }
    } elseif (isset($_POST['unlink_item'])) {
        GrundschutzObjectItem::unlink($object, (int) ($_POST['link_id'] ?? 0));
    } elseif (isset($_POST['propose_risk'])) {
        Session::checkRight(Risk::$rightname, CREATE);
        $riskId = $object->proposeRisk();
        if ($riskId > 0) {
            Html::redirect(Risk::getFormURLWithID($riskId));
        }
    }
    Html::back();
}

$id = (int) ($_GET['id'] ?? 0);
if ($id > 0) {
    $object->check($id, READ);
} else {
    Session::checkRight(GrundschutzObject::RIGHTNAME, CREATE);
}

Menu::header(GrundschutzObject::class, GrundschutzObject::getTypeName(1));
$options = ['id' => $id];
// Choix de départ d'une nouvelle fiche, puis filtres de l'onglet « Vérification », que GLPI transmet à l'onglet.
$names = ['framework', 'general', 'gs_module', 'gs_obligation', 'gs_state', 'gs_page', 'gs_requirement'];
foreach ($names as $name) {
    if (is_scalar($_GET[$name] ?? null)) {
        $options[$name] = (string) $_GET[$name];
    }
}
$object->display($options);
Html::footer();
