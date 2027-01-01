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
use GlpiPlugin\Grcmanager\ContinuityPlan;
use GlpiPlugin\Grcmanager\ContinuityPlanVersion;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\MySpace;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\PolicyVersion;

// Issue #2026 : plans de continuité qui attendent la réponse de la personne connectée. Ouverte sans
// droit sur la continuité, mais seulement à l'approbateur d'une version en attente, ou à son remplaçant
// pendant une absence déclarée. Il lit la version figée (jamais les tests ni l'historique) et répond.
$usersId = (int) Session::getLoginUserID();
$pending = static fn (): array => array_merge(
    ContinuityPlanVersion::pendingForUser($usersId),
    ContinuityPlanVersion::pendingOnBehalf($usersId)
);
$selfUrl = ContinuityPlanVersion::getPageURL();

if (isset($_GET['pdf'])) {
    $versionId = (int) $_GET['pdf'];
    $plan = new ContinuityPlan();
    $planId = 0;
    foreach ($pending() as $row) {
        if ((int) $row['id'] === $versionId) {
            $planId = (int) $row[ContinuityPlan::FK];
        }
    }
    if ($planId <= 0 || !$plan->getFromDB($planId)) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="plan-' . $planId . '-version-' . $versionId . '.pdf"');
    echo PdfRenderer::renderHtmlToPdf($plan->pdfHtml($versionId, true));
    exit;
}

if (isset($_POST['answer'])) {
    $versionId = (int) ($_POST['versions_id'] ?? 0);
    $holderId = (int) ($_POST['on_behalf_of'] ?? 0);
    $approve = ($_POST['decision'] ?? '') === 'approve';
    $comment = trim((string) ($_POST['comment'] ?? ''));
    if (!$approve && $comment === '') {
        $message = __('Please give the reason for the rejection.', 'grcmanager');
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);
    } elseif (
        $holderId > 0
            ? ContinuityPlanVersion::answer($versionId, $holderId, $approve, $comment, $usersId)
            : ContinuityPlanVersion::answer($versionId, $usersId, $approve, $comment)
    ) {
        Session::addMessageAfterRedirect(htmlescape($approve
            ? __('Approval recorded.', 'grcmanager')
            : __('Rejection recorded.', 'grcmanager')));
    } else {
        $message = __('This version is not awaiting your answer.', 'grcmanager');
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);
    }
    // Plus rien à approuver : retour à Mon espace, ouvert à toute session (cette page serait refusée).
    Html::redirect($pending() !== [] || ContinuityPlan::canView() ? $selfUrl : MySpace::getSearchURL());
}

$mine = $pending();
if ($mine === []) {
    Session::checkRight(ContinuityPlan::$rightname, READ);
}

Menu::header(ContinuityPlan::class, __('Continuity plan approval', 'grcmanager'));
\GlpiPlugin\Grcmanager\PageHelp::show('continuityplanapproval');

$rows = [];
foreach ($mine as $row) {
    $rows[] = [
        'id'             => (int) $row['id'],
        'title'          => (string) $row['name'],
        'version'        => (string) $row['version'],
        'requested_by'   => getUserName((int) $row['users_id']),
        'requested_at'   => Html::convDateTime($row['date_creation']),
        'comment'        => (string) ($row['comment'] ?? ''),
        'rule'           => PolicyVersion::ruleLabel((int) $row['quorum']),
        // PDF produit à la demande : aucun fichier à chercher sur le disque.
        'pdf'            => ['state' => 'file', 'url' => $selfUrl . '?pdf=' . (int) $row['id'], 'host' => ''],
        'pdf_sha256'     => (string) $row['fingerprint'],
        'on_behalf_of'   => (int) ($row['on_behalf_of'] ?? 0),
        'on_behalf_name' => (string) ($row['on_behalf_name'] ?? ''),
        'absent_until'   => (string) ($row['absent_until'] ?? ''),
    ];
}

\Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/policy_approval.html.twig', [
    'my_pending' => $rows,
    'action'     => $selfUrl,
    'csrf_token' => Csrf::token(),
    'empty_text' => __('No continuity plan is awaiting your approval.', 'grcmanager'),
    'list_url'   => ContinuityPlan::canView() ? ContinuityPlan::getSearchURL() : '',
    'list_label' => __('All continuity and recovery plans', 'grcmanager'),
    'list_icon'  => 'ti-file-text-shield',
]);

Html::footer();
