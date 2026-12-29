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

use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\WhistleblowChannel;
use GlpiPlugin\Grcmanager\WhistleblowReport;

/**
 * Issue #1441 : fiche d'un signalement du canal d'alerte anonyme. Lecture avec le droit dédié sur
 * l'entité du signalement (consultation tracée) ; accuser réception, répondre, clore, créer un
 * incident ou un risque : droit de modifier ; supprimer un signalement clos : droit de purger. Jeton
 * CSRF contrôlé par GLPI.
 */
Session::checkRight(WhistleblowReport::RIGHTNAME, READ);

$id = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $purge = isset($_POST['purge']);
    $report = WhistleblowReport::loadFor($id, $purge ? PURGE : UPDATE);
    if ($report === null) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $error = null;
    $done = __('Saved.', 'grcmanager');
    if ($purge) {
        if (!$report->purgeClosed()) {
            throw new \Glpi\Exception\Http\AccessDeniedHttpException();
        }
        Session::addMessageAfterRedirect(htmlescape(__('Report deleted with its messages.', 'grcmanager')));
        Html::redirect(WhistleblowReport::getSearchURL());
    } elseif (isset($_POST['moderated'])) {
        $error = $report->markModerated();
    } elseif (isset($_POST['acknowledge'])) {
        $error = $report->acknowledge($_POST['message'] ?? '');
        $done = __('Acknowledgement of receipt recorded: the author sees it with their code.', 'grcmanager');
    } elseif (isset($_POST['reply'])) {
        $error = $report->reply($_POST['message'] ?? '', !empty($_POST['is_feedback']));
        $done = __('Message sent: the author reads it with their code.', 'grcmanager');
    } elseif (isset($_POST['close'])) {
        $error = $report->close($_POST['outcome'] ?? '', $_POST['message'] ?? '');
        $done = __('Report closed.', 'grcmanager');
    } elseif (isset($_POST['create_incident'])) {
        $incidentId = $report->createIncident($_POST['name'] ?? '', $_POST['content'] ?? '');
        if ($incidentId <= 0) {
            $error = 'denied';
        } else {
            Session::addMessageAfterRedirect(htmlescape(
                __('Security incident created from the report.', 'grcmanager')
            ));
            Html::redirect(PluginGrcmanagerSecurityIncident::getFormURLWithID($incidentId));
        }
    } elseif (isset($_POST['create_risk'])) {
        $riskId = $report->createRisk($_POST['name'] ?? '', $_POST['content'] ?? '', $_POST['category'] ?? '');
        if ($riskId <= 0) {
            $error = 'denied';
        } else {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Risk created from the report. Complete its owner, likelihood and impact.',
                'grcmanager'
            )));
            Html::redirect(\GlpiPlugin\Grcmanager\Risk::getFormURLWithID($riskId));
        }
    } else {
        $error = 'denied';
    }
    if ($error !== null) {
        Session::addMessageAfterRedirect(htmlescape(WhistleblowChannel::errorMessage($error)), false, ERROR);
    } else {
        Session::addMessageAfterRedirect(htmlescape($done));
    }
    Html::redirect(WhistleblowReport::getFormURLWithID($id));
}

$report = WhistleblowReport::loadFor($id, READ);
if ($report === null) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
$report->recordView();
Menu::header(
    WhistleblowReport::class,
    sprintf(__('Alert report no. %d', 'grcmanager'), $report->getID()),
    WhistleblowReport::getSearchURL()
);
Menu::showSection(WhistleblowReport::class);
$report->showDetail();
Html::footer();
