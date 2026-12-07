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

use GlpiPlugin\Grcmanager\CloudSecurity;

// Issue #857 : sécurité du cloud public d'après les rapports de Prowler (JSON-OCSF) et de ScoutSuite,
// Parc > Sécurité du parc > Durcissement. Droit du plugin ; comptes et constats des entités de la
// session seulement. Le jeton CSRF est contrôlé par GLPI sur tout POST. Le fichier reçu n'est
// jamais conservé ni exécuté, et aucun compte cloud n'est contacté.
Session::checkRight(CloudSecurity::RIGHTNAME, READ);

if (isset($_GET['example'])) {
    // Fichiers d'exemple fictifs ; le nom envoyé ne dépend jamais de la valeur reçue. L'exemple ScoutSuite
    // est rangé en .txt : ce sont des données, pas du code du plugin (CodeQL ne l'analyse pas comme du JS).
    $scout = $_GET['example'] === 'scoutsuite';
    header('Content-Type: ' . ($scout ? 'text/javascript' : 'application/json') . '; charset=UTF-8');
    header('Content-Disposition: attachment; filename="'
        . ($scout ? 'scoutsuite_results_aws-example.js' : 'prowler-output-example.ocsf.json') . '"');
    $example = $scout ? 'scoutsuite-results-example.txt' : 'prowler-example.ocsf.json';
    readfile(dirname(__DIR__) . '/resources/' . $example);

    return;
}

$page = CloudSecurity::getSearchURL();

if (isset($_POST['import_cloud'])) {
    Session::checkRight(CloudSecurity::RIGHTNAME, UPDATE);
    $file = $_FILES['cloud_file'] ?? null;
    if (!is_array($file) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
        $tooLarge = is_array($file) && in_array($file['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
        Session::addMessageAfterRedirect(htmlescape($tooLarge
            ? __('The file is too large.', 'grcmanager')
            : __('The file could not be received.', 'grcmanager')), false, ERROR);
        Html::redirect($page);
    }
    if (!in_array(strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION)), ['json', 'js'], true)) {
        Session::addMessageAfterRedirect(htmlescape(__(
            'Choose the JSON-OCSF report of Prowler (.json) or the results file of ScoutSuite (.js).',
            'grcmanager'
        )), false, ERROR);
        Html::redirect($page);
    }
    if ((int) $file['size'] > CloudSecurity::maxUploadBytes()) {
        Session::addMessageAfterRedirect(htmlescape(__('The file is too large.', 'grcmanager')), false, ERROR);
        Html::redirect($page);
    }
    // Lu directement depuis le fichier temporaire de PHP, supprimé par PHP à la fin de la requête.
    $result = CloudSecurity::importFile((string) $file['tmp_name'], (string) $file['name']);
    if ($result['error'] !== '') {
        Session::addMessageAfterRedirect(htmlescape(CloudSecurity::errorMessage($result['error'])), false, ERROR);
        Html::redirect($page);
    }
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        __(
            '%1$s report imported: %2$d account(s), %3$d open finding(s) of which %4$d new, %5$d finding(s) fixed '
                . 'since the previous report.',
            'grcmanager'
        ),
        CloudSecurity::toolLabels()[$result['tool']] ?? $result['tool'],
        $result['accounts'],
        $result['findings'],
        $result['new'],
        $result['resolved']
    )));
    if ($result['replayed']) {
        Session::addMessageAfterRedirect(htmlescape(__(
            'This report had already been imported: its findings were updated, without duplicates.',
            'grcmanager'
        )));
    }
    if ($result['truncated']) {
        Session::addMessageAfterRedirect(htmlescape(__(
            'The file holds more findings than the import keeps: only the first ones were kept.',
            'grcmanager'
        )), false, WARNING);
    }
    Html::redirect($page);
}

if (isset($_POST['link_cloud_supplier'])) {
    Session::checkRight(CloudSecurity::RIGHTNAME, UPDATE);
    $accountId = (int) ($_POST['account'] ?? 0);
    if (!CloudSecurity::linkSupplier($accountId, (int) ($_POST['suppliers_id'] ?? 0))) {
        Session::addMessageAfterRedirect(htmlescape(__('Choose a supplier you can see.', 'grcmanager')), false, ERROR);
    } else {
        Session::addMessageAfterRedirect(htmlescape(__('Cloud account linked to the supplier.', 'grcmanager')));
    }
    Html::redirect($page . '#grc-cloud-accounts');
}

if (isset($_POST['delete_cloud_import'])) {
    Session::checkRight(CloudSecurity::RIGHTNAME, UPDATE);
    if (!CloudSecurity::deleteImport((int) ($_POST['import'] ?? 0))) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    Session::addMessageAfterRedirect(htmlescape(__('Import deleted.', 'grcmanager')));
    Html::redirect($page . '#grc-cloud-history');
}

if (isset($_POST['propose_cloud'])) {
    Session::checkRight(CloudSecurity::RIGHTNAME, UPDATE);
    $findingId = (int) ($_POST['finding'] ?? 0);
    if (CloudSecurity::getFinding($findingId) === null) {
        // Constat absent ou d'une autre entité : même réponse.
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $type = (string) ($_POST['type'] ?? '');
    $itemId = CloudSecurity::propose($findingId, $type, (int) ($_POST['risks_id'] ?? 0));
    if ($itemId > 0) {
        $itemtype = $type === CloudSecurity::PROPOSE_NONCONFORMITY
            ? \GlpiPlugin\Grcmanager\Nonconformity::class
            : \GlpiPlugin\Grcmanager\RiskTreatmentAction::class;
        Html::redirect($itemtype::getFormURLWithID($itemId));
    }
    Session::addMessageAfterRedirect(htmlescape(__(
        'Nothing was created: check your rights, and choose a risk you can modify for a treatment action.',
        'grcmanager'
    )), false, ERROR);
    Html::redirect(CloudSecurity::getFindingURL($findingId));
}

$findingId = (int) ($_GET['finding'] ?? 0);
if ($findingId > 0 && CloudSecurity::getFinding($findingId) === null) {
    // Constat absent ou d'une autre entité : même réponse.
    throw new \Glpi\Exception\Http\NotFoundHttpException();
}

\GlpiPlugin\Grcmanager\Menu::header(CloudSecurity::class, CloudSecurity::getTypeName(), $page);
// Rubrique Parc > Sécurité du parc : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(CloudSecurity::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('cloudsecurity');

if ($findingId > 0) {
    CloudSecurity::showFinding($findingId);
    Html::footer();

    return;
}

CloudSecurity::showPage([
    'account'  => (int) ($_GET['account'] ?? 0),
    'service'  => is_string($_GET['service'] ?? null) ? $_GET['service'] : '',
    'severity' => is_string($_GET['severity'] ?? null) ? $_GET['severity'] : '',
    'status'   => is_string($_GET['status'] ?? null) ? $_GET['status'] : 'open',
]);

Html::footer();
