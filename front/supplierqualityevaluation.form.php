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
use GlpiPlugin\Grcmanager\SupplierQualityEvaluation;

// Issue #1507 (lot 7) : saisie de l'onglet « Qualité » d'un fournisseur (ISO 9001, 8.4) : ajout ou suppression
// d'une évaluation sur les critères qualité. Norme ISO 9001 active et accessible, droit de la rubrique
// « Qualité » (création ou suppression dans l'entité du fournisseur : check() du cœur), lecture du
// fournisseur. Le jeton CSRF est contrôlé par GLPI sur tout POST.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(SupplierQualityEvaluation::class);
Session::checkRight(SupplierQualityEvaluation::RIGHTNAME, READ);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Html::redirect(SupplierQualityEvaluation::getSearchURL());
}

$supplier = new Supplier();
if (
    !$supplier->getFromDB((int) ($_POST['suppliers_id'] ?? 0))
    || !SupplierQualityEvaluation::canViewSupplier($supplier)
) {
    throw new AccessDeniedHttpException();
}

if (isset($_POST['add_evaluation'])) {
    // Entité de la future évaluation : celle du fournisseur (check() lit le tableau par référence).
    $input = [
        'entities_id'  => (int) $supplier->fields['entities_id'],
        'is_recursive' => (int) ($supplier->fields['is_recursive'] ?? 0),
    ];
    (new SupplierQualityEvaluation())->check(-1, CREATE, $input);
    if (SupplierQualityEvaluation::evaluate($supplier, $_POST) > 0) {
        Session::addMessageAfterRedirect(htmlescape(__('Quality evaluation recorded.', 'grcmanager')));
    }
} elseif (isset($_POST['purge_evaluation'])) {
    $evaluation = new SupplierQualityEvaluation();
    $evaluationId = (int) ($_POST['id'] ?? 0);
    // L'évaluation doit être celle du fournisseur du formulaire.
    if (
        !$evaluation->getFromDB($evaluationId)
        || (int) $evaluation->fields['suppliers_id'] !== (int) $supplier->getID()
    ) {
        throw new AccessDeniedHttpException();
    }
    $evaluation->check($evaluationId, PURGE);
    $evaluation->delete(['id' => $evaluationId], true);
}
Html::back();
