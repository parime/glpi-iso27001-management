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
use GlpiPlugin\Grcmanager\CcmAnswer;
use GlpiPlugin\Grcmanager\CcmRegister;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\SupplierQuestionnaireTemplate;

// Issue #1875 : fiche d'une réponse CAIQ, réponses choisies dans le tableau d'un domaine et modèle de
// questionnaire fournisseur. Référentiel actif, droit et entité de chaque fiche contrôlés (check() du
// cœur) ; jeton CSRF contrôlé par GLPI sur tout POST.
if (!CcmAnswer::canView()) {
    throw new AccessDeniedHttpException();
}
$answer = new CcmAnswer();

if (isset($_POST['save_answers'])) {
    if (!CcmAnswer::canUpdate()) {
        throw new AccessDeniedHttpException();
    }
    $updated = CcmAnswer::saveTable((array) ($_POST['rows'] ?? []));
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        _n('%d answer updated.', '%d answers updated.', $updated, 'grcmanager'),
        $updated
    )));
    Html::back();
} elseif (isset($_POST['create_template'])) {
    Session::checkRight(SupplierQuestionnaireTemplate::$rightname, CREATE);
    $templateId = CcmRegister::createSupplierTemplate((array) ($_POST['domains'] ?? []));
    if ($templateId > 0) {
        Html::redirect(SupplierQuestionnaireTemplate::getFormURLWithID($templateId));
    }
    Session::addMessageAfterRedirect(htmlescape(__('Choose at least one domain.', 'grcmanager')), false, ERROR);
    Html::back();
} elseif (isset($_POST['update'])) {
    $answer->check((int) ($_POST['id'] ?? 0), UPDATE);
    $answer->update($_POST);
    Html::back();
} else {
    $id = (int) ($_GET['id'] ?? 0);
    $answer->check($id, READ);
    Menu::header(CcmAnswer::class, CcmAnswer::getTypeName(1));
    $answer->display(['id' => $id]);
    Html::footer();
}
