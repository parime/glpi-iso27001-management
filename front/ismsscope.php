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
use GlpiPlugin\Grcmanager\ContextItem;
use GlpiPlugin\Grcmanager\IsmsScope;
use GlpiPlugin\Grcmanager\IsmsScopeVersion;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\MySpace;
use GlpiPlugin\Grcmanager\PageHelp;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Scope\IsmsScopeRules;

/**
 * Issue #1863 : périmètre du SMSI (exigence 4.3) de l'entité active : déclaration, éléments inclus,
 * exclus et interfaces, contrôles de cohérence, approbation par la direction, historique et PDF.
 *
 * Lecture : droit de lecture de la rubrique « Organisation du SMSI » et accès au SMSI ;
 * modification et demande d'approbation : droit de modifier ; réponse : être approbateur désigné
 * de la version (vérifié par IsmsScopeVersion::answer()). Un approbateur sans droit sur le plugin
 * ouvre la page, limitée à ses versions à approuver. Le jeton CSRF est contrôlé par GLPI sur tout
 * POST.
 */
$usersId = (int) Session::getLoginUserID();
$canRead = IsmsScope::canView();
$myPending = IsmsScopeVersion::pendingForUser($usersId);
if (!$canRead && $myPending === []) {
    Session::checkRight(IsmsScope::RIGHTNAME, READ);
    if (!IsmsScope::canView()) {
        throw new AccessDeniedHttpException();
    }
}
$selfUrl = IsmsScope::getPageURL();

if (isset($_GET['pdf'])) {
    $version = new IsmsScopeVersion();
    if (!$version->getFromDB((int) $_GET['pdf']) || !IsmsScopeVersion::canReadVersion($version->fields, $usersId)) {
        throw new NotFoundHttpException();
    }
    $pdf = PdfRenderer::renderHtmlToPdf(IsmsScopeVersion::renderPdf($version->fields));
    header('Content-Type: application/pdf');
    $number = (int) $version->fields['version'];
    header('Content-Disposition: inline; filename="perimetre-smsi-version-' . $number . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

if (isset($_GET['draft_pdf'])) {
    if (!$canRead) {
        throw new AccessDeniedHttpException();
    }
    $pdf = PdfRenderer::renderHtmlToPdf(IsmsScopeVersion::renderDraftPdf());
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="perimetre-smsi-brouillon.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

$editActions = ['save_statement', 'add_item', 'remove_item', 'request_approval'];
foreach ($editActions as $action) {
    if (isset($_POST[$action]) && !IsmsScope::canUpdate()) {
        throw new AccessDeniedHttpException();
    }
}

if (isset($_POST['save_statement'])) {
    if (IsmsScope::saveStatement($_POST)) {
        Session::addMessageAfterRedirect(__('Scope statement saved.', 'grcmanager'));
    }
    Html::redirect($selfUrl . '#grc-isms-scope-statement');
}

if (isset($_POST['add_item'])) {
    if (IsmsScope::addItem($_POST)) {
        Session::addMessageAfterRedirect(__('Element added to the scope.', 'grcmanager'));
    }
    $kind = (string) ($_POST['kind'] ?? '');
    Html::redirect($selfUrl . '#grc-isms-scope-' . (in_array($kind, IsmsScopeRules::KINDS, true) ? $kind : 'included'));
}

if (isset($_POST['remove_item'])) {
    if (IsmsScope::removeItem((int) ($_POST['items_row_id'] ?? 0))) {
        Session::addMessageAfterRedirect(__('Element removed from the scope.', 'grcmanager'));
    }
    Html::redirect($selfUrl);
}

if (isset($_POST['request_approval'])) {
    $id = IsmsScopeVersion::requestApproval(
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
    } elseif (IsmsScopeVersion::answer((int) ($_POST['versions_id'] ?? 0), $usersId, $approve, $comment)) {
        MySpace::forgetCount();
        Session::addMessageAfterRedirect($approve
            ? __('Approval recorded.', 'grcmanager')
            : __('Rejection recorded.', 'grcmanager'));
    } else {
        Session::addMessageAfterRedirect(__('This version is not awaiting your answer.', 'grcmanager'), false, ERROR);
    }
    Html::redirect(
        $canRead || IsmsScopeVersion::pendingForUser($usersId) !== [] ? $selfUrl : MySpace::getSearchURL()
    );
}

Menu::header(IsmsScope::class, IsmsScope::getTypeName(1), $selfUrl);
Menu::showSection(IsmsScope::class);
PageHelp::show('ismsscope');

$canEdit = $canRead && IsmsScope::canUpdate();
$snapshot = $canRead ? IsmsScope::currentSnapshot() : [];
$items = $canRead ? IsmsScope::items() : [];
$byKind = array_fill_keys(IsmsScopeRules::KINDS, []);
foreach ($items as $item) {
    $byKind[$item['kind']][] = $item;
}
$draft = $canRead ? IsmsScope::draft() : [];

TemplateRenderer::getInstance()->display('@grcmanager/isms_scope.html.twig', [
    'can_read'          => $canRead,
    'can_edit'          => $canEdit,
    'entity'            => $canRead
        ? (string) Dropdown::getDropdownName(Entity::getTable(), IsmsScope::activeEntity()) : '',
    'status'            => $canRead ? IsmsScopeVersion::status() : null,
    'draft'             => $draft,
    'last_update'       => $canRead && !empty($draft['date_mod'])
        ? sprintf(
            __('Last change on %1$s by %2$s', 'grcmanager'),
            Html::convDateTime((string) $draft['date_mod']),
            getUserName((int) $draft['users_id_lastupdater'])
        ) : '',
    'text_labels'       => IsmsScope::getTextLabels(),
    'kinds'             => IsmsScope::getKinds(),
    'by_kind'           => $byKind,
    'item_selectors'    => $canEdit ? array_combine(IsmsScopeRules::KINDS, array_map(
        static fn (string $kind): string => (string) Dropdown::showSelectItemFromItemtypes([
            'itemtype_name' => 'itemtype',
            'items_id_name' => 'items_id',
            'itemtypes'     => array_keys(IsmsScope::getItemtypes()),
            'checkright'    => true,
            'width'         => '100%',
            'display'       => false,
        ]),
        IsmsScopeRules::KINDS
    )) : [],
    'consistency'       => $canRead ? IsmsScope::consistency($snapshot) : [],
    'context'           => $canRead && ContextItem::canView() ? ContextItem::summary() : null,
    'history'           => $canRead ? IsmsScopeVersion::history() : [],
    'my_pending'        => array_map(static fn (array $row): array => [
        'id'      => (int) $row['id'],
        'version' => (int) $row['version'],
        'entity'  => (string) Dropdown::getDropdownName(Entity::getTable(), (int) $row['entities_id']),
        'author'  => (string) getUserName((int) $row['users_id']),
        'reason'  => (string) ($row['reason'] ?? ''),
        'comment' => (string) ($row['comment'] ?? ''),
        'changes' => IsmsScopeVersion::changeRows(IsmsScopeVersion::decode($row, 'changes')),
        'since'   => (int) (IsmsScopeVersion::decode($row, 'changes')['since'] ?? 0),
        'pdf_url' => $selfUrl . '?pdf=' . (int) $row['id'],
    ], $myPending),
    'approver_dropdown' => $canEdit ? (string) User::dropdown([
        'name'     => 'approvers[]',
        'value'    => IsmsScope::defaultApprovers(),
        'values'   => IsmsScope::defaultApprovers(),
        'multiple' => true,
        'width'    => '100%',
        'right'    => 'all',
        'display'  => false,
    ]) : '',
    'default_review'    => IsmsScopeRules::nextReviewDate(date('Y-m-d'), IsmsScope::reviewMonths()),
    'review_months'     => IsmsScope::reviewMonths(),
    'self_url'          => $selfUrl,
    'draft_pdf_url'     => $selfUrl . '?draft_pdf=1',
]);

Html::footer();
