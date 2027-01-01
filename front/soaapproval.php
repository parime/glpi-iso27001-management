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
use GlpiPlugin\Grcmanager\Services\Control\SoaApprovalLogic;

// Issue #1531 : page propre à ISO 27001, refusée avec un message clair tant que la norme n'est pas active.
// Issue #1529 : l'accès à la norme est vérifié plus bas, un approbateur désigné n'ayant souvent aucun droit.
\GlpiPlugin\Grcmanager\ActiveStandards::checkActive(\GlpiPlugin\Grcmanager\SoaVersion::activeStandard());

global $CFG_GLPI;

// Issue #112 : approbation de la Déclaration d'Applicabilité par la direction. Lecture : même
// droit que la SoA ; demander une approbation : droit de modification ; répondre : être
// approbateur désigné de la version (vérifié par \GlpiPlugin\Grcmanager\SoaVersion::answer()). Un
// membre de la direction n'a souvent aucun droit sur le plugin : un approbateur qui a une version
// en attente accède quand même à cette page, limitée à ses propres versions à approuver.
// Issue #1529 : lire la SoA demande aussi l'accès au SMSI (SoaVersion::canView()).
$canRead   = (bool) \GlpiPlugin\Grcmanager\SoaVersion::canView();
$myPending = \GlpiPlugin\Grcmanager\SoaVersion::pendingForUser((int) Session::getLoginUserID());
// Issue #618 : versions qui attendent un approbateur absent que l'utilisateur remplace.
$onBehalf = \GlpiPlugin\Grcmanager\SoaVersion::pendingOnBehalf((int) Session::getLoginUserID());
$myPending = array_merge($myPending, $onBehalf);
if (!$canRead && $myPending === []) {
    \GlpiPlugin\Grcmanager\ActiveStandards::checkFor(\GlpiPlugin\Grcmanager\SoaVersion::class);
    Session::checkRight(\GlpiPlugin\Grcmanager\SoaVersion::$rightname, READ);
}

// PDF figé servi par cette page (et non par front/document.send.php, qui exige des droits sur
// les Documents) : lecteurs de la SoA, ou approbateur désigné de CETTE version en attente.
if (isset($_GET['pdf'])) {
    $versionId = (int) $_GET['pdf'];
    $allowed   = $canRead || in_array($versionId, array_map('intval', array_column($myPending, 'id')), true);
    $version   = new \GlpiPlugin\Grcmanager\SoaVersion();
    $document  = new Document();
    if (
        !$allowed
        || !$version->getFromDB($versionId)
        // Issue #536 : un lecteur ne lit que les versions des SoA de ses entités.
        || ($canRead && !$version->can($version->getID(), READ) && !in_array(
            $versionId,
            array_map('intval', array_column($myPending, 'id')),
            true
        ))
        || !$document->getFromDB((int) $version->fields['documents_id'])
    ) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
    $path = \GlpiPlugin\Grcmanager\DocumentState::path($document->fields);
    if ($path === '') {
        // Issue #2056 : fichier absent du disque, dit à qui pouvait le lire.
        \GlpiPlugin\Grcmanager\DocumentOpening::showMissing(
            $document->getName(),
            '',
            $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/soaapproval.php',
            \GlpiPlugin\Grcmanager\SoaVersion::getTypeName(1)
        );

        return;
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . basename((string) $document->fields['filename']) . '"');
    readfile($path);
    exit;
}

if (isset($_POST['request_approval'])) {
    \GlpiPlugin\Grcmanager\ActiveStandards::checkFor(\GlpiPlugin\Grcmanager\SoaVersion::class);
    Session::checkRight(\GlpiPlugin\Grcmanager\SoaVersion::$rightname, UPDATE);
    $id = \GlpiPlugin\Grcmanager\SoaVersion::requestApproval(
        array_map('intval', (array) ($_POST['approvers'] ?? [])),
        trim((string) ($_POST['comment'] ?? ''))
    );
    if ($id > 0) {
        Session::addMessageAfterRedirect(__('Version frozen and sent to the approvers.', 'grcmanager'));
    }
    Html::redirect($CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/soaapproval.php');
}

if (isset($_POST['answer'])) {
    $approve = ($_POST['decision'] ?? '') === 'approve';
    $comment = trim((string) ($_POST['comment'] ?? ''));
    if (!$approve && $comment === '') {
        Session::addMessageAfterRedirect(__('Please give the reason for the rejection.', 'grcmanager'), false, ERROR);
    } elseif (
        (int) ($_POST['on_behalf_of'] ?? 0) > 0
            ? \GlpiPlugin\Grcmanager\SoaVersion::answer(
                (int) ($_POST['versions_id'] ?? 0),
                (int) $_POST['on_behalf_of'],
                $approve,
                $comment,
                (int) Session::getLoginUserID()
            )
            : \GlpiPlugin\Grcmanager\SoaVersion::answer(
                (int) ($_POST['versions_id'] ?? 0),
                (int) Session::getLoginUserID(),
                $approve,
                $comment
            )
    ) {
        Session::addMessageAfterRedirect($approve
            ? __('Approval recorded.', 'grcmanager')
            : __('Rejection recorded.', 'grcmanager'));
    } else {
        Session::addMessageAfterRedirect(__('This version is not awaiting your answer.', 'grcmanager'), false, ERROR);
    }
    Html::redirect($CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/soaapproval.php');
}

\GlpiPlugin\Grcmanager\Menu::header(\GlpiPlugin\Grcmanager\Control::class, __('SoA approval', 'grcmanager'));
// Barre de la rubrique : retour à la SoA (absente pour un approbateur sans droit de lecture).
if ($canRead) {
    \GlpiPlugin\Grcmanager\Menu::showSection(\GlpiPlugin\Grcmanager\Control::class);
}
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('soaapproval');

global $DB, $CFG_GLPI;

$lastApproved = \GlpiPlugin\Grcmanager\SoaVersion::latest(SoaApprovalLogic::VERSION_APPROVED);
$pending      = \GlpiPlugin\Grcmanager\SoaVersion::latest(SoaApprovalLogic::VERSION_PENDING);
$state        = SoaApprovalLogic::currentState(
    $lastApproved !== null ? (string) $lastApproved['fingerprint'] : null,
    \GlpiPlugin\Grcmanager\SoaVersion::currentFingerprint()
);

$statuses = \GlpiPlugin\Grcmanager\SoaVersion::getStatuses();
$answers  = \GlpiPlugin\Grcmanager\SoaVersion::getAnswerLabels();
$selfUrl  = $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/soaapproval.php';
$history  = [];
$documents = (new \GlpiPlugin\Grcmanager\DocumentState())->load(array_column($myPending, 'documents_id'));
// Historique et état de la SoA : réservés aux lecteurs de la SoA (un approbateur sans droit ne
// voit que ses propres versions à approuver).
$historyRows = $canRead
    ? $DB->request([
        'FROM'  => \GlpiPlugin\Grcmanager\SoaVersion::getTable(),
        // Issue #536 : versions de la SoA suivie par l'entité active.
        'WHERE' => \GlpiPlugin\Grcmanager\SoaVersion::entityCriteria(),
        'ORDER' => 'version DESC',
    ])
    : [];
$historyRows = iterator_to_array($historyRows, false);
$documents->load(array_column($historyRows, 'documents_id'));
foreach ($historyRows as $row) {
    $approvers = \GlpiPlugin\Grcmanager\SoaVersion::getApprovers((int) $row['id']);
    foreach ($approvers as &$approver) {
        $approver['status_label']  = $answers[$approver['status']] ?? $approver['status'];
        $approver['date_answered'] = Html::convDateTime($approver['date_answered']);
    }
    unset($approver);
    $history[] = [
        'id'           => (int) $row['id'],
        'version'      => (int) $row['version'],
        'status'       => (string) $row['status'],
        'status_label' => $statuses[$row['status']] ?? $row['status'],
        'requested_at' => Html::convDateTime($row['date_creation']),
        'requested_by' => getUserName((int) $row['users_id']),
        'answered_at'  => Html::convDateTime($row['date_answered']),
        'comment'      => (string) ($row['comment'] ?? ''),
        'pdf_sha256'   => (string) ($row['pdf_sha256'] ?? ''),
        'pdf'          => $documents->frozen((int) $row['documents_id'], $selfUrl . '?pdf=' . (int) $row['id']),
        'approvers'    => $approvers,
    ];
}

$canRequest = (bool) \GlpiPlugin\Grcmanager\SoaVersion::canUpdate();

\Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/soa_approval.html.twig', [
    'state'          => $state,
    'last_approved'  => $lastApproved === null ? null : [
        'version'     => (int) $lastApproved['version'],
        'answered_at' => Html::convDateTime($lastApproved['date_answered']),
    ],
    'pending'        => $pending === null ? null : ['version' => (int) $pending['version']],
    'my_pending'     => array_map(static fn (array $row): array => [
        'id'           => (int) $row['id'],
        'version'      => (int) $row['version'],
        'requested_by' => getUserName((int) $row['users_id']),
        'comment'      => (string) ($row['comment'] ?? ''),
        'pdf'          => $documents->frozen((int) $row['documents_id'], $selfUrl . '?pdf=' . (int) $row['id']),
        'on_behalf_of'   => (int) ($row['on_behalf_of'] ?? 0),
        'on_behalf_name' => (string) ($row['on_behalf_name'] ?? ''),
        'absent_until'   => (string) ($row['absent_until'] ?? ''),
    ], $myPending),
    'can_read'       => $canRead,
    'history'        => $history,
    'can_request'    => $canRequest,
    'approver_dropdown' => $canRequest ? \GlpiPlugin\Grcmanager\SoaVersion::approverDropdown() : '',
    'csrf_token'     => Csrf::token(),
    'soa_url'        => \GlpiPlugin\Grcmanager\Control::getSearchURL(),
]);

Html::footer();
