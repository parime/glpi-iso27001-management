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

use GlpiPlugin\Grcmanager\Compat\Csrf;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\DocumentOpening;
use GlpiPlugin\Grcmanager\DocumentState;
use GlpiPlugin\Grcmanager\PolicyVersion;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyApprovalConfig;

// Issue #611 : approbation des politiques de sécurité par la direction. Répondre : être approbateur
// désigné d'une version en attente (vérifié par PolicyVersion::answer()), sans droit sur le plugin.
// Demander, retirer, préparer une nouvelle version, désigner les approbateurs : droit de modifier la
// politique. Historique et PDF : lecture des politiques (ou approbateur désigné de la version).
$usersId   = (int) Session::getLoginUserID();
$canRead   = Session::haveRight(Policy::$rightname, READ);
// Issue #618 : avec les versions qui attendent un approbateur absent que l'utilisateur remplace.
$myPending = array_merge(PolicyVersion::pendingForUser($usersId), PolicyVersion::pendingOnBehalf($usersId));
$selfUrl   = PolicyVersion::getPageURL();

/** Politique du formulaire, modifiable par l'utilisateur, sinon accès refusé. */
$editablePolicy = static function (): Policy {
    Session::checkRight(Policy::$rightname, UPDATE);
    $policy = new Policy();
    if (!$policy->can((int) ($_POST['policies_id'] ?? 0), UPDATE)) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }

    return $policy;
};

// PDF figé servi par cette page (et non par front/document.send.php, qui exige des droits sur les
// Documents) : lecteurs des politiques, ou approbateur désigné de CETTE version.
if (isset($_GET['pdf'])) {
    $versionId = (int) $_GET['pdf'];
    $version   = new PolicyVersion();
    $document  = new Document();
    if (
        !PolicyVersion::canReadPdf($versionId, $usersId)
        || !$version->getFromDB($versionId)
        || !$document->getFromDB((int) $version->fields['documents_id'])
    ) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
    $path = DocumentState::path($document->fields);
    if ($path === '') {
        // Issue #2056 : fichier absent du disque, dit à qui pouvait le lire.
        DocumentOpening::showMissing($document->getName(), '', $selfUrl, __('Policy approval', 'grcmanager'));

        return;
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . basename((string) $document->fields['filename']) . '"');
    readfile($path);
    exit;
}

// Historique des approbations d'une politique, en PDF (preuve pour l'audit, A.5.1).
if (isset($_GET['export'])) {
    Session::checkRight(Policy::$rightname, READ);
    $policy = new Policy();
    if (!$policy->can((int) $_GET['export'], READ)) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $pdf = \GlpiPlugin\Grcmanager\Pdf\PdfRenderer::renderHtmlToPdf(
        PolicyVersion::renderRecordHtml($policy, PolicyVersion::getVersions($policy->getID()))
    );
    \GlpiPlugin\Grcmanager\AuditLog::record('export', Policy::class, $policy->getID(), 0, 'success', [
        'format' => 'pdf', 'report' => 'approval_history',
    ]);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="approbations-politique-' . $policy->getID() . '.pdf"');
    echo $pdf;
    exit;
}

if (isset($_POST['answer'])) {
    $versionId = (int) ($_POST['versions_id'] ?? 0);
    $approve = ($_POST['decision'] ?? '') === 'approve';
    $comment = trim((string) ($_POST['comment'] ?? ''));
    if (!$approve && $comment === '') {
        $message = __('Please give the reason for the rejection.', 'grcmanager');
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);
    } elseif (
        (int) ($_POST['on_behalf_of'] ?? 0) > 0
            ? PolicyVersion::answer($versionId, (int) $_POST['on_behalf_of'], $approve, $comment, $usersId)
            : PolicyVersion::answer($versionId, $usersId, $approve, $comment)
    ) {
        Session::addMessageAfterRedirect(htmlescape($approve
            ? __('Approval recorded.', 'grcmanager')
            : __('Rejection recorded.', 'grcmanager')));
    } else {
        $message = __('This version is not awaiting your answer.', 'grcmanager');
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);
    }
    // Un approbateur sans droit sur les politiques qui n'a plus rien à approuver retourne à son
    // espace, ouvert à toute session (cette page lui serait refusée).
    $stillPending = PolicyVersion::pendingForUser($usersId) !== [] || PolicyVersion::pendingOnBehalf($usersId) !== [];
    Html::redirect($canRead || $stillPending
        ? $selfUrl
        : \GlpiPlugin\Grcmanager\MySpace::getSearchURL());
}

if (isset($_POST['save_approvers'])) {
    $policy = $editablePolicy();
    PolicyVersion::setDesignated(
        $policy,
        PolicyApprovalConfig::fromForm(
            (array) ($_POST['approver_users'] ?? []),
            (array) ($_POST['approver_groups'] ?? [])
        ),
        (int) ($_POST['approval_quorum'] ?? -1)
    );
    Session::addMessageAfterRedirect(htmlescape(__('Approvers saved.', 'grcmanager')));
    Html::back();
}

if (isset($_POST['submit_approval'])) {
    $policy = $editablePolicy();
    if (PolicyVersion::submit($policy, trim((string) ($_POST['comment'] ?? ''))) > 0) {
        Session::addMessageAfterRedirect(htmlescape(__('Version frozen and sent to the approvers.', 'grcmanager')));
    }
    Html::back();
}

if (isset($_POST['withdraw'])) {
    $policy = $editablePolicy();
    $versionId = (int) ($_POST['versions_id'] ?? 0);
    $version = new PolicyVersion();
    if (
        $version->getFromDB($versionId)
        && (int) $version->fields['plugin_grcmanager_policies_id'] === $policy->getID()
        && PolicyVersion::withdraw($versionId)
    ) {
        $message = __('Approval request withdrawn: the content can be modified again.', 'grcmanager');
        Session::addMessageAfterRedirect(htmlescape($message));
    }
    Html::back();
}

if (isset($_POST['new_version_submit'])) {
    $policy = $editablePolicy();
    if (PolicyVersion::prepareNewVersion($policy, (string) ($_POST['new_version'] ?? ''))) {
        $message = __('New version prepared: the policy is back to draft until it is approved.', 'grcmanager');
        Session::addMessageAfterRedirect(htmlescape($message));
    }
    Html::back();
}

// Page de l'approbateur : ses versions en attente. Sans droit de lecture des politiques, seuls les
// approbateurs qui ont une version en attente y accèdent.
if (!$canRead && $myPending === []) {
    Session::checkRight(Policy::$rightname, READ);
}

\GlpiPlugin\Grcmanager\Menu::header(Policy::class, __('Policy approval', 'grcmanager'));
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('policyapproval');

$rows = [];
$documents = (new DocumentState())->load(array_column($myPending, 'documents_id'));
foreach ($myPending as $row) {
    $rows[] = [
        'id'           => (int) $row['id'],
        'title'        => (string) $row['title'],
        'version'      => (string) $row['version'],
        'requested_by' => getUserName((int) $row['users_id']),
        'requested_at' => Html::convDateTime($row['date_creation']),
        'comment'      => (string) ($row['comment'] ?? ''),
        'rule'         => PolicyVersion::ruleLabel((int) $row['quorum']),
        'pdf'          => $documents->frozen((int) $row['documents_id'], $selfUrl . '?pdf=' . (int) $row['id']),
        'pdf_sha256'   => (string) $row['pdf_sha256'],
        'on_behalf_of'   => (int) ($row['on_behalf_of'] ?? 0),
        'on_behalf_name' => (string) ($row['on_behalf_name'] ?? ''),
        'absent_until'   => (string) ($row['absent_until'] ?? ''),
    ];
}

\Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/policy_approval.html.twig', [
    'my_pending'   => $rows,
    'action'       => $selfUrl,
    'csrf_token'   => Csrf::token(),
    'policies_url' => $canRead ? Policy::getSearchURL() : '',
]);

Html::footer();
