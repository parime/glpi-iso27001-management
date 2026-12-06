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


use GlpiPlugin\Grcmanager\SupplierPosture;

// Issue #875 : posture externe passive d'un fournisseur (onglet Sécurité de la fiche Fournisseur,
// onglet « Posture externe » de l'évaluation). Envois seulement : saisie du domaine et « Vérifier
// maintenant ». Droits des risques fournisseurs ; le fournisseur doit être visible dans les entités
// de la session (contrôlé par SupplierPosture).
Session::checkRight(SupplierPosture::RIGHTNAME, READ);

$suppliersId = (int) ($_POST['suppliers_id'] ?? 0);

if (isset($_POST['save_posture_domain'])) {
    Session::checkRight(SupplierPosture::RIGHTNAME, UPDATE);
    $error = SupplierPosture::saveDomain($suppliersId, (string) ($_POST['domain'] ?? ''));
    if ($error !== '') {
        Session::addMessageAfterRedirect(htmlescape(SupplierPosture::errorMessage($error)), false, ERROR);
    } else {
        Session::addMessageAfterRedirect(htmlescape(__('Domain of the supplier saved.', 'grcmanager')));
    }
    Html::back();
}

if (isset($_POST['check_posture'])) {
    Session::checkRight(SupplierPosture::RIGHTNAME, UPDATE);
    $error = SupplierPosture::checkSupplier($suppliersId);
    if ($error !== '') {
        Session::addMessageAfterRedirect(htmlescape(SupplierPosture::errorMessage($error)), false, ERROR);
    } else {
        Session::addMessageAfterRedirect(htmlescape(__('External posture of the supplier checked.', 'grcmanager')));
    }
    Html::back();
}

// Aucun écran propre : les résultats sont sur la fiche du fournisseur.
Html::redirect(Supplier::getSearchURL());
