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

use GlpiPlugin\Grcmanager\CodeSecurity;
use GlpiPlugin\Grcmanager\IacScan;
use GlpiPlugin\Grcmanager\Services\CodeSecurity\IacScanParser;

// Issue #858 : sécurité du code lue dans GitHub et GitLab (A.8.28, A.8.29). Droit du plugin et lecture
// native des applications ; applications des entités de la session seulement. Rien n'est jamais
// modifié chez GitHub ni GitLab.
Session::checkRight(CodeSecurity::RIGHTNAME, READ);
Session::checkRight(Appliance::$rightname, READ);

$back = static function (string $anchor): void {
    Html::redirect(CodeSecurity::getSearchURL() . '#' . $anchor);
};

// Issue #1043 : la connexion à GitHub et GitLab (jetons, serveurs, lecture automatique) se règle dans
// la configuration, onglet Connecteurs. L'ancien envoi de cette page reste accepté pendant une version
// et y mène.
\GlpiPlugin\Grcmanager\Config\Block\CodeHostingConnectorBlock::handleLegacyPost();

// Lecture sur clic, droit de modifier.
if (isset($_POST['read_codesecurity'])) {
    Session::checkRight(CodeSecurity::RIGHTNAME, UPDATE);
    $result = CodeSecurity::read();
    if ($result['error'] !== '') {
        Session::addMessageAfterRedirect(htmlescape(CodeSecurity::errorMessage($result['error'])), false, ERROR);
    } else {
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('Code security read: %1$d repository(ies), %2$d open alert(s), %3$d failure(s).', 'grcmanager'),
            $result['repositories'],
            $result['alerts'],
            $result['failed']
        )), false, $result['failed'] > 0 || $result['repositories'] === 0 ? WARNING : INFO);
    }
    $back('grc-cs-repositories');
}

// Issue #1447 : import d'un rapport d'analyse d'infrastructure as code (Checkov, KICS, Trivy, SARIF) pour une
// application lisible ; droit de modifier. Le fichier reçu est lu depuis le fichier temporaire de PHP,
// jamais conservé ni exécuté.
$iacBack = static function (int $appliancesId): void {
    if (($_POST['iac_return'] ?? '') === 'tab' && $appliancesId > 0) {
        Html::redirect(Appliance::getFormURLWithID($appliancesId));
    }
    Html::redirect(CodeSecurity::getSearchURL() . '#grc-cs-iac');
};

if (isset($_POST['import_iac'])) {
    Session::checkRight(CodeSecurity::RIGHTNAME, UPDATE);
    $appliancesId = (int) ($_POST['appliances_id'] ?? 0);
    $file = $_FILES['iac_file'] ?? null;
    if (!is_array($file) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
        $tooLarge = is_array($file) && in_array($file['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
        Session::addMessageAfterRedirect(htmlescape($tooLarge
            ? __('The file is too large.', 'grcmanager')
            : __('The file could not be received.', 'grcmanager')), false, ERROR);
        $iacBack($appliancesId);
    }
    if (!IacScanParser::acceptedName((string) $file['name'])) {
        Session::addMessageAfterRedirect(htmlescape(IacScan::errorMessage(IacScanParser::ERROR_FORMAT)), false, ERROR);
        $iacBack($appliancesId);
    }
    if ((int) $file['size'] > IacScan::maxUploadBytes()) {
        Session::addMessageAfterRedirect(htmlescape(__('The file is too large.', 'grcmanager')), false, ERROR);
        $iacBack($appliancesId);
    }
    $result = IacScan::importFile($appliancesId, (string) $file['tmp_name'], (string) $file['name']);
    if ($result['error'] === 'rights' || $result['error'] === 'application') {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    if ($result['error'] !== '') {
        Session::addMessageAfterRedirect(
            htmlescape(IacScan::errorMessage($result['error'])),
            false,
            $result['error'] === 'duplicate' ? WARNING : ERROR
        );
        $iacBack($appliancesId);
    }
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        __('Report imported: %1$d finding(s), %2$d appeared, %3$d still present, %4$d corrected.', 'grcmanager'),
        $result['findings'],
        $result['new'] + $result['reopened'],
        $result['still'],
        $result['fixed']
    )));
    if ($result['truncated']) {
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('The report holds more than %d findings: only the first ones were kept.', 'grcmanager'),
            IacScanParser::MAX_FINDINGS
        )), false, WARNING);
    }
    $iacBack($appliancesId);
}

if (isset($_POST['delete_iac'])) {
    Session::checkRight(CodeSecurity::RIGHTNAME, UPDATE);
    $appliancesId = (int) ($_POST['appliances_id'] ?? 0);
    if (!IacScan::deleteResults($appliancesId, (string) ($_POST['tool'] ?? ''))) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    Session::addMessageAfterRedirect(htmlescape(__('Infrastructure as code results deleted.', 'grcmanager')));
    $iacBack($appliancesId);
}

if (isset($_POST['clear_codesecurity'])) {
    Session::checkRight(CodeSecurity::RIGHTNAME, UPDATE);
    CodeSecurity::clear();
    Session::addMessageAfterRedirect(htmlescape(__('Code security readings deleted.', 'grcmanager')));
    $back('grc-cs-connection');
}

\GlpiPlugin\Grcmanager\Menu::header(
    CodeSecurity::class,
    CodeSecurity::getTypeName(),
    CodeSecurity::getSearchURL()
);
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(CodeSecurity::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('codesecurity');

CodeSecurity::showPage();

Html::footer();
