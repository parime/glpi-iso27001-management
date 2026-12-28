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
use GlpiPlugin\Grcmanager\SupplierCriticality;

// Issue #1867 : envois du cadre « Criticité inhérente » de l'onglet Sécurité d'un fournisseur. Droit de
// modifier les risques fournisseurs, fournisseur visible et entité accessible (contrôlés par
// SupplierCriticality). Le jeton CSRF est contrôlé par GLPI sur tout POST.
Session::checkRight(SupplierCriticality::RIGHTNAME, READ);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Html::redirect(SupplierCriticality::getSearchURL());
}
Session::checkRight(SupplierCriticality::RIGHTNAME, UPDATE);

$suppliersId = (int) ($_POST['suppliers_id'] ?? 0);

if (isset($_POST['save_criticality'])) {
    $error = SupplierCriticality::save($suppliersId, $_POST);
    if ($error === 'rights') {
        throw new AccessDeniedHttpException();
    }
    if ($error !== '') {
        Session::addMessageAfterRedirect(htmlescape(SupplierCriticality::errorMessage($error)), false, ERROR);
    } else {
        Session::addMessageAfterRedirect(htmlescape(__('Criticality of the supplier saved.', 'grcmanager')));
    }
} elseif (isset($_POST['apply_reviews'])) {
    $count = SupplierCriticality::applyReviews(
        $suppliersId,
        is_array($_POST['risks'] ?? null) ? $_POST['risks'] : [],
        SupplierCriticality::today()
    );
    if ($count === null) {
        throw new AccessDeniedHttpException();
    }
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        __('%d reassessment date(s) updated.', 'grcmanager'),
        $count
    )));
}
Html::back();
