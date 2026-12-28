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
use GlpiPlugin\Grcmanager\Compat\ReAuthentication;
use GlpiPlugin\Grcmanager\DataSubjectExecution;
use GlpiPlugin\Grcmanager\DataSubjectRequest;
use GlpiPlugin\Grcmanager\Services\Privacy\DataSubjectRequestRules;
use GlpiPlugin\Grcmanager\Services\Privacy\PersonalDataEraser;

// Issue #1531 : page du RGPD, refusée avec un message clair tant que la norme n'est pas active.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(DataSubjectRequest::class);

// Issue #1824 : exécution d'une demande d'exercice des droits dans GLPI. Chaque action exige le droit
// de modifier la demande, dans son entité (check() du cœur) ; le jeton CSRF est contrôlé par GLPI sur
// tout POST. L'anonymisation exige en plus le droit de supprimer définitivement dans le registre RGPD,
// le droit de modifier le compte, la confirmation explicite et l'empreinte de l'aperçu affiché.
$request = new DataSubjectRequest();
// GLPI 12 : mot de passe ressaisi avant de lire ou de modifier un compte, comme sur sa fiche. Appelé après le
// contrôle du droit sur la demande et avant toute action : GLPI rejoue ensuite la même requête.
$askPassword = static function (): void {
    if (User::canView()) {
        ReAuthentication::check(User::class);
    }
};
$tabUrl = static fn(int $id): string => DataSubjectRequest::getFormURLWithID($id)
    . '&forcetab=' . rawurlencode(DataSubjectExecution::class . '$1');

if (isset($_POST['set_subject'])) {
    $id = (int) ($_POST['id'] ?? 0);
    $request->check($id, UPDATE);
    $askPassword();
    if (!DataSubjectExecution::setSubject($request, (int) ($_POST['users_id_subject'] ?? 0))) {
        Session::addMessageAfterRedirect(
            htmlescape(__('This user account cannot be chosen.', 'grcmanager')),
            false,
            ERROR
        );
    }
    Html::redirect($tabUrl($id));
} elseif (isset($_POST['export_pdf'])) {
    $id = (int) ($_POST['id'] ?? 0);
    $request->check($id, UPDATE);
    $askPassword();
    $subjectId = DataSubjectExecution::subjectOf($id);
    if (!Document::canCreate() || DataSubjectExecution::readableUser($subjectId) === null) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $documentsId = DataSubjectExecution::attachAccessReport($request, $subjectId);
    Session::addMessageAfterRedirect(
        htmlescape($documentsId > 0
            ? __('The report of the personal data is attached to the request (Documents tab).', 'grcmanager')
            : __('The report could not be created.', 'grcmanager')),
        false,
        $documentsId > 0 ? INFO : ERROR
    );
    Html::redirect($tabUrl($id));
} elseif (isset($_POST['erase'])) {
    $id = (int) ($_POST['id'] ?? 0);
    $request->check($id, UPDATE);
    $askPassword();
    // Compte désigné mais non lisible : refus, comme pour l'aperçu.
    $subjectId = DataSubjectExecution::subjectOf($id);
    if ($subjectId > 0 && DataSubjectExecution::readableUser($subjectId) === null) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    if (empty($_POST['confirm'])) {
        Session::addMessageAfterRedirect(
            htmlescape(__('Tick the confirmation box to anonymize the account.', 'grcmanager')),
            false,
            ERROR
        );
        Html::redirect(DataSubjectExecution::getFormURL() . '?preview=' . $id);
    }
    $result = DataSubjectExecution::erase(
        $request,
        (int) ($_POST['users_id_subject'] ?? 0),
        (string) ($_POST['fingerprint'] ?? ''),
        !empty($_POST['mark_answered'])
    );
    if (!$result['done']) {
        Session::addMessageAfterRedirect(htmlescape($result['message']), false, ERROR);
        Html::redirect(DataSubjectExecution::getFormURL() . '?preview=' . $id);
    }
    Session::addMessageAfterRedirect(
        htmlescape(__(
            'The account is anonymized. The report is attached to the request (Documents tab).',
            'grcmanager'
        )),
        false,
        INFO
    );
    Html::redirect($tabUrl($id));
} elseif (isset($_GET['json'])) {
    $id = (int) $_GET['json'];
    $request->check($id, UPDATE);
    $askPassword();
    $subjectId = DataSubjectExecution::subjectOf($id);
    if (DataSubjectExecution::readableUser($subjectId) === null) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $json = DataSubjectExecution::accessJson($request, $subjectId);
    header('Content-Type: application/json; charset=UTF-8');
    header('Content-Disposition: attachment; filename="donnees-personnelles-demande-' . $id . '.json"');
    header('Content-Length: ' . strlen($json));
    echo $json;
    exit;
} else {
    $id = (int) ($_GET['preview'] ?? 0);
    if ($id <= 0) {
        // Page sans demande : la liste des demandes, avec le même droit.
        Session::checkRight(DataSubjectRequest::$rightname, READ);
        Html::redirect(DataSubjectRequest::getSearchURL());
    }
    $request->check($id, UPDATE);
    $askPassword();
    $subjectId = DataSubjectExecution::subjectOf($id);
    $subject = DataSubjectExecution::readableUser($subjectId);
    if ($subject === null && $subjectId > 0) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    if ($subject === null) {
        Session::addMessageAfterRedirect(
            htmlescape(__('Choose first the GLPI account of the person on the request.', 'grcmanager')),
            false,
            ERROR
        );
        Html::redirect($tabUrl($id));
    }

    \GlpiPlugin\Grcmanager\Menu::header(
        DataSubjectRequest::class,
        __('Anonymization of the account: preview', 'grcmanager')
    );
    \GlpiPlugin\Grcmanager\PageHelp::show('datasubjecterasure');

    TemplateRenderer::getInstance()->display('@grcmanager/privacy/erasure_preview.html.twig', [
        'request'      => $request,
        'request_url'  => $tabUrl($id),
        'form_url'     => DataSubjectExecution::getFormURL(),
        'subject_name' => (string) $subject->getFriendlyName(),
        'subject_url'  => User::getFormURLWithID($subjectId),
        'subject_id'   => $subjectId,
        'plan'         => PersonalDataEraser::plan($subjectId),
        'kept'         => DataSubjectExecution::keptCategories($subjectId),
        'blockers'     => DataSubjectExecution::erasureBlockers($request, $subject),
        'is_closed'    => DataSubjectRequestRules::isClosed((string) $request->fields['status']),
    ]);

    Html::footer();
}
