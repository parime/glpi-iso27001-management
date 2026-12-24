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

use GlpiPlugin\Grcmanager\SupplierSecNumCloud;

// Issue #1813 : qualification SecNumCloud d'un fournisseur (onglet Sécurité de la fiche Fournisseur).
// Envoi seulement ; droits des risques fournisseurs, fournisseur visible dans les entités de la
// session (contrôlé par SupplierSecNumCloud::save()).
Session::checkRight(SupplierSecNumCloud::RIGHTNAME, READ);

if (isset($_POST['save_secnumcloud'])) {
    Session::checkRight(SupplierSecNumCloud::RIGHTNAME, UPDATE);
    $error = SupplierSecNumCloud::save(
        (int) ($_POST['suppliers_id'] ?? 0),
        !empty($_POST['is_qualified']),
        (string) ($_POST['qualification_end'] ?? ''),
        (string) ($_POST['service'] ?? '')
    );
    if ($error === 'rights') {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    if ($error !== '') {
        Session::addMessageAfterRedirect(htmlescape(SupplierSecNumCloud::errorMessage($error)), false, ERROR);
    } else {
        Session::addMessageAfterRedirect(
            htmlescape(__('SecNumCloud qualification of the supplier saved.', 'grcmanager')),
        );
    }
    Html::back();
}

// Aucun écran propre : la qualification est sur la fiche du fournisseur.
Html::redirect(Supplier::getSearchURL());
