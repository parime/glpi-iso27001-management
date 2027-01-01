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

use Glpi\Application\View\TemplateRenderer;
use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\Http\NotFoundHttpException;
use GlpiPlugin\Grcmanager\EffectivenessReview;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\NonconformityAction;
use GlpiPlugin\Grcmanager\NonconformityActionTab as Tab;

// Issue #2060 : actions d'une non-conformité et vérification de leur efficacité. Ni menu ni liste propres :
// chaque envoi revient sur l'onglet « Actions ». Il faut pouvoir modifier la fiche visée (droit, entité et
// norme) ; une action est cherchée par son identifiant, et sa fiche vient d'elle, jamais du formulaire.
// Jeton CSRF vérifié par GLPI.
Session::checkRight(Nonconformity::$rightname, READ);

$actionId = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
$current = null;
if ($actionId > 0) {
    $current = NonconformityAction::get($actionId);
    if ($current === null) {
        throw new NotFoundHttpException();
    }
}
$findingId = $current !== null
    ? (int) $current[NonconformityAction::FK]
    : (int) ($_POST[NonconformityAction::FK] ?? 0);
if ($findingId <= 0) {
    // Ouverture directe, sans action : la liste des non-conformités.
    Html::redirect(Nonconformity::getSearchURL());
}
$finding = new Nonconformity();
$finding->check($findingId, $_POST === [] ? READ : UPDATE);

if ($_POST === []) {
    // Lecture seule, ou fiche vérifiée : l'onglet montre déjà toute l'action.
    if (!$finding->can($findingId, UPDATE) || NonconformityAction::isLocked($finding)) {
        Html::redirect(Tab::url($findingId));
    }
    Menu::header(Nonconformity::class, __('Edit the action', 'grcmanager'));
    TemplateRenderer::getInstance()->display('@grcmanager/nonconformity_action_form.html.twig', [
        'finding_id'    => $findingId,
        'finding_title' => (string) $finding->fields['title'],
        'entities_id'   => (int) $finding->fields['entities_id'],
        'back_url'      => Tab::url($findingId),
        'action_url'    => Tab::formUrl(),
        'values'        => Tab::kept(Tab::FORM_EDIT, $actionId) + (array) $current,
    ] + Tab::choices($finding));
    Html::footer();

    return;
}

$form = '';
$error = '';
$done = '';
if (isset($_POST['save_action'])) {
    $form = $current === null ? Tab::FORM_ACTION : Tab::FORM_EDIT;
    $file = $_FILES['evidence_file'] ?? null;
    $uploaded = 0;
    if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        // Mêmes droits que l'onglet Documents de la fiche.
        if (!$finding->canAddItem('Document') || !Document::canCreate()) {
            throw new AccessDeniedHttpException();
        }
        $uploaded = NonconformityAction::storeEvidence($finding, $file);
        $error = $uploaded > 0 ? '' : __('The file was not accepted. Nothing was saved.', 'grcmanager');
    }
    if ($error === '') {
        $error = NonconformityAction::save(
            $finding,
            ($uploaded > 0 ? ['documents_id' => $uploaded] : []) + $_POST,
            $current
        );
        if ($error !== '' && $uploaded > 0) {
            // Action refusée : le fichier envoyé pour elle ne reste pas.
            (new Document())->delete(['id' => $uploaded], true);
        }
    }
    $done = __('Action saved.', 'grcmanager');
} elseif (isset($_POST['delete_action']) && $current !== null) {
    $error = NonconformityAction::delete($finding, $current);
    $done = __('Action deleted.', 'grcmanager');
} elseif (isset($_POST['save_plan'])) {
    $form = Tab::FORM_PLAN;
    $error = EffectivenessReview::plan($finding, $_POST);
    $done = __('Effectiveness check planned.', 'grcmanager');
} elseif (isset($_POST['save_result'])) {
    $form = Tab::FORM_RESULT;
    $error = EffectivenessReview::record($finding, $_POST);
    $done = __('Result of the effectiveness check recorded.', 'grcmanager');
}

if ($error !== '') {
    Session::addMessageAfterRedirect(htmlescape($error), false, ERROR);
    if ($form !== '') {
        Tab::keep($form, $form === Tab::FORM_EDIT ? $actionId : $findingId, $_POST);
    }
    Html::redirect($form === Tab::FORM_EDIT ? Tab::formUrl() . '?id=' . $actionId : Tab::url($findingId));
}
if ($done !== '') {
    Session::addMessageAfterRedirect(htmlescape($done));
}
Html::redirect(Tab::url($findingId));
