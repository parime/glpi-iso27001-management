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

use GlpiPlugin\Grcmanager\ControlTest;
use GlpiPlugin\Grcmanager\LogCoverage;
use GlpiPlugin\Grcmanager\Services\Control\EvidenceUploadRules;
use GlpiPlugin\Grcmanager\Services\Logging\LogCoverageRules;

// Issue #853 : couverture de la journalisation (A.8.15, A.8.16, A.8.17). Droit du plugin et lecture
// native des ordinateurs ; actifs et imports des entités de la session seulement.
Session::checkRight(LogCoverage::RIGHTNAME, READ);
Session::checkRight(Computer::$rightname, READ);

// Import CSV des hôtes émetteurs d'une plateforme de journaux (jeton CSRF vérifié par GLPI).
if (isset($_POST['import_log_hosts'])) {
    Session::checkRight(LogCoverage::RIGHTNAME, UPDATE);
    $file = $_FILES['log_file'] ?? null;
    $error = is_array($file)
        ? EvidenceUploadRules::uploadError(
            is_int($file['error'] ?? null) ? $file['error'] : UPLOAD_ERR_NO_FILE,
            is_int($file['size'] ?? null) ? $file['size'] : 0,
            LogCoverageRules::MAX_BYTES
        )
        : EvidenceUploadRules::ERROR_EMPTY;
    if ($error !== null || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
        Session::addMessageAfterRedirect(
            htmlescape(ControlTest::uploadErrorMessage($error ?? EvidenceUploadRules::ERROR_FAILED)),
            false,
            ERROR
        );
    } else {
        $result = LogCoverage::import(
            (string) ($_POST['platform'] ?? ''),
            (string) file_get_contents($file['tmp_name'])
        );
        foreach ($result['errors'] as $code) {
            Session::addMessageAfterRedirect(htmlescape(LogCoverage::importErrorMessage($code)), false, ERROR);
        }
        if ($result['errors'] === []) {
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('%1$d host(s) imported: %2$d matched with a GLPI asset, %3$d not matched.', 'grcmanager'),
                $result['imported'],
                $result['matched'],
                $result['unmatched']
            )), false, $result['imported'] > 0 ? INFO : WARNING);
        }
    }
    Html::redirect(LogCoverage::getSearchURL() . '#grc-log-import');
}

// Issue #924 : lecture sur clic d'une plateforme de journaux par son API (lecture seule). Une
// lecture en échec ne remplace pas l'import précédent.
if (isset($_POST['fetch_log_api'])) {
    Session::checkRight(LogCoverage::RIGHTNAME, UPDATE);
    $platform = (string) ($_POST['platform'] ?? '');
    $result = LogCoverage::importFromApi($platform);
    if ($result['error'] !== '') {
        Session::addMessageAfterRedirect(
            htmlescape(LogCoverage::apiErrorMessage($result['error'], $platform)
                . ' ' . __('The previous import is kept.', 'grcmanager')),
            false,
            ERROR
        );
    } else {
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('%1$d host(s) read: %2$d matched with a GLPI asset, %3$d not matched.', 'grcmanager'),
            $result['imported'],
            $result['matched'],
            $result['unmatched']
        )), false, $result['imported'] > 0 ? INFO : WARNING);
    }
    Html::redirect(LogCoverage::getSearchURL() . '#grc-log-import');
}

if (isset($_POST['clear_log_hosts'])) {
    Session::checkRight(LogCoverage::RIGHTNAME, UPDATE);
    LogCoverage::clear((string) ($_POST['platform'] ?? ''));
    Session::addMessageAfterRedirect(htmlescape(__('Import deleted.', 'grcmanager')));
    Html::redirect(LogCoverage::getSearchURL() . '#grc-log-import');
}

// Issue #1044 : ce réglage est dans l'onglet Parc de la configuration du plugin. L'ancien envoi
// reste accepté pendant une version : enregistré, puis renvoi sur l'onglet avec un message.
if (isset($_POST['save_log_settings'])) {
    \GlpiPlugin\Grcmanager\Config\Block\LogCoverageBlock::handle(true);
}

// Conservation, obligation et horloges déclarées pour une plateforme (entité active).
if (isset($_POST['declare_log_platform'])) {
    Session::checkRight(LogCoverage::RIGHTNAME, UPDATE);
    if (!LogCoverage::declarePlatform($_POST)) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    Session::addMessageAfterRedirect(htmlescape(__('Log platform declaration saved.', 'grcmanager')));
    Html::redirect(LogCoverage::getSearchURL() . '#grc-log-retention');
}

\GlpiPlugin\Grcmanager\Menu::header(
    LogCoverage::class,
    LogCoverage::getTypeName(),
    LogCoverage::getSearchURL()
);
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(LogCoverage::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('logcoverage');

LogCoverage::showPage();

Html::footer();
