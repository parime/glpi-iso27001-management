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
use GlpiPlugin\Grcmanager\AccountActivity;
use GlpiPlugin\Grcmanager\AccountActivityExtract;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Services\AccountActivity\AccountActivityRules;

// Issue #1823 : activité d'un compte (historique des éléments, connexions, téléchargements notés).
// Droit des registres sensibles ; le compte visé doit être lisible (droit Utilisateurs, entités).
Session::checkRight(AccountActivity::RIGHTNAME, READ);

$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$filters = AccountActivityRules::normalizeFilters(
    $isPost ? $_POST : $_GET,
    (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'))
);
$user = null;
if ($filters['users_id'] > 0) {
    $user = AccountActivity::investigable($filters['users_id']);
    if ($user === null) {
        AuditLog::record('access_denied', AccountActivity::class, $filters['users_id'], 0, 'denied');
        throw new AccessDeniedHttpException();
    }
}

// « Joindre à l'incident » : extrait figé (CSV et PDF avec empreinte), preuve scellée de l'incident.
// Jeton CSRF vérifié par GLPI pour tout envoi ; droit de modifier l'incident vérifié ici.
if ($isPost && isset($_POST['attach'])) {
    if ($user === null) {
        throw new AccessDeniedHttpException();
    }
    $incident = new PluginGrcmanagerSecurityIncident();
    $incident->check(
        is_numeric($_POST['plugin_grcmanager_securityincidents_id'] ?? null)
            ? (int) $_POST['plugin_grcmanager_securityincidents_id'] : 0,
        UPDATE
    );
    $attached = AccountActivityExtract::attach($incident, $user, $filters);
    if ($attached === null) {
        Session::addMessageAfterRedirect(
            htmlescape(__('The extract could not be attached to the incident.', 'grcmanager')),
            false,
            ERROR
        );
        Html::redirect(AccountActivity::getSearchURL() . '?' . http_build_query(AccountActivity::query($filters)));
    }
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        __('Extract attached to the incident as evidence (SHA-256 %s).', 'grcmanager'),
        $attached['hash']
    )));
    Html::redirect($incident->getLinkURL());
}

// Chaque consultation est inscrite au journal d'audit du plugin.
AuditLog::record('view', AccountActivity::class, $filters['users_id'], 0, 'success', [
    'from'     => $filters['from'],
    'to'       => $filters['to'],
    'itemtype' => $filters['itemtype'],
    'action'   => $filters['action'],
]);

\GlpiPlugin\Grcmanager\Menu::header(AccountActivity::class, AccountActivity::getTypeName());
\GlpiPlugin\Grcmanager\Menu::showSection(AccountActivity::class);
\GlpiPlugin\Grcmanager\PageHelp::show('accountactivity');
TemplateRenderer::getInstance()->display(
    '@grcmanager/account_activity.html.twig',
    AccountActivity::viewData($user, $filters)
);
Html::footer();
