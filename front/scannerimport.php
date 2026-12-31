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

use GlpiPlugin\Grcmanager\FindingDecision;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\PentestFindings;
use GlpiPlugin\Grcmanager\ScannerImport;
use GlpiPlugin\Grcmanager\Services\Scanner\FindingDecisionRules;
use GlpiPlugin\Grcmanager\Waiver;

// Issue #543 : rapports de scanners de vulnérabilités (Greenbone / OpenVAS ; Nessus, Qualys et
// InsightVM, issue #841), Parc > Sécurité du parc > Vulnérabilités. Droit du plugin et lecture native
// des ordinateurs ; imports des entités de la session seulement. Le jeton CSRF est contrôlé par GLPI
// sur tout POST. Le fichier reçu n'est jamais conservé. Issue #1439 : tests d'intrusion et analyses
// applicatives (ZAP, Nuclei, Nmap, Burp, CSV générique), saisie manuelle et contre-test daté.
Session::checkRight(ScannerImport::RIGHTNAME, READ);
Session::checkRight(Computer::$rightname, READ);

if (isset($_GET['example'])) {
    // Exemples fictifs connus seulement : le fichier lu et son nom ne viennent jamais de la valeur reçue.
    // La valeur reçue choisit seulement une clé écrite ici en dur.
    $example = ScannerImport::example(match ($_GET['example']) {
        'nessus'    => 'nessus',
        'qualys'    => 'qualys',
        'insightvm' => 'insightvm',
        'zap'       => 'zap',
        'nuclei'    => 'nuclei',
        'nmap'      => 'nmap',
        'burp'      => 'burp',
        'csv'       => 'csv',
        default     => 'openvas',
    });
    if ($example === null) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
    header('Content-Type: ' . $example['mime'] . '; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $example['name'] . '"');
    readfile(dirname(__DIR__) . '/resources/' . $example['file']);

    return;
}

$page = ScannerImport::getSearchURL();

if (isset($_POST['import_scanner'])) {
    Session::checkRight(ScannerImport::RIGHTNAME, UPDATE);
    $file = $_FILES['scanner_file'] ?? null;
    if (!is_array($file) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
        $tooLarge = is_array($file) && in_array($file['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
        Session::addMessageAfterRedirect(htmlescape($tooLarge
            ? __('The file is too large.', 'grcmanager')
            : __('The file could not be received.', 'grcmanager')), false, ERROR);
        Html::redirect($page);
    }
    $extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, ScannerImport::extensions(), true)) {
        Session::addMessageAfterRedirect(htmlescape(__(
            'Choose a report exported from the tool: XML (Greenbone, Qualys, ZAP, Nmap, Burp Suite), '
                . '.nessus (Nessus), CSV (InsightVM, generic file), JSON (ZAP, Nuclei) or JSONL (Nuclei).',
            'grcmanager'
        )), false, ERROR);
        Html::redirect($page);
    }
    if ((int) $file['size'] > ScannerImport::maxUploadBytes()) {
        Session::addMessageAfterRedirect(htmlescape(__('The file is too large.', 'grcmanager')), false, ERROR);
        Html::redirect($page);
    }
    // Lu directement depuis le fichier temporaire de PHP, supprimé par PHP à la fin de la requête.
    $result = ScannerImport::importFile((string) $file['tmp_name'], (string) $file['name']);
    if ($result['error'] !== '') {
        Session::addMessageAfterRedirect(htmlescape(ScannerImport::errorMessage($result['error'])), false, ERROR);
        Html::redirect($page);
    }
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        __(
            'Report imported: %1$d finding(s) on %2$d host(s), %3$d host(s) not matched to a computer, '
                . '%4$d finding(s) fixed since the previous scan.',
            'grcmanager'
        ),
        $result['findings'],
        $result['hosts'],
        $result['unmatched'],
        $result['resolved']
    )), false, $result['unmatched'] > 0 ? WARNING : INFO);
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        __('Follow-up: %1$d finding(s) new or reappeared, %2$d still present since the previous scan.', 'grcmanager'),
        $result['new'],
        $result['persistent']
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

if (isset($_POST['link_scanner_host'])) {
    Session::checkRight(ScannerImport::RIGHTNAME, UPDATE);
    if (!ScannerImport::linkHost((string) ($_POST['host'] ?? ''), (int) ($_POST['computers_id'] ?? 0))) {
        Session::addMessageAfterRedirect(htmlescape(__('Choose a computer you can see.', 'grcmanager')), false, ERROR);
    } else {
        Session::addMessageAfterRedirect(htmlescape(__('Host matched to the computer.', 'grcmanager')));
    }
    Html::redirect($page . '#grc-scanner-unmatched');
}

if (isset($_POST['delete_scanner_import'])) {
    Session::checkRight(ScannerImport::RIGHTNAME, UPDATE);
    if (!ScannerImport::deleteImport((int) ($_POST['import'] ?? 0))) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    Session::addMessageAfterRedirect(htmlescape(__('Import deleted.', 'grcmanager')));
    Html::redirect($page . '#grc-scanner-history');
}

if (isset($_POST['add_manual_finding'])) {
    Session::checkRight(ScannerImport::RIGHTNAME, UPDATE);
    if (PentestFindings::addManual($_POST) <= 0) {
        Session::addMessageAfterRedirect(htmlescape(__(
            'Not saved: give the host, the title and the severity, and a date that is not in the future.',
            'grcmanager'
        )), false, ERROR);
    } else {
        Session::addMessageAfterRedirect(htmlescape(__('Finding added.', 'grcmanager')));
    }
    Html::redirect($page . '?source=pentest#grc-scanner-findings');
}

if (isset($_POST['scanner_retest'])) {
    Session::checkRight(ScannerImport::RIGHTNAME, UPDATE);
    if (ScannerImport::getFinding((int) ($_POST['finding'] ?? 0)) === null) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $saved = PentestFindings::recordRetest(
        (int) $_POST['finding'],
        (string) ($_POST['retest_date'] ?? ''),
        (string) ($_POST['retest_result'] ?? ''),
        (string) ($_POST['retest_comment'] ?? '')
    );
    Session::addMessageAfterRedirect(
        htmlescape($saved
            ? __('Retest recorded.', 'grcmanager')
            : __('Not saved: choose the result and a date between the first detection and today.', 'grcmanager')),
        false,
        $saved ? INFO : ERROR
    );
    if (
        $saved && ($_POST['retest_result'] ?? '') === PentestFindings::RESULT_FIXED
        && (int) (ScannerImport::getFinding((int) $_POST['finding'])['is_resolved'] ?? 1) === 0
    ) {
        Session::addMessageAfterRedirect(htmlescape(__(
            'This retest was added to the history; a more recent retest decides the state of the finding, which '
                . 'stays open.',
            'grcmanager'
        )), false, WARNING);
    }
    Html::redirect($page . '#grc-scanner-findings');
}

// Issue #2012 : risque accepté (dérogation à approuver) ou faux positif, avec un motif.
if (isset($_POST['finding_decision'])) {
    Session::checkRight(ScannerImport::RIGHTNAME, UPDATE);
    $findingId = (int) ($_POST['finding'] ?? 0);
    if (ScannerImport::getFinding($findingId) === null) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $reason = (string) ($_POST['decision_reason'] ?? '');
    if (($_POST['decision'] ?? '') === FindingDecisionRules::FALSE_POSITIVE) {
        $saved = FindingDecision::markFalsePositive($findingId, $reason);
        $message = $saved
            ? __('Finding marked as a false positive.', 'grcmanager')
            : __('Not saved: give the reason.', 'grcmanager');
    } else {
        if (!Waiver::canCreate()) {
            throw new \Glpi\Exception\Http\AccessDeniedHttpException();
        }
        $saved = FindingDecision::requestAcceptance($findingId, $reason, (string) ($_POST['review_date'] ?? '')) > 0;
        $message = $saved
            ? __(
                'Waiver created: the risk is accepted once another person has approved it. Until then, the '
                    . 'finding is still to be handled.',
                'grcmanager'
            )
            : __('Not saved: give the reason and a review date after today.', 'grcmanager');
    }
    Session::addMessageAfterRedirect(htmlescape($message), false, $saved ? INFO : ERROR);
    Html::redirect(FindingDecision::findingUrl($findingId));
}

if (isset($_POST['finding_reopen'])) {
    Session::checkRight(ScannerImport::RIGHTNAME, UPDATE);
    if (!FindingDecision::reopenFalsePositive((int) ($_POST['finding'] ?? 0))) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    Session::addMessageAfterRedirect(htmlescape(__('Finding reopened: it is to be handled again.', 'grcmanager')));
    Html::redirect(FindingDecision::findingUrl((int) $_POST['finding']));
}

if (isset($_POST['finding_nonconformity'])) {
    Session::checkRight(ScannerImport::RIGHTNAME, UPDATE);
    if (!Nonconformity::canCreate() || ScannerImport::getFinding((int) ($_POST['finding'] ?? 0)) === null) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $ncId = FindingDecision::openNonconformity((int) $_POST['finding']);
    if ($ncId > 0 && (new Nonconformity())->can($ncId, READ)) {
        Html::redirect(Nonconformity::getFormURLWithID($ncId));
    }
    Session::addMessageAfterRedirect(
        htmlescape($ncId > 0
            ? __('A non-conformity is already open for this finding.', 'grcmanager')
            : __('The non-conformity could not be created.', 'grcmanager')),
        false,
        $ncId > 0 ? INFO : ERROR
    );
    Html::redirect(FindingDecision::findingUrl((int) $_POST['finding']));
}

if (isset($_POST['delete_manual_finding'])) {
    Session::checkRight(ScannerImport::RIGHTNAME, UPDATE);
    if (!PentestFindings::deleteManual((int) ($_POST['finding'] ?? 0))) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    Session::addMessageAfterRedirect(htmlescape(__('Finding deleted.', 'grcmanager')));
    Html::redirect($page . '#grc-scanner-findings');
}

if (isset($_POST['scanner_ticket'])) {
    Session::checkRight(ScannerImport::RIGHTNAME, UPDATE);
    Session::checkRight(Ticket::$rightname, CREATE);
    if (ScannerImport::getFinding((int) ($_POST['finding'] ?? 0)) === null) {
        // Constat absent ou d'une autre entité : même réponse.
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $ticketId = ScannerImport::createTicket((int) $_POST['finding']);
    if ($ticketId > 0) {
        Html::redirect(Ticket::getFormURLWithID($ticketId));
    }
    Session::addMessageAfterRedirect(htmlescape(__('The ticket could not be created.', 'grcmanager')), false, ERROR);
    Html::redirect($page);
}

\GlpiPlugin\Grcmanager\Menu::header(ScannerImport::class, ScannerImport::getTypeName(), $page);
// Rubrique Parc > Sécurité du parc : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(ScannerImport::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('scannerimport');

ScannerImport::showPage([
    'status'       => is_string($_GET['status'] ?? null) ? $_GET['status'] : 'open',
    'severity'     => is_string($_GET['severity'] ?? null) ? $_GET['severity'] : '',
    'computers_id' => (int) ($_GET['computers_id'] ?? 0),
    'source'       => is_string($_GET['source'] ?? null) ? $_GET['source'] : '',
    'finding'      => (int) ($_GET['finding'] ?? 0),
]);

Html::footer();
