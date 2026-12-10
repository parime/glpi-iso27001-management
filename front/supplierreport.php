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
use GlpiPlugin\Grcmanager\PageHelp;
use GlpiPlugin\Grcmanager\Services\Risk\SupplierReportRules as Rules;
use GlpiPlugin\Grcmanager\SupplierReport;

/**
 * Issue #1445 : signalements des fournisseurs. File de tri (lecture des risques fournisseurs, dans
 * les entités de la session) ; création et révocation des liens et décisions avec le droit de créer
 * et modifier les risques fournisseurs (jeton CSRF vérifié par GLPI). Rien n'est créé sans un clic.
 * Fonction désactivée : la page n'existe pas (404).
 */
Session::checkRight(SupplierReport::RIGHTNAME, READ);
if (!SupplierReport::isEnabled()) {
    throw new \Glpi\Exception\Http\NotFoundHttpException();
}

if (isset($_POST['create_link']) || isset($_POST['revoke_link']) || isset($_POST['decide'])) {
    if (!SupplierReport::canTriage()) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
}

if (isset($_POST['create_link'])) {
    $token = SupplierReport::createLink(
        (int) ($_POST['suppliers_id'] ?? 0),
        $_POST['days'] ?? null,
        $_POST['max_uses'] ?? null
    );
    if ($token === null) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    Session::addMessageAfterRedirect(htmlescape(__(
        'Link created. Copy it now and send it to the supplier: it is shown only once.',
        'grcmanager'
    )));
    Html::back();
}

if (isset($_POST['revoke_link'])) {
    if (!SupplierReport::revokeLink((int) ($_POST['link_id'] ?? 0))) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    Session::addMessageAfterRedirect(htmlescape(__('Link revoked: it no longer opens the page.', 'grcmanager')));
    Html::back();
}

if (isset($_POST['decide'])) {
    $decision = (string) $_POST['decide'];
    $result = SupplierReport::decide(
        (int) ($_POST['id'] ?? 0),
        $decision,
        (string) ($_POST['decision_comment'] ?? ''),
        (int) ($_POST['plugin_grcmanager_supplierrisks_id'] ?? 0)
    );
    if ($result['error'] === 'denied') {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    if ($result['error'] !== null) {
        Session::addMessageAfterRedirect(htmlescape(SupplierReport::errorMessage($result['error'])), false, ERROR);
        Html::back();
    }
    if ($decision === Rules::STATUS_RISK_CREATED) {
        Session::addMessageAfterRedirect(htmlescape(__(
            'Supplier risk created from the report. Check it and complete its owner, likelihood and impact.',
            'grcmanager'
        )));
        Html::redirect(\GlpiPlugin\Grcmanager\SupplierRisk::getFormURLWithID($result['items_id']));
    }
    if ($decision === Rules::STATUS_INCIDENT_CREATED) {
        Session::addMessageAfterRedirect(htmlescape(__(
            'Security incident created from the report. Check it and qualify its severity.',
            'grcmanager'
        )));
        Html::redirect(PluginGrcmanagerSecurityIncident::getFormURLWithID($result['items_id']));
    }
    Session::addMessageAfterRedirect(htmlescape(__('Decision recorded.', 'grcmanager')));
    Html::back();
}

Menu::header(
    SupplierReport::class,
    SupplierReport::getTypeName(Session::getPluralNumber()),
    SupplierReport::getSearchURL()
);
Menu::showSection(SupplierReport::class);
// Encadré « À quoi sert cette page ? ».
PageHelp::show('supplierreport');
$filter = (string) ($_GET['status'] ?? '');
SupplierReport::showQueue(
    in_array($filter, array_merge(['all'], Rules::STATUSES), true) ? $filter : '',
    max(0, (int) ($_GET['suppliers_id'] ?? 0))
);
Html::footer();
