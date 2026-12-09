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

use Glpi\Exception\Http\NotFoundHttpException;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\PageHelp;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\ResponsibilityActivity;
use GlpiPlugin\Grcmanager\ResponsibilityVersion;
use GlpiPlugin\Grcmanager\Services\Responsibility\MatrixVersionRules;

/**
 * Issue #1415 : approbation de la matrice des responsabilités par la direction, historique des
 * révisions et revue annuelle. Lecture : droit de lire la matrice ; demander une approbation : droit
 * de la modifier ; répondre : être approbateur désigné de la version (vérifié par
 * ResponsibilityVersion::answer()). Un membre de la direction n'a souvent aucun droit sur le
 * plugin : un approbateur qui a une version en attente ouvre quand même cette page, limitée à ses
 * propres versions à approuver. Le jeton CSRF est contrôlé par GLPI sur tout POST.
 */
$usersId = (int) Session::getLoginUserID();
$canRead = ResponsibilityVersion::canView();
$myPending = ResponsibilityVersion::pendingForUser($usersId);
if (!$canRead && $myPending === []) {
    Session::checkRight(ResponsibilityActivity::$rightname, READ);
}
$selfUrl = ResponsibilityVersion::getPageURL();

if (isset($_GET['pdf'])) {
    $version = new ResponsibilityVersion();
    if (
        !$version->getFromDB((int) $_GET['pdf'])
        || !ResponsibilityVersion::canReadVersion($version->fields, $usersId)
    ) {
        throw new NotFoundHttpException();
    }
    $pdf = PdfRenderer::renderHtmlToPdf(ResponsibilityVersion::renderPdf($version->fields));
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="matrice-responsabilites-version-'
        . (int) $version->fields['version'] . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

if (isset($_POST['request_approval'])) {
    Session::checkRight(ResponsibilityActivity::$rightname, UPDATE);
    $id = ResponsibilityVersion::requestApproval(
        array_map('intval', (array) ($_POST['approvers'] ?? [])),
        (string) ($_POST['reason'] ?? ''),
        (string) ($_POST['comment'] ?? ''),
        $_POST['date_next_review'] ?? null
    );
    if ($id > 0) {
        Session::addMessageAfterRedirect(__('Version frozen and sent to the approvers.', 'grcmanager'));
    }
    Html::redirect($selfUrl);
}

if (isset($_POST['answer'])) {
    $approve = ($_POST['decision'] ?? '') === 'approve';
    $comment = trim((string) ($_POST['comment'] ?? ''));
    if (!$approve && $comment === '') {
        Session::addMessageAfterRedirect(__('Please give the reason for the rejection.', 'grcmanager'), false, ERROR);
    } elseif (ResponsibilityVersion::answer((int) ($_POST['versions_id'] ?? 0), $usersId, $approve, $comment)) {
        \GlpiPlugin\Grcmanager\MySpace::forgetCount();
        Session::addMessageAfterRedirect($approve
            ? __('Approval recorded.', 'grcmanager')
            : __('Rejection recorded.', 'grcmanager'));
    } else {
        Session::addMessageAfterRedirect(__('This version is not awaiting your answer.', 'grcmanager'), false, ERROR);
    }
    // Un approbateur sans droit sur la matrice n'a plus rien à voir ici une fois sa réponse donnée :
    // retour à « Mon espace GRC ».
    Html::redirect(
        $canRead || ResponsibilityVersion::pendingForUser($usersId) !== []
            ? $selfUrl
            : \GlpiPlugin\Grcmanager\MySpace::getSearchURL()
    );
}

Menu::header(ResponsibilityVersion::MENU_KEY, __('Matrix approval', 'grcmanager'), $selfUrl);
Menu::showSection(ResponsibilityVersion::MENU_KEY);
// Encadré « À quoi sert cette page ? ».
PageHelp::show('responsibilityapproval');

$canRequest = $canRead && ResponsibilityVersion::canRequest();
\Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/responsibility_approval.html.twig', [
    'can_read'          => $canRead,
    'can_request'       => $canRequest,
    'status'            => $canRead ? ResponsibilityVersion::status() : null,
    'history'           => $canRead ? ResponsibilityVersion::history() : [],
    'my_pending'        => array_map(static fn (array $row): array => [
        'id'      => (int) $row['id'],
        'version' => (int) $row['version'],
        'author'  => (string) getUserName((int) $row['users_id']),
        'reason'  => (string) ($row['reason'] ?? ''),
        'comment' => (string) ($row['comment'] ?? ''),
        'changes' => ResponsibilityVersion::changeRows(ResponsibilityVersion::decode($row, 'changes')),
        'since'   => (int) (ResponsibilityVersion::decode($row, 'changes')['since'] ?? 0),
        'pdf_url' => $selfUrl . '?pdf=' . (int) $row['id'],
    ], $myPending),
    'approver_dropdown' => $canRequest ? \GlpiPlugin\Grcmanager\SoaVersion::approverDropdown() : '',
    'default_review'    => MatrixVersionRules::nextReviewDate(date('Y-m-d')),
    'self_url'          => $selfUrl,
    'matrix_url'        => ResponsibilityActivity::getSearchURL(),
]);

Html::footer();
