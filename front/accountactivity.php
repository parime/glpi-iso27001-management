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
use GlpiPlugin\Grcmanager\AccountActivity;
use GlpiPlugin\Grcmanager\Compat\Csrf;
use GlpiPlugin\Grcmanager\SecurityIncidentEvidence;
use GlpiPlugin\Grcmanager\Services\Access\AccountActivityRules;
use GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification;

// Issue #1823 : activité d'un compte (droit des registres sensibles + lecture native des utilisateurs).
// Chaque consultation, chaque export et chaque extrait joint à un incident est inscrit au journal d'audit.
Session::checkRight(AccountActivity::RIGHTNAME, READ);
Session::checkRight(User::$rightname, READ);

$url = AccountActivity::getSearchURL();
$attach = isset($_POST['attach_to_incident']);
$filters = AccountActivityRules::normalizeFilters($attach ? $_POST : $_GET, date('Y-m-d'));
$account = $filters['users_id'] > 0 ? AccountActivity::account($filters['users_id']) : null;
if ($filters['users_id'] > 0 && $account === null) {
    // Compte inexistant ou hors des entités de la personne : refus tracé.
    AccountActivity::recordConsultation('access_denied', $filters, 'denied');
    Session::addMessageAfterRedirect(
        htmlescape(__('This account does not exist or is outside your entities.', 'grcmanager')),
        false,
        ERROR
    );
    Html::redirect($url);
}
$query = http_build_query(array_filter($filters));

// Joindre l'extrait figé à un incident (jeton CSRF vérifié par GLPI).
if ($attach) {
    Session::checkRight(PluginGrcmanagerSecurityIncident::RIGHTNAME, UPDATE);
    $incidentId = (int) ($_POST['incidents_id'] ?? 0);
    $attached = $account === null ? 0 : AccountActivity::attachToIncident($incidentId, $filters, $account);
    if ($attached > 0) {
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            _n(
                '%d document attached to the incident and sealed in its register of evidence.',
                '%d documents attached to the incident and sealed in its register of evidence.',
                $attached,
                'grcmanager'
            ),
            $attached
        )));
        Html::redirect(PluginGrcmanagerSecurityIncident::getFormURLWithID($incidentId)
            . '&forcetab=' . rawurlencode(SecurityIncidentEvidence::class . '$1'));
    }
    Session::addMessageAfterRedirect(
        htmlescape(__('Choose an open incident that you can modify.', 'grcmanager')),
        false,
        WARNING
    );
    Html::redirect($url . ($query === '' ? '' : '?' . $query));
}

// Exports CSV et PDF, tracés au journal d'audit et dans le journal des événements de GLPI.
$export = (string) ($_GET['export'] ?? '');
if ($account !== null && in_array($export, ['csv', 'pdf'], true)) {
    $result = AccountActivity::collect($filters, $account);
    $csv = AccountActivity::csv($result['entries']);
    $fingerprint = AccountActivityRules::fingerprint($csv);
    AccountActivity::recordConsultation('export', $filters);
    SensitiveNotification::logExport(
        AccountActivity::class,
        AccountActivity::getTypeName() . ' (' . strtoupper($export) . ')'
    );
    $base = AccountActivity::fileBase($filters, $account);
    if ($export === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $base . '.csv"');
        echo $csv;

        return;
    }
    $pdf = AccountActivity::pdf($filters, $account, $result, $fingerprint);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $base . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;

    return;
}

\GlpiPlugin\Grcmanager\Menu::header(AccountActivity::class, AccountActivity::getTypeName(), $url);
\GlpiPlugin\Grcmanager\Menu::showSection(AccountActivity::class);
\GlpiPlugin\Grcmanager\PageHelp::show('accountactivity');

$result = null;
if ($account !== null) {
    $result = AccountActivity::collect($filters, $account);
    AccountActivity::recordConsultation('view', $filters);
}
TemplateRenderer::getInstance()->display('@grcmanager/account_activity.html.twig', [
    'url'        => $url,
    'filters'    => $filters,
    'account'    => $account,
    'result'     => $result,
    'types'      => $result['types'] ?? [],
    'categories' => AccountActivity::categories(),
    'roles'      => AccountActivity::roleLabels(),
    'max_rows'   => AccountActivityRules::MAX_ROWS,
    'csv_url'    => $url . '?' . $query . '&export=csv',
    'pdf_url'    => $url . '?' . $query . '&export=pdf',
    'incidents'  => $account === null ? [] : AccountActivity::incidentChoices(),
    'csrf_token' => Csrf::token(),
]);
Html::footer();
