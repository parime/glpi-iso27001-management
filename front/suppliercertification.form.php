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

use GlpiPlugin\Grcmanager\SupplierCertification;
use GlpiPlugin\Grcmanager\SupplierRisk;

// Issue #1867 : fiche d'une certification ou pièce de sécurité d'un fournisseur. Droits des risques
// fournisseurs, dans l'entité du fournisseur : check() vérifie le droit et l'élément pour chaque
// écriture. Le jeton CSRF est contrôlé par GLPI.
$item = new SupplierCertification();

if (isset($_POST['add'])) {
    $item->check(-1, CREATE, $_POST);
    $newID = (int) $item->add($_POST);
    if ($newID > 0) {
        // La fiche créée porte l'onglet Documents, où joindre la pièce.
        Html::redirect(SupplierCertification::getFormURLWithID($newID));
    }
    Html::back();
} elseif (isset($_POST['purge'])) {
    $item->check((int) ($_POST['id'] ?? 0), PURGE);
    $suppliersId = (int) $item->fields['suppliers_id'];
    $item->delete($_POST, true);
    Html::redirect(SupplierCertification::supplierTabUrl($suppliersId));
} elseif (isset($_POST['update'])) {
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $item->update($_POST);
    Html::back();
} else {
    Session::checkRight(SupplierCertification::RIGHTNAME, READ);
    $id = (int) ($_GET['id'] ?? 0);
    $suppliersId = (int) ($_GET['suppliers_id'] ?? 0);
    if ($id <= 0 && $suppliersId <= 0) {
        // Une pièce s'ajoute depuis l'onglet Sécurité de son fournisseur.
        Html::redirect(SupplierCertification::getSearchURL());
    }

    \GlpiPlugin\Grcmanager\Menu::header(SupplierRisk::class, SupplierCertification::getTypeName(1));

    $item->display(['id' => $id, 'suppliers_id' => $suppliersId]);

    Html::footer();
}
